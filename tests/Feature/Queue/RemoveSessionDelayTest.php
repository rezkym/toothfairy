<?php

use App\Actions\Queue\RemoveSessionDelay;
use App\Actions\Queue\SaveSessionDelay;
use App\Enums\AppointmentStatus;
use App\Enums\SessionDelayReason;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\SessionDelayHistory;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Menghapus jadwal mundur (domains/03-schedule-sessions/spec.md §Jadwal mundur; domains/03-schedule-sessions/data.md §1, §3;
| domains/05-queue/backend.md §7). Rabu 16 Desember 2026 WIB, sesi pagi dan sore drg. Sari bertanda "Lainnya" 25 menit.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 09:20', 'Asia/Jakarta')->utc());
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $doctor = $owner->doctor()->sole();
    $branch = Branch::factory()->withOpeningHours()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $this->actor = User::factory()->assistantOf($doctor, $branch)->withCurrentConsent()->create(['name' => 'Rina']);
    $make = function (string $start, string $end) use ($doctor, $branch): AppointmentSession {
        $session = AppointmentSession::factory()->create([
            'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'queue_version' => 3,
            'starts_at' => CarbonImmutable::parse($start, 'Asia/Jakarta')->utc(), 'ends_at' => CarbonImmutable::parse($end, 'Asia/Jakarta')->utc(),
        ]);
        Appointment::factory()->registered()->create(['appointment_session_id' => $session->id]);

        return $session;
    };
    $this->morning = $make('2026-12-16 09:00', '2026-12-16 12:00');
    $this->evening = $make('2026-12-16 16:00', '2026-12-16 19:00');
    app(SaveSessionDelay::class)->handle($this->morning, [
        'minutes' => 25, 'reason' => SessionDelayReason::Other, 'note' => 'Listrik padam', 'apply_to_following' => true,
    ], $this->actor);
    $this->travel(10)->minutes();
});

it('domains/03-schedule-sessions/data.md §1: menghapus mengosongkan kelima kolom, menulis riwayat removed dengan isi yang dihapus, dan menaikkan versi', function () {
    $remover = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');

    app(RemoveSessionDelay::class)->handle($this->morning, $remover);

    expect($this->morning->refresh()->only(['delay_minutes', 'delay_reason', 'delay_note', 'delay_set_by_user_id', 'delay_set_at']))->toBe([
        'delay_minutes' => null, 'delay_reason' => null, 'delay_note' => null, 'delay_set_by_user_id' => null, 'delay_set_at' => null,
    ])->and($this->morning->queue_version)->toBe(5);
    $removed = SessionDelayHistory::query()->orderByDesc('id')->first();
    expect($removed->only(['appointment_session_id', 'old_minutes', 'new_minutes', 'note', 'actor_user_id', 'applied_to_following_sessions']))->toBe([
        'appointment_session_id' => $this->morning->id, 'old_minutes' => 25, 'new_minutes' => null, 'note' => 'Listrik padam',
        'actor_user_id' => $remover->id, 'applied_to_following_sessions' => false,
    ])->and($removed->action->value)->toBe('removed')->and($removed->reason)->toBe(SessionDelayReason::Other)
        ->and($removed->created_at->toISOString())->toBe(now('UTC')->toISOString());
});

it('domains/03-schedule-sessions/spec.md §Jadwal mundur: hapus hanya mengenai sesi itu, sesi sore tetap bertanda', function () {
    app(RemoveSessionDelay::class)->handle($this->morning, $this->actor);

    expect($this->evening->refresh()->delay_minutes)->toBe(25)->and($this->evening->queue_version)->toBe(4)
        ->and(SessionDelayHistory::query()->where('appointment_session_id', $this->evening->id)->count())->toBe(1);
});

it('domains/05-queue/backend.md §7: hapus kedua kali ditolak karena tanda sudah tidak aktif, tanpa riwayat dan versi baru', function () {
    app(RemoveSessionDelay::class)->handle($this->morning, $this->actor);
    $version = $this->morning->refresh()->queue_version;

    expect(fn () => app(RemoveSessionDelay::class)->handle($this->morning, $this->actor))
        ->toThrow(ValidationException::class, 'Jadwal mundur sesi ini sudah tidak aktif.');

    expect($this->morning->refresh()->queue_version)->toBe($version)->and(SessionDelayHistory::query()->count())->toBe(3);
});

it('domains/05-queue/backend.md §7: hapus tanda yang sudah hilang sendiri ditolak', function () {
    Appointment::query()->where('appointment_session_id', $this->morning->id)->update(['status' => AppointmentStatus::Completed]);

    expect(fn () => app(RemoveSessionDelay::class)->handle($this->morning, $this->actor))
        ->toThrow(ValidationException::class, 'Jadwal mundur sesi ini sudah tidak aktif.');
    expect(SessionDelayHistory::query()->count())->toBe(2);
});

it('domains/05-queue/backend.md §7: rute DELETE bernama, redirect kembali, dan toast hapus', function () {
    $queueUrl = '/staff/queue?session_id='.$this->morning->id;
    expect(route('staff.queue.delay.destroy', $this->morning, false))->toBe('/staff/queue/'.$this->morning->id.'/delay');

    $this->actingAs($this->actor)->from($queueUrl)->delete(route('staff.queue.delay.destroy', $this->morning))
        ->assertRedirect($queueUrl)->assertSessionHasNoErrors();

    expect($this->morning->refresh()->delay_minutes)->toBeNull();
    $this->get('/staff/queue')->assertInertia(fn (Assert $page) => $page
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Jadwal mundur dihapus.']));
});
