<?php

use App\Enums\AppointmentStatus;
use App\Enums\SessionAttentionReason;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\BranchSessionQuota;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\PracticeSchedule;
use App\Models\ScheduleException;
use App\Models\User;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Spatie\Activitylog\Models\Activity;

/**
 * PK-26, D-670, D-671, D-672 (project_doc/domains/03-schedule-sessions/spec.md §Perubahan pola jadwal mingguan): sesi berpasien yang
 * digeser petugas ke jam atau tanggal lain lewat `SaveSession` keluar dari kartu "Perlu ditangani" (project_doc/domains/04-booking/spec.md
 * §4.13 butir 6), kecuali bila tanggal barunya masih punya pengecualian dokter. Harapan diambil dari dokumen, bukan dari kode.
 *
 * Sekarang Senin 21 Desember 2026 pukul 10.00 WIB. Cabang Padang buka Senin 08.00-16.00 dan Selasa-Sabtu 07.00-21.00. drg. Sari praktik di Padang pada Senin 08.00-12.00.
 */
beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-12-21 03:00:00', 'UTC'));
    Notification::fake();
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Akun Sari Uji']);
    $this->sari = $this->owner->doctor()->sole();
    $this->sari->update(['display_name' => 'drg. Sari Uji', 'late_after_minutes' => 15]);
    $this->padang = Branch::factory()->withOpeningHours('07:00', '21:00')->create(['name' => 'Padang Uji', 'address' => 'Jalan Tetap 1', 'timezone' => 'Asia/Jakarta']);
    $this->padang->openingHours()->where('day_of_week', 1)->update(['opens_at' => '08:00', 'closes_at' => '16:00']);
    DoctorBranch::factory()->create(['doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id]);
    BranchSessionQuota::factory()->create(['branch_id' => $this->padang->id, 'initial_capacity' => 5, 'max_capacity' => 10]);
    $this->rina = User::factory()->assistantOf($this->sari, $this->padang)->withCurrentConsent()->create();
    $this->schedule = PracticeSchedule::factory()->create([
        'doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'day_of_week' => 1,
        'start_time' => '08:00:00', 'end_time' => '12:00:00', 'session_duration_minutes' => 60, 'default_capacity' => 5,
    ]);
    /** Sesi berpasien yang sudah bertanda; hasil jadwal bila `$fromSchedule`. */
    $this->marked = function (string $date, string $start, string $end, SessionAttentionReason $reason, bool $fromSchedule = false): AppointmentSession {
        $session = AppointmentSession::factory()->needingAttention($reason)->create([
            'doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'capacity' => 5,
            'practice_schedule_id' => $fromSchedule ? $this->schedule->id : null,
            'starts_at' => ClinicClock::toUtc(CarbonImmutable::parse("{$date} {$start}", 'Asia/Jakarta')),
            'ends_at' => ClinicClock::toUtc(CarbonImmutable::parse("{$date} {$end}", 'Asia/Jakarta')),
        ]);
        Appointment::factory()->registered()->for(Patient::factory()->create(['name' => 'Budi Uji']))
            ->create(['appointment_session_id' => $session->id, 'status' => AppointmentStatus::Registered]);

        return $session;
    };
    $this->shift = fn (AppointmentSession $session, array $changes) => $this->actingAs($this->owner)->patchJson(route('staff.sessions.update', $session), [...$changes, 'whatsapp_send' => false]);
    /** "alasan versi jam" satu sesi: penanda mentah dari database, `queue_version`, dan jam lokal. */
    $this->is = fn (AppointmentSession $session): string => implode(' ', [
        $session->refresh()->getRawOriginal('attention_reason') ?? '-', 'v'.$session->queue_version,
        $session->starts_at->setTimezone('Asia/Jakarta')->format('Y-m-d H:i'),
    ]);
    $this->dashboardTotal = fn (): int => $this->actingAs($this->owner)->get('/staff/dashboard')->assertOk()->inertiaProps()['needsAttention']['sessions']['total'];
    $this->calendarTotal = fn (): int => $this->actingAs($this->rina)->get('/staff/dashboard')->assertOk()->inertiaProps()['needsAttention']['sessions']['total'];
});

