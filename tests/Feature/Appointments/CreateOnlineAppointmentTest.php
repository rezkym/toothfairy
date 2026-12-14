<?php

use App\Actions\Appointments\CreateOnlineAppointment;
use App\Enums\AppointmentEventType;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

function assertOnlineAppointmentRejected(Closure $attempt, string $field, string $message): void
{
    try {
        $attempt();
        test()->fail('Pendaftaran seharusnya ditolak.');
    } catch (ValidationException $exception) {
        expect($exception->status)->toBe(422)
            ->and($exception->errors())->toBe([$field => [$message]]);
    }
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-10 10:00:00', 'UTC'));
    $this->owner = User::factory()->patientWithSelfProfile()->create();
    $this->patient = Patient::query()->where('account_user_id', $this->owner->id)->sole();
    $this->session = AppointmentSession::factory()->withPractice()->for(Branch::factory()->state(['timezone' => 'Asia/Jakarta']))
        ->create(['starts_at' => '2026-11-20 08:00:00', 'ends_at' => '2026-11-20 08:30:00', 'queue_version' => 7]);
});

it('BOOK-02/14/15/19, D-115/116: menyimpan pengajuan pasien terpilih referensi event dan versi tanpa antrean', function () {
    $appointment = app(CreateOnlineAppointment::class)->handle($this->owner, $this->patient, $this->session);

    expect($appointment)->toBeInstanceOf(Appointment::class)
        ->source->toBe(AppointmentSource::Online)
        ->status->toBe(AppointmentStatus::PendingApproval);
    $this->assertDatabaseHas('appointments', [
        'id' => $appointment->id, 'patient_id' => $this->patient->id,
        'appointment_session_id' => $this->session->id, 'created_by_user_id' => $this->owner->id,
        'reference_number' => 'BK-20261120-0001', 'source' => 'online', 'status' => 'pending_approval',
        'approved_by_user_id' => null, 'approved_at' => null, 'queue_number' => null, 'sort_order' => null,
        'rejection_reason' => null, 'checked_in_at' => null, 'cancelled_at' => null,
        'cancelled_by_user_id' => null, 'cancellation_reason' => null, 'rescheduled_from_appointment_id' => null,
    ]);
    $this->assertDatabaseHas('appointment_events', [
        'appointment_id' => $appointment->id, 'event_type' => AppointmentEventType::StatusChanged->value,
        'from_status' => null, 'to_status' => 'pending_approval', 'actor_user_id' => $this->owner->id,
        'reason' => null, 'from_sort_order' => null, 'to_sort_order' => null, 'occurred_at' => '2026-11-10 10:00:00',
    ]);
    $this->assertDatabaseHas('number_sequences', ['key' => 'appointment_reference:20261120', 'last_number' => 1]);
    $this->assertDatabaseCount('appointments', 1);
    $this->assertDatabaseCount('appointment_events', 1);
    expect($this->session->fresh())->queue_version->toBe(8)->current_appointment_id->toBeNull();
    expect($this->session->appointments()->consumingCapacity()->count())->toBe(1);
});

it('TC-02, BOOK-04/15: menolak pasien keenam pada kapasitas lima tanpa perubahan data', function () {
    Appointment::factory()->pendingApproval()->count(5)->for($this->session, 'session')->create();
    // D-547: pendaftaran factory ikut memesan nomor di tanggal ini; yang dijaga: pendaftaran ditolak tidak mengubah deret nomor.
    $sequences = DB::table('number_sequences')->orderBy('key')->get()->toJson();

    assertOnlineAppointmentRejected(
        fn () => app(CreateOnlineAppointment::class)->handle($this->owner, $this->patient, $this->session),
        'appointment_session_id', 'Kuota sesi ini sudah penuh. Silakan pilih sesi lain.',
    );

    $this->assertDatabaseCount('appointments', 5);
    $this->assertDatabaseCount('appointment_events', 0);
    // domains/04-booking/data.md §2 butir 5 dan 03-data-model.md §5: nomor ikut batal bila pendaftaran gagal, jadi isi number_sequences tidak berubah.
    expect(DB::table('number_sequences')->orderBy('key')->get()->toJson())->toBe($sequences);
    expect($this->session->fresh()->queue_version)->toBe(7);
});

