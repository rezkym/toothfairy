<?php

use App\Actions\Appointments\CancelAppointment;
use App\Actions\Appointments\RescheduleAppointment;
use App\Actions\Queue\CompleteAppointment;
use App\Actions\Queue\MarkAppointmentNoShow;
use App\Actions\Queue\RestoreAppointmentToQueue;
use App\Actions\Queue\SaveSessionDelay;
use App\Actions\Queue\StartAppointmentService;
use App\Actions\Schedules\UpdateSession;
use App\Enums\AppointmentStatus;
use App\Enums\SessionDelayReason;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\SessionDelayHistory;
use App\Models\User;
use App\Support\WhatsappSendChoice;
use Carbon\CarbonImmutable;

/*
| Jadwal mundur hilang sendiri (D-707, D-708; domains/03-schedule-sessions/spec.md §Jadwal mundur; domains/03-schedule-sessions/data.md §2;
| domains/05-queue/spec.md §Hari sesi dan sesi Dibatalkan). Tanda aktif dibaca lewat ringkasan sesi publik (`delay_minutes`), yang memakai
| penentu tanda aktif yang sama dengan semua pembaca. Rabu 16 Desember 2026 WIB, sesi drg. Sari 09.00–12.00, tanda 40 menit pukul 09.20.
*/

beforeEach(function () {
    $this->at = fn (string $local) => $this->travelTo(CarbonImmutable::parse($local, 'Asia/Jakarta')->utc());
    ($this->at)('2026-12-16 09:20');
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $owner->doctor()->sole();
    $this->branch = Branch::factory()->withOpeningHours()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->actor = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->makeSession = fn (string $start, string $end): AppointmentSession => AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'queue_version' => 3, 'capacity' => 10,
        'starts_at' => CarbonImmutable::parse($start, 'Asia/Jakarta')->utc(), 'ends_at' => CarbonImmutable::parse($end, 'Asia/Jakarta')->utc(),
    ]);
    $this->session = ($this->makeSession)('2026-12-16 09:00', '2026-12-16 12:00');
    $this->addPatient = function (AppointmentStatus $status = AppointmentStatus::Registered, ?AppointmentSession $session = null): Appointment {
        $session ??= $this->session;
        $number = (int) $session->appointments()->max('queue_number') + 1;

        return Appointment::factory()->registered()->create([
            'appointment_session_id' => $session->id, 'status' => $status, 'queue_number' => $number, 'sort_order' => $number,
        ]);
    };
    $this->setDelay = fn (?AppointmentSession $session = null) => app(SaveSessionDelay::class)->handle($session ?? $this->session, [
        'minutes' => 40, 'reason' => SessionDelayReason::DoctorLate, 'note' => null, 'apply_to_following' => false,
    ], $this->actor);
    $this->shown = fn (?AppointmentSession $session = null) => $this->getJson('/polling/sessions/'.($session ?? $this->session)->id.'/summary')
        ->assertOk()->json('delay_minutes');
    $this->expectCleared = function (int $histories): void {
        expect(($this->shown)())->toBeNull()
            ->and($this->session->refresh()->only(['delay_minutes', 'delay_reason', 'delay_note', 'delay_set_by_user_id', 'delay_set_at']))
            ->toBe(['delay_minutes' => null, 'delay_reason' => null, 'delay_note' => null, 'delay_set_by_user_id' => null, 'delay_set_at' => null])
            ->and(SessionDelayHistory::query()->count())->toBe($histories);
    };
});

it('D-707: tanda tetap aktif selama ada satu pasien Terdaftar, Terlambat, Menunggu, atau Sedang Diperiksa', function () {
    $patient = ($this->addPatient)();
    ($this->setDelay)();

    foreach ([AppointmentStatus::Registered, AppointmentStatus::Late, AppointmentStatus::Waiting, AppointmentStatus::InService] as $status) {
        Appointment::query()->whereKey($patient->id)->update(['status' => $status]);
        expect(($this->shown)())->toBe(40);
    }
});

it('D-707: tanda hilang tanpa riwayat baru dan tanpa kenaikan versi tambahan saat pasien terakhir Selesai', function () {
    $patient = ($this->addPatient)(AppointmentStatus::Waiting);
    ($this->setDelay)();
    app(StartAppointmentService::class)->handle($patient, $this->actor);
    $version = $this->session->refresh()->queue_version;

    app(CompleteAppointment::class)->handle($patient, $this->actor);

    ($this->expectCleared)(1);
    expect($this->session->refresh()->queue_version)->toBe($version + 1);
});

it('D-707: tanda tetap ada saat pasien lain masih menunggu, lalu hilang saat pasien terakhir Tidak Hadir', function () {
    $first = ($this->addPatient)();
    $second = ($this->addPatient)();
    ($this->setDelay)();

    app(MarkAppointmentNoShow::class)->handle($first, $this->actor, new WhatsappSendChoice(false, null));
    expect(($this->shown)())->toBe(40);

    app(MarkAppointmentNoShow::class)->handle($second, $this->actor, new WhatsappSendChoice(false, null));
    ($this->expectCleared)(1);
});

