<?php

use App\Actions\Queue\SaveSessionDelay;
use App\Enums\AppointmentStatus;
use App\Enums\SessionDelayReason;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Tanda "Melewati jam praktik" di data antrean petugas (domains/05-queue/spec.md §Lewat jam praktik, D-523, D-781; domains/05-queue/backend.md §5):
 * kunci `session.past_hours_unserved_count` = jumlah pasien Terdaftar, Terlambat, atau Menunggu mulai tepat `ends_at` sampai hari sesi berakhir,
 * `null` di luar itu, pada sesi Dibatalkan, dan bila tidak ada yang tersisa. Halaman dan polling memakai data yang sama.
 * Sesi dasar: Rabu, 16 Desember 2026, 09.00–12.00 WIB, drg. Sari di Padang, dokter tanpa toleransi (`late_after_minutes` kosong).
 */
beforeEach(function () {
    $this->withoutVite();
    $this->zone = 'Asia/Jakarta';
    $this->doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->doctorUser->doctor()->sole();
    $this->doctor->update(['display_name' => 'drg. Sari']);
    $this->branch = Branch::factory()->create(['name' => 'Padang', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $this->at = fn (string $local) => $this->travelTo(CarbonImmutable::parse($local, $this->zone)->utc());
    $this->makeSession = fn (string $starts = '2026-12-16 09:00:00', string $ends = '2026-12-16 12:00:00', array $attributes = []): AppointmentSession => AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'capacity' => 10, 'queue_version' => 3,
        'starts_at' => CarbonImmutable::parse($starts, $this->zone)->utc(), 'ends_at' => CarbonImmutable::parse($ends, $this->zone)->utc(), ...$attributes,
    ]);
    $this->session = ($this->makeSession)();
    $this->number = 0;
    $this->makeRow = function (AppointmentStatus $status, ?AppointmentSession $session = null, array $attributes = []): Appointment {
        $this->number++;

        return Appointment::factory()->registered()->create([
            'appointment_session_id' => ($session ?? $this->session)->id, 'status' => $status,
            'queue_number' => $this->number, 'sort_order' => $this->number, ...$attributes,
        ]);
    };
    // Isi dasar P1: dua Menunggu, satu Terdaftar, satu Sedang Diperiksa.
    $this->seedBase = function (): void {
        ($this->makeRow)(AppointmentStatus::Waiting);
        ($this->makeRow)(AppointmentStatus::Waiting);
        ($this->makeRow)(AppointmentStatus::Registered);
        ($this->makeRow)(AppointmentStatus::InService);
    };
    $this->queueUrl = fn (?AppointmentSession $session = null): string => '/polling/staff/sessions/'.($session ?? $this->session)->id.'/queue';
    $this->pageSession = fn (?AppointmentSession $session = null): array => $this->actingAs($this->assistant)
        ->get('/staff/queue?session_id='.($session ?? $this->session)->id)->assertOk()->inertiaProps()['session'];
    $this->pollSession = fn (?AppointmentSession $session = null): array => $this->actingAs($this->assistant)
        ->getJson(($this->queueUrl)($session))->assertOk()->json('session');
    // Penentu dipanggil dengan penghitung yang mencatat apakah ia dijalankan.
    $this->determine = function (?AppointmentSession $session = null, int $remaining = 3): array {
        $ran = false;
        $value = ($session ?? $this->session)->refresh()->pastHoursUnservedCount(now('UTC'), function () use (&$ran, $remaining): int {
            $ran = true;

            return $remaining;
        });

        return ['value' => $value, 'ran' => $ran];
    };
});

it('domains/05-queue/spec.md §Lewat jam praktik, D-781: pukul 12.10 halaman dan polling sama-sama mengirim 3, dan objek session keduanya sama', function () {
    ($this->seedBase)();
    ($this->at)('2026-12-16 12:10:00');

    $page = ($this->pageSession)();
    $polled = ($this->pollSession)();

    expect($page['past_hours_unserved_count'])->toBe(3)->and($polled['past_hours_unserved_count'])->toBe(3)->and($polled)->toEqual($page);
});

it('domains/05-queue/spec.md §Lewat jam praktik, D-781: tanda tampil tepat pada ends_at, bukan sebelumnya, dan tetap sampai akhir hari sesi', function (string $local, ?int $expected) {
    ($this->seedBase)();
    ($this->at)($local);

    expect(($this->pollSession)()['past_hours_unserved_count'])->toBe($expected)->and(($this->pageSession)()['past_hours_unserved_count'])->toBe($expected);
})->with([
    'satu detik sebelum ends_at' => ['2026-12-16 11:59:59', null],
    'tepat pada ends_at' => ['2026-12-16 12:00:00', 3],
    'satu detik sebelum tengah malam' => ['2026-12-16 23:59:59', 3],
]);

