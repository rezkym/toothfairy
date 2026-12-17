<?php

use App\Actions\Queue\SaveSessionDelay;
use App\Enums\AppointmentStatus;
use App\Enums\SessionDelayReason;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\SessionDelayHistory;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
| "Terapkan juga ke sesi berikutnya" (D-706, D-711; domains/03-schedule-sessions/spec.md §Jadwal mundur; domains/05-queue/backend.md §7).
| Rabu 16 Desember 2026 pukul 09.20 WIB; sesi pagi drg. Sari 09.00–12.00 (jadwal 09.00–12.00), sesi sore 16.00–19.00 (jadwal 16.00–19.00).
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 09:20', 'Asia/Jakarta')->utc());
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $owner->doctor()->sole();
    $this->branch = Branch::factory()->withOpeningHours()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->actor = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create(['name' => 'Rina']);
    $this->block = fn (string $start, string $end, ?Branch $branch = null): PracticeSchedule => PracticeSchedule::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => ($branch ?? $this->branch)->id, 'day_of_week' => 3,
        'start_time' => $start, 'end_time' => $end, 'session_duration_minutes' => 30,
    ]);
    $this->makeSession = function (string $start, string $end, array $attributes = [], ?Branch $branch = null): AppointmentSession {
        $session = AppointmentSession::factory()->create([
            'doctor_id' => $this->doctor->id, 'branch_id' => ($branch ?? $this->branch)->id, 'queue_version' => 3,
            'starts_at' => CarbonImmutable::parse($start, 'Asia/Jakarta')->utc(), 'ends_at' => CarbonImmutable::parse($end, 'Asia/Jakarta')->utc(),
            ...$attributes,
        ]);

        return $session;
    };
    $this->withPatient = function (AppointmentSession $session, AppointmentStatus $status = AppointmentStatus::Registered): AppointmentSession {
        $number = (int) $session->appointments()->max('queue_number') + 1;
        Appointment::factory()->registered()->create(['appointment_session_id' => $session->id, 'status' => $status, 'queue_number' => $number, 'sort_order' => $number]);

        return $session;
    };
    $this->morning = ($this->withPatient)(($this->makeSession)('2026-12-16 09:00', '2026-12-16 12:00', ['practice_schedule_id' => ($this->block)('09:00:00', '12:00:00')->id]));
    $this->evening = ($this->withPatient)(($this->makeSession)('2026-12-16 16:00', '2026-12-16 19:00', ['practice_schedule_id' => ($this->block)('16:00:00', '19:00:00')->id]));
    $this->saveAs = fn (User $actor, bool $following = true, ?AppointmentSession $session = null) => app(SaveSessionDelay::class)->handle(
        $session ?? $this->morning,
        ['minutes' => 40, 'reason' => SessionDelayReason::DoctorLate, 'note' => null, 'apply_to_following' => $following],
        $actor,
    );
    $this->toastAfter = function (User $actor, array $payload): ?array {
        $this->actingAs($actor)->from('/staff/queue?session_id='.$this->morning->id)
            ->put(route('staff.queue.delay.update', $this->morning), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $toast = null;
        $this->get('/staff/queue')->assertInertia(function (Assert $page) use (&$toast): void {
            $toast = $page->toArray()['flash']['toast'] ?? null;
        });

        return $toast;
    };
});

it('domains/03-schedule-sessions/spec.md §Jadwal mundur: dicentang, jadwal mundur juga dipasang di sesi sore dokter yang sama hari itu', function () {
    $toast = ($this->toastAfter)($this->actor, ['minutes' => 40, 'reason' => 'doctor_late', 'apply_to_following' => true]);

    foreach ([$this->morning, $this->evening] as $session) {
        expect($session->refresh()->delay_minutes)->toBe(40)->and($session->delay_set_by_user_id)->toBe($this->actor->id)
            ->and($session->queue_version)->toBe(4);
    }
    expect($toast)->toBe(['type' => 'success', 'message' => 'Jadwal mundur disimpan untuk sesi ini dan 1 sesi berikutnya.']);
});

it('D-706: satu baris riwayat per sesi, applied_to_following_sessions benar pada semua baris simpanan yang dicentang', function () {
    ($this->saveAs)($this->actor);

    expect(SessionDelayHistory::query()->orderBy('id')->get()->map->only(['appointment_session_id', 'new_minutes', 'applied_to_following_sessions'])->all())->toBe([
        ['appointment_session_id' => $this->morning->id, 'new_minutes' => 40, 'applied_to_following_sessions' => true],
        ['appointment_session_id' => $this->evening->id, 'new_minutes' => 40, 'applied_to_following_sessions' => true],
    ]);

    ($this->saveAs)($this->actor, false);
    expect(SessionDelayHistory::query()->count())->toBe(2);
});

it('domains/03-schedule-sessions/spec.md §Jadwal mundur: tidak dicentang, sesi sore tidak berubah', function () {
    ($this->saveAs)($this->actor, false);

    expect($this->evening->refresh()->delay_minutes)->toBeNull()->and($this->evening->queue_version)->toBe(3);
});