it('D-707: tanda hilang saat pasien terakhir Dibatalkan', function () {
    $patient = ($this->addPatient)();
    ($this->setDelay)();

    app(CancelAppointment::class)->handle($patient, $this->actor, ['by_staff' => true, 'cancellation_reason' => 'Pasien berhalangan'], new WhatsappSendChoice(false, null));

    ($this->expectCleared)(1);
});

it('D-707: tanda hilang saat pasien terakhir dipindah ke sesi lain', function () {
    $patient = ($this->addPatient)();
    ($this->setDelay)();
    $target = ($this->makeSession)('2026-12-18 09:00', '2026-12-18 12:00');

    app(RescheduleAppointment::class)->handle($patient, $this->actor, $target, byStaff: true, reason: 'Pasien minta pindah', whatsapp: new WhatsappSendChoice(false, null));

    ($this->expectCleared)(1);
    expect($target->refresh()->delay_minutes)->toBeNull();
});

it('D-708: tanda yang sudah hilang tidak muncul lagi saat pasien walk-in baru didaftarkan', function () {
    $patient = ($this->addPatient)();
    ($this->setDelay)();
    app(MarkAppointmentNoShow::class)->handle($patient, $this->actor, new WhatsappSendChoice(false, null));

    ($this->addPatient)();

    ($this->expectCleared)(1);
});

it('D-708: pasien terakhir Tidak Hadir lalu dipulihkan tidak menghidupkan tanda, dan petugas dapat memasang ulang sebagai set', function () {
    $patient = ($this->addPatient)();
    ($this->setDelay)();
    app(MarkAppointmentNoShow::class)->handle($patient, $this->actor, new WhatsappSendChoice(false, null));

    app(RestoreAppointmentToQueue::class)->handle($patient, $this->actor);
    ($this->expectCleared)(1);

    ($this->setDelay)();
    $last = SessionDelayHistory::query()->orderByDesc('id')->first();
    expect(($this->shown)())->toBe(40)->and($last->action->value)->toBe('set')->and($last->old_minutes)->toBeNull();
});

it('domains/05-queue/spec.md §Lewat jam praktik: lewatnya ends_at saja tidak menghilangkan tanda', function () {
    ($this->addPatient)();
    ($this->setDelay)();

    ($this->at)('2026-12-16 12:30');
    expect(($this->shown)())->toBe(40);
    ($this->at)('2026-12-16 23:59:59');
    expect(($this->shown)())->toBe(40);
});

it('D-707: tanda hilang saat hari sesi berakhir, tanpa mengubah kolom maupun riwayat', function () {
    ($this->addPatient)();
    ($this->setDelay)();

    ($this->at)('2026-12-17 00:00');

    expect(($this->shown)())->toBeNull()->and($this->session->refresh()->delay_minutes)->toBe(40)
        ->and(SessionDelayHistory::query()->count())->toBe(1);
});

it('D-707: sesi lintas tengah malam 22.00–01.00 menjaga tanda sampai ends_at', function () {
    $session = ($this->makeSession)('2026-12-16 22:00', '2026-12-17 01:00');
    ($this->addPatient)(AppointmentStatus::Registered, $session);
    ($this->at)('2026-12-16 22:30');
    ($this->setDelay)($session);

    ($this->at)('2026-12-17 00:59:59');
    expect(($this->shown)($session))->toBe(40);
    ($this->at)('2026-12-17 01:00');
    expect(($this->shown)($session))->toBeNull();
});

it('D-707: sesi yang digeser ke besok tidak membawa tanda hari sesi sebelumnya', function () {
    // Jam sesi hanya dapat digeser dan sesi hanya dapat dibuka lagi sebelum sesi mulai.
    ($this->at)('2026-12-16 08:00');
    ($this->addPatient)();
    ($this->setDelay)();

    app(UpdateSession::class)->handle($this->session, ['date' => '2026-12-17'], $this->actor, fn (): WhatsappSendChoice => new WhatsappSendChoice(false, null));
    expect(($this->shown)())->toBeNull();

    ($this->at)('2026-12-17 09:30');
    expect(($this->shown)())->toBeNull()->and(SessionDelayHistory::query()->count())->toBe(1);
});

it('D-707: sesi Dibatalkan menghapus tanda, dan dibuka lagi tidak menghidupkannya', function () {
    // Jam sesi hanya dapat digeser dan sesi hanya dapat dibuka lagi sebelum sesi mulai.
    ($this->at)('2026-12-16 08:00');
    ($this->addPatient)();
    ($this->setDelay)();

    app(UpdateSession::class)->handle($this->session, ['state' => 'cancelled'], $this->actor, fn (): WhatsappSendChoice => new WhatsappSendChoice(false, null));
    ($this->expectCleared)(1);

    app(UpdateSession::class)->handle($this->session->refresh(), ['state' => 'open'], $this->actor);
    ($this->addPatient)();
    ($this->expectCleared)(1);
});
