<?php

use App\Actions\Queue\MarkLateAppointments;
use App\Actions\Queue\RemoveSessionDelay;
use App\Actions\Queue\SaveSessionDelay;
use App\Enums\AppointmentStatus;
use App\Enums\SessionDelayReason;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/*
| Batas Terlambat dengan jadwal mundur aktif (domains/05-queue/spec.md §Evaluasi Terlambat dalam aplikasi; D-521, D-780, D-707; PK-37):
| batas = max(starts_at, approved_at) + menit jadwal mundur aktif + toleransi dokter. Rabu 16 Desember 2026 WIB, drg. Sari praktik
| 09.00–12.00 di cabang Padang, toleransi 15 menit. Jadwal mundur 40 menit memindahkan batas dari 09.15 ke 09.55.
*/

beforeEach(function () {
    $this->at = fn (string $local, string $timezone = 'Asia/Jakarta') => $this->travelTo(CarbonImmutable::parse($local, $timezone)->utc());
    ($this->at)('2026-12-16 09:10');
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->staff = $owner;
    $this->doctor = $owner->doctor()->sole();
    $this->doctor->update(['late_after_minutes' => 15]);
    $this->branch = Branch::factory()->withOpeningHours()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->actor = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->makeSession = fn (string $start, string $end, ?Branch $branch = null): AppointmentSession => AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => ($branch ?? $this->branch)->id, 'queue_version' => 3, 'capacity' => 10,
        'starts_at' => CarbonImmutable::parse($start, ($branch ?? $this->branch)->timezone)->utc(),
        'ends_at' => CarbonImmutable::parse($end, ($branch ?? $this->branch)->timezone)->utc(),
    ]);
    $this->session = ($this->makeSession)('2026-12-16 09:00', '2026-12-16 12:00');
    $this->number = 0;
    $this->addPatient = function (string $name, AppointmentStatus $status = AppointmentStatus::Registered, string $approvedAt = '2026-12-15 10:00', ?AppointmentSession $session = null): Appointment {
        $session ??= $this->session;
        $number = ++$this->number;

        return Appointment::factory()->registered()->for(Patient::factory()->create(['name' => $name]))->create([
            'appointment_session_id' => $session->id, 'status' => $status, 'queue_number' => $number, 'sort_order' => $number,
            'approved_at' => CarbonImmutable::parse($approvedAt, 'Asia/Jakarta')->utc(),
        ]);
    };
    // Keadaan tersimpan langsung (kolom jadwal mundur tidak fillable); pemasangan lewat Action dipakai pada kasus pasang, ubah, dan hapus.
    $this->storeDelay = fn (AppointmentSession $session, int $minutes, string $setAt): bool => $session->forceFill([
        'delay_minutes' => $minutes, 'delay_reason' => SessionDelayReason::DoctorLate, 'delay_note' => null,
        'delay_set_by_user_id' => $this->actor->id, 'delay_set_at' => CarbonImmutable::parse($setAt, 'Asia/Jakarta')->utc(),
    ])->save();
    $this->saveDelay = fn (int $minutes, ?AppointmentSession $session = null) => app(SaveSessionDelay::class)->handle($session ?? $this->session, [
        'minutes' => $minutes, 'reason' => SessionDelayReason::DoctorLate, 'note' => null, 'apply_to_following' => false,
    ], $this->actor);
    $this->evaluate = fn (?AppointmentSession $session = null): int => app(MarkLateAppointments::class)->handle($session ?? $this->session);
});

it('D-521, D-780, spec §Evaluasi Terlambat (contoh 09.55): jadwal mundur 40 menit memindahkan batas ke 09.55; tepat 09.55.00 masih Terdaftar, 09.55.01 Terlambat', function () {
    $budi = ($this->addPatient)('Budi Santoso');
    ($this->storeDelay)($this->session, 40, '2026-12-16 09:10');
    $version = $this->session->refresh()->queue_version;

    ($this->at)('2026-12-16 09:55:00');
    expect(($this->evaluate)())->toBe(0)
        ->and($budi->refresh()->status)->toBe(AppointmentStatus::Registered)
        ->and(AppointmentEvent::query()->count())->toBe(0)
        ->and($this->session->refresh()->queue_version)->toBe($version);

    ($this->at)('2026-12-16 09:55:01');
    expect(($this->evaluate)())->toBe(1)
        ->and($budi->refresh()->status)->toBe(AppointmentStatus::Late)
        ->and($this->session->refresh()->queue_version)->toBe($version + 1);
    $event = AppointmentEvent::query()->sole();
    expect($event->appointment_id)->toBe($budi->id)->and($event->actor_user_id)->toBeNull();
});