// D-639 (domains/04-booking/spec.md §4.3 butir 5 tabel): menggantikan loop lama yang menyamakan "ganda" dan "kuota"; Tidak Hadir kini
// tetap ditolak sebagai ganda (BOOK-03) tetapi tidak lagi memenuhi kuota (pasien lain diterima).
it('TC-03, BOOK-03/04, D-97/116, D-639: ganda mengikuti tujuh status pendaftaran aktif, kuota enam status pemakai kuota, tanpa Ditolak dan Dibatalkan', function () {
    // Harapan dari domains/04-booking/spec.md §4.3 butir 5 tabel; tidak diturunkan dari method enum yang sedang diuji integrasinya.
    $statuses = [
        // [status, label, ganda (BOOK-03), memakai kuota]
        [AppointmentStatus::PendingApproval, 'Menunggu Persetujuan', true, true],
        [AppointmentStatus::Registered, 'Terdaftar', true, true],
        [AppointmentStatus::Waiting, 'Menunggu', true, true],
        [AppointmentStatus::InService, 'Sedang Diperiksa', true, true],
        [AppointmentStatus::Completed, 'Selesai', true, true],
        [AppointmentStatus::Late, 'Terlambat', true, true],
        [AppointmentStatus::NoShow, 'Tidak Hadir', true, false],
        [AppointmentStatus::Rejected, 'Ditolak', false, false],
        [AppointmentStatus::Cancelled, 'Dibatalkan', false, false],
    ];
    $acceptedByOthers = 0;
    foreach ($statuses as $index => [$status, $label, $duplicate, $consumesCapacity]) {
        // Jam sesi dibedakan per iterasi agar aturan jam beririsan per pasien (04 spec §4.3) tidak ikut menolak pasien yang sama.
        $startsAt = now('UTC')->addDay()->setTime(8, 0)->addHours($index);
        $session = AppointmentSession::factory()->withPractice()->withCapacity(1)->create(['starts_at' => $startsAt, 'ends_at' => $startsAt->addMinutes(30)]);
        Appointment::factory()->for($session, 'session')->create(['patient_id' => $this->patient->id, 'status' => $status]);

        if ($duplicate) {
            assertOnlineAppointmentRejected(
                fn () => app(CreateOnlineAppointment::class)->handle($this->owner, $this->patient, $session),
                'patient_id', $this->patient->name.' sudah terdaftar di sesi ini ('.$label.')',
            );
        }
        $otherPatient = Patient::factory()->create(['account_user_id' => $this->owner->id]);
        if ($consumesCapacity) {
            assertOnlineAppointmentRejected(
                fn () => app(CreateOnlineAppointment::class)->handle($this->owner, $otherPatient, $session),
                'appointment_session_id', 'Kuota sesi ini sudah penuh. Silakan pilih sesi lain.',
            );
            expect($session->appointments()->count())->toBe(1);
            expect($session->fresh()->queue_version)->toBe(0);
        } elseif ($duplicate) {
            // Tidak Hadir: tempatnya sudah kembali ke kuota, pasien lain diterima.
            expect(app(CreateOnlineAppointment::class)->handle($this->owner, $otherPatient, $session)->status)->toBe(AppointmentStatus::PendingApproval);
            $acceptedByOthers++;
            expect($session->appointments()->count())->toBe(2);
            expect($session->appointments()->consumingCapacity()->count())->toBe(1);
            expect($session->fresh()->queue_version)->toBe(1);
        } else {
            $appointment = app(CreateOnlineAppointment::class)->handle($this->owner, $this->patient, $session);
            expect($appointment->status)->toBe(AppointmentStatus::PendingApproval);
            expect($session->appointments()->count())->toBe(2);
            expect($session->appointments()->consumingCapacity()->count())->toBe(1);
            expect($session->fresh()->queue_version)->toBe(1);
        }
    }
    expect($acceptedByOthers)->toBe(1);
    $this->assertDatabaseCount('appointment_events', 3);
});

it('BOOK-12: menerima sesi mendatang berjalan tepat mulai dan sesaat sebelum berakhir', function (string $startsAt, string $endsAt) {
    $this->session->update(['starts_at' => $startsAt, 'ends_at' => $endsAt]);

    $appointment = app(CreateOnlineAppointment::class)->handle($this->owner, $this->patient, $this->session);

    expect($appointment->status)->toBe(AppointmentStatus::PendingApproval);
})->with([
    'mendatang' => ['2026-11-10 10:00:01', '2026-11-10 10:30:00'],
    'tepat mulai' => ['2026-11-10 10:00:00', '2026-11-10 10:30:00'],
    'berjalan hingga satu detik terakhir' => ['2026-11-10 09:30:00', '2026-11-10 10:00:01'],
]);

