<?php

use App\Actions\Queue\SaveSessionDelay;
use App\Enums\SessionDelayReason;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Spatie\Permission\Models\Role;

/*
| Hak memasang, mengubah, dan menghapus jadwal mundur = hak menjalankan antrean praktik itu (domains/03-schedule-sessions/spec.md §2,
| §Jadwal mundur; domains/03-schedule-sessions/backend.md §4; domains/02-access-organization/spec.md §4.2; 04-security-privacy.md
| §Otorisasi berlapis). Tanpa izin `queue.manage` = 403; di luar lingkup praktik = 404; dokter nonaktif hanya bagi Superadmin.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 09:20', 'Asia/Jakarta')->utc());
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->branch = Branch::factory()->withOpeningHours()->create(['timezone' => 'Asia/Jakarta']);
    $this->otherBranch = Branch::factory()->withOpeningHours()->create(['timezone' => 'Asia/Jakarta']);
    foreach ([$this->branch, $this->otherBranch] as $branch) {
        DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id]);
    }
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'queue_version' => 3,
        'starts_at' => CarbonImmutable::parse('2026-12-16 09:00', 'Asia/Jakarta')->utc(), 'ends_at' => CarbonImmutable::parse('2026-12-16 12:00', 'Asia/Jakarta')->utc(),
    ]);
    Appointment::factory()->registered()->create(['appointment_session_id' => $this->session->id]);
    $this->superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->actors = [
        'Superadmin' => fn () => $this->superadmin,
        'Admin cabang di cabangnya' => fn () => User::factory()->adminOf($this->branch)->withCurrentConsent()->create(),
        'dokter pemilik' => fn () => $this->owner,
        'asisten pasangan' => fn () => User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create(),
        'Admin cabang lain' => fn () => User::factory()->adminOf($this->otherBranch)->withCurrentConsent()->create(),
        'asisten pasangan lain' => fn () => User::factory()->assistantOf($this->doctor, $this->otherBranch)->withCurrentConsent()->create(),
        'pasien' => fn () => User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(),
        'dokter tanpa queue.manage' => function () {
            Role::findByName('doctor')->revokePermissionTo('queue.manage');

            return $this->owner->fresh();
        },
    ];
    $this->request = fn (string $method) => $method === 'PUT'
        ? $this->putJson(route('staff.queue.delay.update', $this->session), ['minutes' => 30, 'reason' => 'doctor_late'])
        : $this->deleteJson(route('staff.queue.delay.destroy', $this->session));
    $this->prepare = function (string $method): void {
        if ($method === 'DELETE') {
            app(SaveSessionDelay::class)->handle($this->session, [
                'minutes' => 20, 'reason' => SessionDelayReason::DoctorLate, 'note' => null, 'apply_to_following' => false,
            ], $this->superadmin);
        }
    };
});

dataset('metode jadwal mundur', ['PUT', 'DELETE']);

it('domains/03-schedule-sessions/spec.md §2: pemegang hak menjalankan antrean praktik itu boleh memasang dan menghapus', function (string $actor, string $method) {
    ($this->prepare)($method);
    $user = ($this->actors[$actor])();
    $version = $this->session->refresh()->queue_version;

    $this->actingAs($user);
    ($this->request)($method)->assertRedirect();

    expect($this->session->refresh()->queue_version)->toBe($version + 1)
        ->and($this->session->delay_minutes)->toBe($method === 'PUT' ? 30 : null);
})->with(['Superadmin', 'Admin cabang di cabangnya', 'dokter pemilik', 'asisten pasangan'], 'metode jadwal mundur');

it('04-security-privacy.md §Otorisasi berlapis: di luar lingkup praktik 404, tanpa queue.manage atau pasien 403, tanpa perubahan', function (string $actor, int $status, string $method) {
    ($this->prepare)($method);
    $user = ($this->actors[$actor])();
    $before = $this->session->refresh()->getRawOriginal();
    $histories = $this->session->delayHistories()->count();

    $this->actingAs($user);
    ($this->request)($method)->assertStatus($status);

    expect($this->session->refresh()->getRawOriginal())->toBe($before)->and($this->session->delayHistories()->count())->toBe($histories);
})->with([
    'Admin cabang lain' => ['Admin cabang lain', 404],
    'asisten pasangan lain' => ['asisten pasangan lain', 404],
    'pasien' => ['pasien', 403],
    'tanpa queue.manage' => ['dokter tanpa queue.manage', 403],
], 'metode jadwal mundur');

it('domains/02-access-organization/spec.md §4.2: tamu diarahkan ke login', function (string $method) {
    ($this->prepare)($method);
    $response = $method === 'PUT'
        ? $this->put(route('staff.queue.delay.update', $this->session), ['minutes' => 30, 'reason' => 'doctor_late'])
        : $this->delete(route('staff.queue.delay.destroy', $this->session));

    $response->assertRedirect(route('login'));
})->with('metode jadwal mundur');

it('domains/03-schedule-sessions/backend.md §4: dokter nonaktif ditolak kecuali bagi Superadmin', function (string $method) {
    ($this->prepare)($method);
    $this->doctor->update(['is_active' => false]);
    $before = $this->session->refresh()->getRawOriginal();

    foreach (['dokter pemilik', 'asisten pasangan', 'Admin cabang di cabangnya'] as $actor) {
        $this->actingAs(($this->actors[$actor])());
        ($this->request)($method)->assertNotFound();
    }
    expect($this->session->refresh()->getRawOriginal())->toBe($before);

    $this->actingAs($this->superadmin);
    ($this->request)($method)->assertRedirect();
    expect($this->session->refresh()->queue_version)->toBe($before['queue_version'] + 1);
})->with('metode jadwal mundur');