it('D-521, D-780, spec §Evaluasi Terlambat (Dewi 09.20): disetujui saat sesi berjalan → batas 09.20 + 40 + 15 = 10.15; tepat 10.15.00 masih Terdaftar, 10.15.01 Terlambat', function () {
    $dewi = ($this->addPatient)('Dewi Lestari', approvedAt: '2026-12-16 09:20');
    ($this->storeDelay)($this->session, 40, '2026-12-16 09:10');

    ($this->at)('2026-12-16 10:15:00');
    expect(($this->evaluate)())->toBe(0)->and($dewi->refresh()->status)->toBe(AppointmentStatus::Registered);

    ($this->at)('2026-12-16 10:15:01');
    expect(($this->evaluate)())->toBe(1)->and($dewi->refresh()->status)->toBe(AppointmentStatus::Late);
});

it('D-780, spec §Evaluasi Terlambat: jadwal mundur dihapus pukul 09.30 → evaluasi berikutnya memakai batas 09.15 lagi dan pasien Terdaftar menjadi Terlambat', function () {
    $budi = ($this->addPatient)('Budi Santoso');
    ($this->saveDelay)(40);

    ($this->at)('2026-12-16 09:29:59');
    expect(($this->evaluate)())->toBe(0)->and($budi->refresh()->status)->toBe(AppointmentStatus::Registered);

    ($this->at)('2026-12-16 09:30:00');
    app(RemoveSessionDelay::class)->handle($this->session, $this->actor);
    expect(($this->evaluate)())->toBe(1)->and($budi->refresh()->status)->toBe(AppointmentStatus::Late);
});

it('D-780, spec §Evaluasi Terlambat: jadwal mundur diperkecil dari 40 ke 10 pukul 09.30 → batas menjadi 09.25 dan pasien Terdaftar menjadi Terlambat', function () {
    $budi = ($this->addPatient)('Budi Santoso');
    ($this->saveDelay)(40);

    ($this->at)('2026-12-16 09:30:00');
    expect(($this->evaluate)())->toBe(0)->and($budi->refresh()->status)->toBe(AppointmentStatus::Registered);

    ($this->saveDelay)(10);
    expect(($this->evaluate)())->toBe(1)->and($budi->refresh()->status)->toBe(AppointmentStatus::Late);
});

it('D-150, spec §Evaluasi Terlambat: pasien yang sudah Terlambat tetap Terlambat saat jadwal mundur dipasang, diperbesar, diperkecil, dan dihapus, tanpa event baru', function () {
    $budi = ($this->addPatient)('Budi Santoso');
    ($this->at)('2026-12-16 09:16:00');
    expect(($this->evaluate)())->toBe(1)->and($budi->refresh()->status)->toBe(AppointmentStatus::Late);

    foreach ([
        'dipasang 40' => fn () => ($this->saveDelay)(40),
        'diperbesar 60' => fn () => ($this->saveDelay)(60),
        'diperkecil 10' => fn () => ($this->saveDelay)(10),
        'dihapus' => fn () => app(RemoveSessionDelay::class)->handle($this->session, $this->actor),
    ] as $step => $change) {
        $change();
        $version = $this->session->refresh()->queue_version;

        expect(($this->evaluate)())->toBe(0, $step)
            ->and($budi->refresh()->status)->toBe(AppointmentStatus::Late, $step)
            ->and(AppointmentEvent::query()->count())->toBe(1, $step)
            ->and($this->session->refresh()->queue_version)->toBe($version, $step);
    }
});

it('D-150: toleransi dokter null tetap tidak dievaluasi walau ada jadwal mundur aktif', function () {
    $this->doctor->update(['late_after_minutes' => null]);
    $budi = ($this->addPatient)('Budi Santoso');
    ($this->storeDelay)($this->session, 40, '2026-12-16 09:10');
    ($this->at)('2026-12-16 11:00');

    expect(($this->evaluate)())->toBe(0)->and($budi->refresh()->status)->toBe(AppointmentStatus::Registered);
});

it('D-494, D-637: sesi Dibatalkan atau Ditutup dengan jadwal mundur tersimpan tidak diproses', function (SessionState $state) {
    $budi = ($this->addPatient)('Budi Santoso');
    ($this->storeDelay)($this->session, 40, '2026-12-16 09:10');
    $this->session->forceFill(['state' => $state])->save();
    ($this->at)('2026-12-16 11:00');

    expect(($this->evaluate)())->toBe(0)->and($budi->refresh()->status)->toBe(AppointmentStatus::Registered);
})->with([SessionState::Cancelled, SessionState::Closed]);

it('D-707, D-780: jadwal mundur tersimpan yang tidak aktif (dipasang sehari sebelum hari sesi) tidak dihitung; batas 09.15', function () {
    $budi = ($this->addPatient)('Budi Santoso');
    ($this->storeDelay)($this->session, 40, '2026-12-15 10:00');

    ($this->at)('2026-12-16 09:15:01');
    expect(($this->evaluate)())->toBe(1)->and($budi->refresh()->status)->toBe(AppointmentStatus::Late);
});