it('domains/03-schedule-sessions/spec.md §Jadwal mundur: sesi sebelumnya, dokter lain, besok, sudah selesai, dan Dibatalkan tidak termasuk sesi berikutnya', function () {
    $earlier = ($this->withPatient)(($this->makeSession)('2026-12-16 07:00', '2026-12-16 08:30'));
    $tomorrow = ($this->withPatient)(($this->makeSession)('2026-12-17 09:00', '2026-12-17 10:00'));
    $finished = ($this->withPatient)(($this->makeSession)('2026-12-16 09:05', '2026-12-16 09:15'), AppointmentStatus::Waiting);
    $cancelled = ($this->withPatient)(($this->makeSession)('2026-12-16 13:00', '2026-12-16 14:00', ['state' => SessionState::Cancelled]));
    $otherDoctor = ($this->withPatient)(AppointmentSession::factory()->create([
        'doctor_id' => Doctor::factory(), 'branch_id' => $this->branch->id, 'queue_version' => 3,
        'starts_at' => CarbonImmutable::parse('2026-12-16 13:00', 'Asia/Jakarta')->utc(), 'ends_at' => CarbonImmutable::parse('2026-12-16 14:00', 'Asia/Jakarta')->utc(),
    ]));

    $toast = ($this->toastAfter)($this->actor, ['minutes' => 40, 'reason' => 'doctor_late', 'apply_to_following' => true]);

    foreach ([$earlier, $tomorrow, $finished, $cancelled, $otherDoctor] as $session) {
        expect($session->refresh()->delay_minutes)->toBeNull()->and($session->queue_version)->toBe(3);
    }
    expect($this->evening->refresh()->delay_minutes)->toBe(40)
        ->and($toast['message'])->toBe('Jadwal mundur disimpan untuk sesi ini dan 1 sesi berikutnya.');
});

it('D-711: sesi berikutnya tanpa pasien atau dengan blok lebih pendek dari menitnya dilewati dan jumlahnya disebut di toast', function () {
    $empty = ($this->makeSession)('2026-12-16 13:00', '2026-12-16 14:00');
    $short = ($this->withPatient)(($this->makeSession)('2026-12-16 19:00', '2026-12-16 19:30', ['practice_schedule_id' => ($this->block)('19:00:00', '19:30:00')->id]));

    $toast = ($this->toastAfter)($this->actor, ['minutes' => 40, 'reason' => 'doctor_late', 'apply_to_following' => true]);

    expect($empty->refresh()->delay_minutes)->toBeNull()->and($empty->queue_version)->toBe(3)
        ->and($short->refresh()->delay_minutes)->toBeNull()->and($short->queue_version)->toBe(3)
        ->and($this->evening->refresh()->delay_minutes)->toBe(40)
        ->and($toast)->toBe(['type' => 'success', 'message' => 'Jadwal mundur disimpan untuk sesi ini dan 1 sesi berikutnya. 2 sesi berikutnya dilewati karena belum ada pasien atau 40 menit melebihi jam praktiknya.']);
    expect(SessionDelayHistory::query()->pluck('appointment_session_id')->all())->toBe([$this->morning->id, $this->evening->id]);
});

it('D-711: semua sesi berikutnya dilewati, toast simpan biasa dengan jumlah yang dilewati', function () {
    Appointment::query()->where('appointment_session_id', $this->evening->id)->update(['status' => AppointmentStatus::Completed]);

    $toast = ($this->toastAfter)($this->actor, ['minutes' => 40, 'reason' => 'doctor_late', 'apply_to_following' => true]);

    expect($toast['message'])->toBe('Jadwal mundur disimpan. 1 sesi berikutnya dilewati karena belum ada pasien atau 40 menit melebihi jam praktiknya.');
});

it('D-711: sesi berikutnya di cabang di luar hak pelaku tidak berubah dan tidak disebut', function (string $role) {
    $otherBranch = Branch::factory()->withOpeningHours()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id]);
    $foreign = ($this->withPatient)(($this->makeSession)('2026-12-16 13:00', '2026-12-16 14:00', [], $otherBranch));
    Appointment::query()->where('appointment_session_id', $this->evening->id)->update(['status' => AppointmentStatus::Completed]);
    $actor = $role === 'admin cabang'
        ? User::factory()->adminOf($this->branch)->withCurrentConsent()->create()
        : $this->actor;

    $toast = ($this->toastAfter)($actor, ['minutes' => 40, 'reason' => 'doctor_late', 'apply_to_following' => true]);

    expect($foreign->refresh()->delay_minutes)->toBeNull()->and($foreign->queue_version)->toBe(3)
        ->and($toast['message'])->toBe('Jadwal mundur disimpan. 1 sesi berikutnya dilewati karena belum ada pasien atau 40 menit melebihi jam praktiknya.');
})->with(['admin cabang', 'asisten satu pasangan']);

it('domains/03-schedule-sessions/data.md §3: sesi asal yang ditolak membuat sesi berikutnya juga tidak tersimpan', function () {
    Appointment::query()->where('appointment_session_id', $this->morning->id)->update(['status' => AppointmentStatus::Completed]);

    expect(fn () => ($this->saveAs)($this->actor))->toThrow(ValidationException::class, 'Belum ada pasien di sesi ini.');

    expect($this->evening->refresh()->delay_minutes)->toBeNull()->and($this->evening->queue_version)->toBe(3);
    $this->assertDatabaseCount('session_delay_histories', 0);
});

it('domains/03-schedule-sessions/data.md §1: sesi berikutnya yang sudah bertanda sama persis tidak ditulis ulang', function () {
    ($this->saveAs)($this->actor, true, $this->evening);
    $eveningBefore = $this->evening->refresh()->getRawOriginal();

    ($this->saveAs)($this->actor);

    expect($this->evening->refresh()->getRawOriginal())->toBe($eveningBefore)
        ->and(SessionDelayHistory::query()->count())->toBe(2);
});