it('domains/05-queue/spec.md §Lewat jam praktik, D-635: tengah malam hari berikutnya penentu mengembalikan null tanpa menjalankan penghitung, dan sesi keluar dari opsi (polling 404)', function () {
    ($this->seedBase)();
    ($this->at)('2026-12-17 00:00:00');

    $result = ($this->determine)();
    $this->actingAs($this->assistant)->getJson(($this->queueUrl)())->assertNotFound();

    expect($result)->toBe(['value' => null, 'ran' => false]);
});

it('domains/05-queue/spec.md §Lewat jam praktik: sebelum ends_at penghitung tidak dijalankan sama sekali', function () {
    ($this->at)('2026-12-16 11:59:59');

    expect(($this->determine)())->toBe(['value' => null, 'ran' => false]);
});

it('domains/05-queue/spec.md §Lewat jam praktik, D-523: hanya Terdaftar, Terlambat, dan Menunggu yang dihitung; status lain tidak', function (AppointmentStatus $status, ?int $expected) {
    ($this->makeRow)($status);
    ($this->at)('2026-12-16 12:10:00');

    expect(($this->pageSession)()['past_hours_unserved_count'])->toBe($expected)->and(($this->pollSession)()['past_hours_unserved_count'])->toBe($expected);
})->with([
    'Terdaftar' => [AppointmentStatus::Registered, 1],
    'Terlambat' => [AppointmentStatus::Late, 1],
    'Menunggu' => [AppointmentStatus::Waiting, 1],
    'Sedang Diperiksa' => [AppointmentStatus::InService, null],
    'Selesai' => [AppointmentStatus::Completed, null],
    'Tidak Hadir' => [AppointmentStatus::NoShow, null],
    'Menunggu Persetujuan' => [AppointmentStatus::PendingApproval, null],
    'Ditolak' => [AppointmentStatus::Rejected, null],
    'Dibatalkan' => [AppointmentStatus::Cancelled, null],
]);

it('domains/05-queue/spec.md §Lewat jam praktik: angka turun saat pasien ditandai Tidak Hadir dan tanda hilang di pasien terakhir (2, 1, kosong)', function () {
    $first = ($this->makeRow)(AppointmentStatus::Waiting);
    $second = ($this->makeRow)(AppointmentStatus::Waiting);
    ($this->at)('2026-12-16 12:10:00');
    $this->actingAs($this->assistant);

    expect(($this->pollSession)()['past_hours_unserved_count'])->toBe(2);
    $this->post(route('staff.appointments.no-show', $first), ['whatsapp_send' => false])->assertRedirect();
    expect(($this->pollSession)()['past_hours_unserved_count'])->toBe(1);
    $this->post(route('staff.appointments.no-show', $second), ['whatsapp_send' => false])->assertRedirect();
    expect(($this->pollSession)()['past_hours_unserved_count'])->toBeNull()->and(($this->pageSession)()['past_hours_unserved_count'])->toBeNull();
});

it('domains/05-queue/spec.md §Lewat jam praktik, D-781: sesi Ditutup tetap menampilkan tanda', function () {
    $this->session->update(['state' => SessionState::Closed]);
    ($this->makeRow)(AppointmentStatus::Registered);
    ($this->at)('2026-12-16 12:10:00');

    expect(($this->pageSession)()['past_hours_unserved_count'])->toBe(1)->and(($this->pollSession)()['past_hours_unserved_count'])->toBe(1);
});

it('domains/05-queue/spec.md §Lewat jam praktik, D-781: sesi Dibatalkan tidak pernah punya tanda dan penghitung tidak dijalankan', function () {
    $this->session->update(['state' => SessionState::Cancelled]);
    ($this->makeRow)(AppointmentStatus::Registered);
    ($this->at)('2026-12-16 12:10:00');

    expect(($this->determine)())->toBe(['value' => null, 'ran' => false]);
});

it('domains/05-queue/spec.md §Lewat jam praktik: cabang Asia/Jayapura memakai jam WIT (11.59.59 kosong, 12.00.00 dan 23.59.59 satu, tengah malam kosong)', function () {
    $this->zone = 'Asia/Jayapura';
    $this->branch->update(['timezone' => 'Asia/Jayapura']);
    $session = ($this->makeSession)();
    ($this->makeRow)(AppointmentStatus::Registered, $session);

    ($this->at)('2026-12-16 11:59:59');
    expect(($this->pollSession)($session)['past_hours_unserved_count'])->toBeNull();
    ($this->at)('2026-12-16 12:00:00');
    expect(($this->pollSession)($session)['past_hours_unserved_count'])->toBe(1);
    ($this->at)('2026-12-16 23:59:59');
    expect(($this->pollSession)($session)['past_hours_unserved_count'])->toBe(1);
    ($this->at)('2026-12-17 00:00:00');
    expect(($this->determine)($session, 1))->toBe(['value' => null, 'ran' => false]);
});