it('PK-26, D-670: sesi bertanda yang digeser ke dalam jam buka keluar dari kartu dashboard dan kalender; hanya geser itu yang tercatat', function () {
    // Jam buka Senin diperpendek ke 16.00; sesi 17.00 berpasien masuk kartu, petugas menggesernya ke 15.00.
    $session = ($this->marked)('2026-12-28', '17:00', '18:00', SessionAttentionReason::OutsideOpeningHours);
    expect(($this->dashboardTotal)())->toBe(1)->and(($this->calendarTotal)())->toBe(1);

    ($this->shift)($session, ['start_time' => '15:00', 'end_time' => '16:00'])->assertRedirect()->assertSessionHasNoErrors();

    expect(($this->is)($session))->toBe('- v1 2026-12-28 15:00')
        ->and(($this->dashboardTotal)())->toBe(0)->and(($this->calendarTotal)())->toBe(0)
        // Pengosongan tidak diaudit dan tidak menaikkan queue_version sendiri: yang tercatat dan naik hanya geser sesinya.
        ->and(Activity::query()->where('subject_id', $session->id)->pluck('description')->all())->toBe(['update_session'])
        ->and(Activity::query()->where('description', 'auto_cancel_session')->count())->toBe(0);
});

it('PK-26, D-670: mengubah kuota saja atau menyimpan tanpa perubahan tidak mengosongkan penanda', function (array $changes) {
    $session = ($this->marked)('2026-12-28', '17:00', '18:00', SessionAttentionReason::OutsideOpeningHours);

    ($this->shift)($session, $changes)->assertRedirect()->assertSessionHasNoErrors();

    expect($session->refresh()->getRawOriginal('attention_reason'))->toBe('outside_opening_hours')
        ->and(($this->dashboardTotal)())->toBe(1)->and(($this->calendarTotal)())->toBe(1);
})->with(['kuota saja' => [['capacity' => 6]], 'tanpa perubahan' => [['capacity' => 5]]]);

it('PK-26, D-671: sesi hasil jadwal yang digeser ke tanggal tanpa pengecualian dokter keluar dari kartu; ke tanggal libur yang sama tetap dengan alasan doctor_exception', function (string $date, string $start, string $end, ?string $expected) {
    // Drg. Sari libur Senin 28 Desember; sesi 09.00 pada tanggal itu berpasien dan bertanda doctor_exception.
    ScheduleException::factory()->create(['doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'date' => '2026-12-28']);
    $session = ($this->marked)('2026-12-28', '09:00', '10:00', SessionAttentionReason::DoctorException, fromSchedule: true);

    ($this->shift)($session, ['date' => $date, 'start_time' => $start, 'end_time' => $end])->assertRedirect()->assertSessionHasNoErrors();

    expect($session->refresh()->getRawOriginal('attention_reason'))->toBe($expected)
        ->and(($this->dashboardTotal)())->toBe($expected === null ? 0 : 1);
})->with([
    'ke tanggal lain' => ['2026-12-29', '09:00', '10:00', null],
    'ke jam lain di tanggal libur yang sama' => ['2026-12-28', '13:00', '14:00', 'doctor_exception'],
]);

it('PK-26, D-671: geser ke tanggal libur mengganti alasan lain menjadi doctor_exception, kecuali sesi manual yang tidak terkena pengecualian', function (bool $fromSchedule, string $expected) {
    ScheduleException::factory()->create(['doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'date' => '2026-12-28']);
    $session = ($this->marked)('2026-12-29', '09:00', '10:00', SessionAttentionReason::PatternChanged, fromSchedule: $fromSchedule);

    ($this->shift)($session, ['date' => '2026-12-28', 'start_time' => '13:00', 'end_time' => '14:00'])->assertRedirect()->assertSessionHasNoErrors();

    expect(($this->is)($session))->toBe($expected);
})->with([
    'sesi hasil jadwal' => [true, 'doctor_exception v1 2026-12-28 13:00'],
    'sesi manual' => [false, '- v1 2026-12-28 13:00'],
]);

it('PK-26, D-670: sesi bertanda yang digeser sambil dibatalkan tidak dikosongkan penandanya', function () {
    $session = ($this->marked)('2026-12-28', '17:00', '18:00', SessionAttentionReason::OutsideOpeningHours);

    ($this->shift)($session, ['start_time' => '15:00', 'end_time' => '16:00', 'state' => 'cancelled'])->assertRedirect()->assertSessionHasNoErrors();

    expect($session->refresh()->getRawOriginal('attention_reason'))->toBe('outside_opening_hours')
        ->and($session->state->value)->toBe('cancelled');
});