it('BOOK-12, D-116: menolak sesi ditutup dibatalkan tepat berakhir dan sudah selesai', function (SessionState $state, string $endsAt) {
    $this->session->update(['state' => $state, 'starts_at' => '2026-11-10 09:30:00', 'ends_at' => $endsAt]);

    assertOnlineAppointmentRejected(
        fn () => app(CreateOnlineAppointment::class)->handle($this->owner, $this->patient, $this->session),
        'appointment_session_id', 'Sesi ini sudah ditutup',
    );
    $this->assertDatabaseCount('appointments', 0);
    $this->assertDatabaseCount('appointment_events', 0);
    expect($this->session->fresh()->queue_version)->toBe(7);
})->with([
    'ditutup' => [SessionState::Closed, '2026-11-10 10:30:00'],
    'dibatalkan' => [SessionState::Cancelled, '2026-11-10 10:30:00'],
    'tepat berakhir' => [SessionState::Open, '2026-11-10 10:00:00'],
    'selesai' => [SessionState::Open, '2026-11-10 09:59:59'],
]);

it('TC-46, D-98/105/116: menerima seluruh tanggal horizon lokal dan menolak tanggal berikutnya termasuk akhir bulan', function (string $now, string $timezone, int $months, string $lastLocalDate) {
    $this->travelTo(CarbonImmutable::parse($now, 'UTC'));
    config(['clinic.booking_horizon_months' => $months]);
    $branch = Branch::factory()->create(['timezone' => $timezone]);
    // Tanggal harapan literal ditetapkan dari keputusan, bukan menghitung ulang algoritme Action.
    $lastStart = CarbonImmutable::parse($lastLocalDate.' 23:59:59', $timezone)->setTimezone('UTC');
    $session = AppointmentSession::factory()->withPractice()->for($branch)->create(['starts_at' => $lastStart, 'ends_at' => $lastStart->addMinutes(30)]);
    $afterStart = $lastStart->addSecond();
    $afterSession = AppointmentSession::factory()->withPractice()->for($branch)->create(['starts_at' => $afterStart, 'ends_at' => $afterStart->addMinutes(30)]);

    $appointment = app(CreateOnlineAppointment::class)->handle($this->owner, $this->patient, $session);

    expect($appointment->status)->toBe(AppointmentStatus::PendingApproval);
    assertOnlineAppointmentRejected(
        fn () => app(CreateOnlineAppointment::class)->handle($this->owner, $this->patient, $afterSession),
        'appointment_session_id', "Pendaftaran paling jauh {$months} bulan ke depan. Silakan pilih sesi lain.",
    );
    expect($afterSession->appointments()->count())->toBe(0);
    expect($afterSession->fresh()->queue_version)->toBe(0);
    $this->assertDatabaseCount('appointments', 1);
    $this->assertDatabaseCount('appointment_events', 1);
})->with([
    'dua belas bulan WIB sesudah UTC berganti tanggal lokal' => ['2026-11-10 23:30:00', 'Asia/Jakarta', 12, '2027-11-11'],
    'tanggal lokal WIT berbeda UTC' => ['2026-11-10 16:00:00', 'Asia/Jayapura', 12, '2027-11-11'],
    'config satu bulan akhir Januari' => ['2027-01-31 02:00:00', 'Asia/Makassar', 1, '2027-02-28'],
    'tahun kabisat dijepit tahun berikutnya' => ['2028-02-29 02:00:00', 'Asia/Jakarta', 12, '2029-02-28'],
    'akhir Januari menuju Februari kabisat' => ['2028-01-31 02:00:00', 'Asia/Jakarta', 1, '2028-02-29'],
]);

it('TC-40, BOOK-13/15: satu pasien dapat mengajukan banyak sesi dengan kuota dan referensi masing-masing', function () {
    $sessions = [
        $this->session,
        AppointmentSession::factory()->withPractice()->for($this->session->branch)->create(['starts_at' => '2026-11-20 09:00:00', 'ends_at' => '2026-11-20 09:30:00']),
        AppointmentSession::factory()->withPractice()->for($this->session->branch)->create(['starts_at' => '2026-11-21 08:00:00', 'ends_at' => '2026-11-21 08:30:00']),
    ];
    $references = [];
    foreach ($sessions as $session) {
        $version = $session->queue_version;
        $appointment = app(CreateOnlineAppointment::class)->handle($this->owner, $this->patient, $session);
        $references[] = $appointment->reference_number;
        expect($appointment->status)->toBe(AppointmentStatus::PendingApproval);
        expect($session->appointments()->consumingCapacity()->count())->toBe(1);
        expect($session->fresh()->queue_version)->toBe($version + 1);
    }
    expect($references)->toBe(['BK-20261120-0001', 'BK-20261120-0002', 'BK-20261121-0001']);
    $this->assertDatabaseCount('appointments', 3);
    $this->assertDatabaseCount('appointment_events', 3);
});