it('D-707, D-780: sesi 22.30–23.30 WIB; sesudah hari sesi berakhir tanda tidak aktif, sehingga batas 00.35 kembali menjadi 23.35', function () {
    $session = ($this->makeSession)('2026-12-16 22:30', '2026-12-16 23:30');
    $sari = ($this->addPatient)('Sari Wulandari', approvedAt: '2026-12-16 23:20', session: $session);
    ($this->storeDelay)($session, 60, '2026-12-16 22:35');

    ($this->at)('2026-12-16 23:59:59');
    expect(($this->evaluate)($session))->toBe(0)->and($sari->refresh()->status)->toBe(AppointmentStatus::Registered);

    ($this->at)('2026-12-17 00:00:00');
    expect(($this->evaluate)($session))->toBe(1)->and($sari->refresh()->status)->toBe(AppointmentStatus::Late);
});

it('D-707, D-780: sesi lintas tengah malam 23.30–02.00 WIB dengan jadwal mundur 40 menit; batas 00.25; tepat 00.25.00 Terdaftar, 00.25.01 Terlambat', function () {
    $session = ($this->makeSession)('2026-12-16 23:30', '2026-12-17 02:00');
    $budi = ($this->addPatient)('Budi Santoso', session: $session);
    ($this->storeDelay)($session, 40, '2026-12-16 23:40');

    ($this->at)('2026-12-17 00:25:00');
    expect(($this->evaluate)($session))->toBe(0)->and($budi->refresh()->status)->toBe(AppointmentStatus::Registered);

    ($this->at)('2026-12-17 00:25:01');
    expect(($this->evaluate)($session))->toBe(1)->and($budi->refresh()->status)->toBe(AppointmentStatus::Late);
});

it('D-50, D-780: cabang Asia/Jayapura; sesi 09.00–12.00 WIT, dipasang 08.00 WIT (23.00 UTC hari sebelumnya), batas 09.55 WIT', function () {
    $jayapura = Branch::factory()->withOpeningHours()->create(['timezone' => 'Asia/Jayapura']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $jayapura->id]);
    $session = ($this->makeSession)('2026-12-16 09:00', '2026-12-16 12:00', $jayapura);
    $budi = ($this->addPatient)('Budi Santoso', approvedAt: '2026-12-15 10:00', session: $session);
    ($this->at)('2026-12-16 08:00', 'Asia/Jayapura');
    expect(now('UTC')->format('Y-m-d H:i'))->toBe('2026-12-15 23:00');
    ($this->saveDelay)(40, $session);

    ($this->at)('2026-12-16 09:55:00', 'Asia/Jayapura');
    expect(($this->evaluate)($session))->toBe(0)->and($budi->refresh()->status)->toBe(AppointmentStatus::Registered);

    ($this->at)('2026-12-16 09:55:01', 'Asia/Jayapura');
    expect(($this->evaluate)($session))->toBe(1)->and($budi->refresh()->status)->toBe(AppointmentStatus::Late);
});

it('D-780, D-637: jadwal mundur yang dipasang sesudah sesi terpilih sebagai kandidat tetapi sebelum dikunci dibaca dari baris terkunci; 09.20 masih Terdaftar', function () {
    $budi = ($this->addPatient)('Budi Santoso');
    ($this->at)('2026-12-16 09:20');
    $installedOnce = false;
    DB::listen(function ($query) use (&$installedOnce): void {
        if (! $installedOnce && str_contains($query->sql, 'from `appointment_sessions`') && str_contains($query->sql, 'exists')) {
            $installedOnce = true;
            DB::table('appointment_sessions')->where('id', $this->session->id)->update([
                'delay_minutes' => 40, 'delay_reason' => SessionDelayReason::DoctorLate->value,
                'delay_set_by_user_id' => $this->actor->id, 'delay_set_at' => now('UTC'),
            ]);
        }
    });

    expect(app(MarkLateAppointments::class)->handle())->toBe(0)
        ->and($installedOnce)->toBeTrue()
        ->and($budi->refresh()->status)->toBe(AppointmentStatus::Registered);
});

it('D-150, D-780: pemicu lain memakai batas yang sama — 09.30 Terdaftar, 09.55.01 Terlambat', function (string $trigger) {
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $patient = Patient::query()->where('account_user_id', $owner->id)->sole();
    $patient->update(['name' => 'Budi Santoso']);
    $appointment = Appointment::factory()->registered()->for($this->session, 'session')->for($patient)->create([
        'queue_number' => 1, 'sort_order' => 1, 'approved_at' => CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta')->utc(),
    ]);
    ($this->storeDelay)($this->session, 40, '2026-12-16 09:10');
    $read = fn (): string => $trigger === 'status pasien'
        ? $this->actingAs($owner)->getJson('/polling/my-appointments/'.$appointment->id)->assertOk()->json('status')
        : $this->actingAs($this->staff)->getJson('/polling/staff/sessions/'.$this->session->id.'/queue')->assertOk()->json('appointments.0.status');

    ($this->at)('2026-12-16 09:30');
    expect($read())->toBe('registered');

    ($this->at)('2026-12-16 09:55:01');
    expect($read())->toBe('late')->and($appointment->refresh()->status)->toBe(AppointmentStatus::Late);
})->with(['status pasien', 'polling antrean petugas']);