it('domains/05-queue/spec.md §Lewat jam praktik: sesi lintas tengah malam (22.00–01.00) tidak pernah menampilkan tanda karena hari sesinya berakhir pada ends_at', function () {
    $overnight = ($this->makeSession)('2026-12-16 22:00:00', '2026-12-17 01:00:00');
    ($this->makeRow)(AppointmentStatus::Registered, $overnight);

    ($this->at)('2026-12-17 00:59:59');
    expect(($this->pollSession)($overnight)['past_hours_unserved_count'])->toBeNull()->and(($this->determine)($overnight, 1)['ran'])->toBeFalse();
    ($this->at)('2026-12-17 01:00:00');
    expect(($this->determine)($overnight, 1))->toBe(['value' => null, 'ran' => false]);
});

it('domains/05-queue/spec.md §Lewat jam praktik: tanda jadwal mundur dan tanda lewat jam praktik tampil bersamaan dan terpisah', function () {
    ($this->seedBase)();
    ($this->at)('2026-12-16 12:10:00');
    app(SaveSessionDelay::class)->handle($this->session, [
        'minutes' => 40, 'reason' => SessionDelayReason::DoctorLate, 'note' => null, 'apply_to_following' => false,
    ], $this->doctorUser);

    $session = ($this->pollSession)();

    expect($session['delay']['minutes'])->toBe(40)->and($session['past_hours_unserved_count'])->toBe(3)
        ->and(($this->pageSession)()['past_hours_unserved_count'])->toBe(3);
});

it('domains/05-queue/spec.md §Lewat jam praktik, QUEUE-01 (hanya baca): membuka halaman dan polling pada 12.10 tidak mengubah status, versi antrean, maupun event', function () {
    ($this->seedBase)();
    ($this->at)('2026-12-16 12:10:00');
    $before = Appointment::query()->orderBy('id')->pluck('status', 'id')->map(fn (AppointmentStatus $status): string => $status->value)->all();

    ($this->pageSession)();
    ($this->pollSession)();

    expect(Appointment::query()->orderBy('id')->pluck('status', 'id')->map(fn (AppointmentStatus $status): string => $status->value)->all())->toBe($before)
        ->and($this->session->refresh()->queue_version)->toBe(3);
    $this->assertDatabaseCount('appointment_events', 0);
});

it('domains/05-queue/spec.md §Lewat jam praktik, domains/04-booking/spec.md §4.7: Pindah jadwal pasien Terdaftar ke sesi besok menurunkan hitungan sesi lama', function () {
    $moving = ($this->makeRow)(AppointmentStatus::Registered);
    ($this->makeRow)(AppointmentStatus::Waiting);
    ($this->makeRow)(AppointmentStatus::Waiting);
    $tomorrow = ($this->makeSession)('2026-12-17 09:00:00', '2026-12-17 12:00:00');
    ($this->at)('2026-12-16 12:10:00');

    expect(($this->pollSession)()['past_hours_unserved_count'])->toBe(3);
    $this->actingAs($this->assistant)->postJson(route('staff.appointments.reschedule', $moving), ['whatsapp_send' => false, 'appointment_session_id' => $tomorrow->id, 'reason' => 'Pasien minta besok'])->assertCreated();

    expect(($this->pollSession)()['past_hours_unserved_count'])->toBe(2)->and(($this->pageSession)()['past_hours_unserved_count'])->toBe(2);
});

it('04-security-privacy.md §Polling: ringkasan polling tamu tetap tujuh field dan status pemilik tetap sepuluh field; angka lewat jam tidak bocor ke pasien', function () {
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $patient = Patient::query()->where('account_user_id', $owner->id)->sole();
    ($this->seedBase)();
    $own = ($this->makeRow)(AppointmentStatus::Registered, null, ['patient_id' => $patient->id]);
    ($this->at)('2026-12-16 12:10:00');

    $summary = $this->getJson('/polling/sessions/'.$this->session->id.'/summary')->assertOk()->json();
    $status = $this->actingAs($owner)->getJson('/polling/my-appointments/'.$own->id)->assertOk()->json();

    expect(array_keys($summary))->toBe(['session_id', 'queue_version', 'capacity', 'remaining_capacity', 'current_queue_number', 'server_time', 'delay_minutes'])
        ->and(array_keys($status))->toBe(['session_id', 'queue_version', 'capacity', 'remaining_capacity', 'current_queue_number', 'server_time', 'delay_minutes', 'status', 'status_label', 'queue_number']);
});