it('BOOK-19, D-116: menolak pasien akun lain offline dan pasien yang baru dipindahkan meski menerima model lama', function (string $scope) {
    $patient = match ($scope) {
        'akun lain' => Patient::factory()->create(['account_user_id' => User::factory()->create()->id]),
        'offline' => Patient::factory()->create(),
        'dipindahkan' => $this->patient,
    };
    if ($scope === 'dipindahkan') {
        Patient::query()->whereKey($patient->id)->update(['account_user_id' => User::factory()->create()->id]);
    }

    assertOnlineAppointmentRejected(
        fn () => app(CreateOnlineAppointment::class)->handle($this->owner, $patient, $this->session),
        'patient_id', 'Pasien yang dipilih tidak tersedia dalam akun Anda. Silakan pilih pasien lain.',
    );
    $this->assertDatabaseCount('appointments', 0);
    $this->assertDatabaseCount('appointment_events', 0);
    expect($this->session->fresh()->queue_version)->toBe(7);
})->with(['akun lain', 'offline', 'dipindahkan']);

it('D-116: memuat ulang state waktu dan kapasitas sesi tanpa mengubah model masukan', function (string $attribute, mixed $value, string $message) {
    $before = $this->session->getAttributes();
    AppointmentSession::query()->whereKey($this->session->id)->update([$attribute => $value]);

    assertOnlineAppointmentRejected(
        fn () => app(CreateOnlineAppointment::class)->handle($this->owner, $this->patient, $this->session),
        'appointment_session_id', $message,
    );
    expect($this->session->getAttributes())->toBe($before);
    $this->assertDatabaseCount('appointments', 0);
})->with([
    'state baru ditutup' => ['state', 'closed', 'Sesi ini sudah ditutup'],
    'waktu selesai berubah' => ['ends_at', '2026-11-10 10:00:00', 'Sesi ini sudah ditutup'],
    'kuota baru nol' => ['capacity', 0, 'Kuota sesi ini sudah penuh. Silakan pilih sesi lain.'],
]);

it('domains/04-booking/backend.md §3, D-116: berhenti pada pelanggaran pertama sesuai urutan validasi', function (string $first) {
    $this->session->update(['starts_at' => '2028-11-20 08:00:00', 'ends_at' => '2028-11-20 08:30:00', 'capacity' => 1]);
    Appointment::factory()->for($this->session, 'session')->create(['patient_id' => $this->patient->id]);
    if ($first === 'ownership') {
        $this->patient->update(['account_user_id' => null]);
    }
    if (in_array($first, ['ownership', 'state'], true)) {
        $this->session->update(['state' => SessionState::Closed]);
    }
    if ($first === 'duplicate') {
        $this->session->update(['starts_at' => '2026-11-20 08:00:00', 'ends_at' => '2026-11-20 08:30:00']);
    }
    [$field, $message] = match ($first) {
        'ownership' => ['patient_id', 'Pasien yang dipilih tidak tersedia dalam akun Anda. Silakan pilih pasien lain.'],
        'state' => ['appointment_session_id', 'Sesi ini sudah ditutup'],
        'horizon' => ['appointment_session_id', 'Pendaftaran paling jauh 12 bulan ke depan. Silakan pilih sesi lain.'],
        'duplicate' => ['patient_id', $this->patient->name.' sudah terdaftar di sesi ini (Menunggu Persetujuan)'],
    };

    assertOnlineAppointmentRejected(
        fn () => app(CreateOnlineAppointment::class)->handle($this->owner, $this->patient, $this->session), $field, $message,
    );
    $this->assertDatabaseCount('appointments', 1);
    $this->assertDatabaseCount('appointment_events', 0);
    expect($this->session->fresh()->queue_version)->toBe(7);
})->with(['ownership', 'state', 'horizon', 'duplicate']);

it('domains/04-booking/data.md §3, D-116: gagal mencatat event atau versi membatalkan booking event dan reservasi referensi', function (string $failure) {
    $eventName = $failure === 'event' ? 'eloquent.created: '.AppointmentEvent::class : 'eloquent.updated: '.AppointmentSession::class;
    Event::listen($eventName, fn () => throw new RuntimeException('Penyimpanan gagal.'));

    try {
        expect(fn () => app(CreateOnlineAppointment::class)->handle($this->owner, $this->patient, $this->session))
            ->toThrow(RuntimeException::class, 'Penyimpanan gagal.');
    } finally {
        Event::forget($eventName);
    }

    $this->assertDatabaseCount('appointments', 0);
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseMissing('number_sequences', ['key' => 'appointment_reference:20261120']);
    expect($this->session->fresh()->queue_version)->toBe(7);
    $appointment = app(CreateOnlineAppointment::class)->handle($this->owner, $this->patient, $this->session);
    expect($appointment->reference_number)->toBe('BK-20261120-0001');
})->with(['event', 'versi']);
