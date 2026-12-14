<?php

use App\Actions\Appointments\CreateOnlineAppointment;
use App\Actions\Appointments\CreateStaffAppointment;
use App\Enums\AppointmentEventType;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Exceptions\AppointmentCapacityExceeded;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

function staffAppointmentCapacityFailure(Closure $attempt): AppointmentCapacityExceeded
{
    try {
        $attempt();
        test()->fail('Kuota penuh harus ditolak.');
    } catch (AppointmentCapacityExceeded $exception) {
        expect($exception->status)->toBe(422)
            ->and($exception->errors())->toBe(['appointment_session_id' => ['Kuota sesi ini sudah penuh. Silakan pilih sesi lain.']]);

        return $exception;
    }
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 10:00:00', 'UTC'));
    $this->staff = User::factory()->doctor()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->patient = Patient::factory()->create();
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'starts_at' => '2036-11-20 08:00:00', 'ends_at' => '2036-11-20 08:30:00', 'queue_version' => 7,
    ]);
});

it('TC-54, D-115/126: langsung menyimpan Registered Offline beserta nomor referensi antrean persetujuan event dan versi', function (bool $hasAccount) {
    Notification::fake();
    if ($hasAccount) {
        $this->patient->update(['account_user_id' => User::factory()->create()->id, 'relationship_to_account' => 'child']);
    }
    $sessionBefore = $this->session->getAttributes();
    $patientBefore = $this->patient->getAttributes();
    $appointment = app(CreateStaffAppointment::class)->handle($this->staff, $this->patient, $this->session);

    expect($appointment)->toBeInstanceOf(Appointment::class)
        ->status->toBe(AppointmentStatus::Registered)->source->toBe(AppointmentSource::Offline);
    $this->assertDatabaseHas('appointments', [
        'id' => $appointment->id, 'patient_id' => $this->patient->id, 'appointment_session_id' => $this->session->id,
        'created_by_user_id' => $this->staff->id, 'approved_by_user_id' => $this->staff->id,
        'approved_at' => '2036-11-10 10:00:00', 'queue_number' => 1, 'sort_order' => 1,
        'reference_number' => 'BK-20361120-0001', 'status' => 'registered', 'source' => 'offline',
        'rejection_reason' => null, 'checked_in_at' => null, 'cancelled_at' => null,
        'cancelled_by_user_id' => null, 'cancellation_reason' => null, 'rescheduled_from_appointment_id' => null,
    ]);
    $this->assertDatabaseHas('appointment_events', [
        'appointment_id' => $appointment->id, 'event_type' => AppointmentEventType::StatusChanged->value,
        'from_status' => null, 'to_status' => 'registered', 'actor_user_id' => $this->staff->id,
        'reason' => null, 'from_sort_order' => null, 'to_sort_order' => null, 'occurred_at' => '2036-11-10 10:00:00',
    ]);
    $this->assertDatabaseCount('appointments', 1);
    $this->assertDatabaseCount('appointment_events', 1);
    $this->assertDatabaseHas('number_sequences', ['key' => 'appointment_reference:20361120', 'last_number' => 1]);
    expect($this->session->fresh())->queue_version->toBe(8)->current_appointment_id->toBeNull();
    expect($this->session->getAttributes())->toBe($sessionBefore)
        ->and($this->patient->getAttributes())->toBe($patientBefore);
    Notification::assertNothingSent();
    $this->assertDatabaseCount('notifications', 0);
})->with(['tanpa akun' => false, 'anggota akun lain' => true]);

it('TC-54, BOOK-05, D-126: nomor berikutnya memakai max seluruh sesi termasuk pembatalan tanpa mengikuti sort_order', function () {
    Appointment::factory()->registered()->for($this->session, 'session')->create(['queue_number' => 2, 'sort_order' => 40]);
    Appointment::factory()->registered()->for($this->session, 'session')->create(['queue_number' => 7, 'status' => AppointmentStatus::Cancelled]);
    Appointment::factory()->registered()->create(['queue_number' => 99]);

    $appointment = app(CreateStaffAppointment::class)->handle($this->staff, $this->patient, $this->session);

    expect($appointment)->queue_number->toBe(8)->sort_order->toBe(8);
});

it('TC-10, BOOK-04, D-126: online dan pasien offline memakai kuota dan urutan antrean sesi yang sama', function () {
    $this->session->update(['capacity' => 2]);
    $owner = User::factory()->patientWithSelfProfile()->create();
    $onlinePatient = Patient::query()->where('account_user_id', $owner->id)->sole();
    $online = app(CreateOnlineAppointment::class)->handle($owner, $onlinePatient, $this->session);
    $offline = app(CreateStaffAppointment::class)->handle($this->staff, $this->patient, $this->session);

    expect($online)->status->toBe(AppointmentStatus::PendingApproval)->queue_number->toBeNull();
    expect($offline)->queue_number->toBe(1)->and($this->session->appointments()->consumingCapacity()->count())->toBe(2);
    $failure = staffAppointmentCapacityFailure(fn () => app(CreateStaffAppointment::class)->handle($this->staff, Patient::factory()->create(), $this->session));
    expect($failure->alternativeSessions)->toHaveCount(0);
    $onlineFailure = staffAppointmentCapacityFailure(fn () => app(CreateOnlineAppointment::class)->handle($owner, Patient::factory()->create(['account_user_id' => $owner->id]), $this->session));
    expect($onlineFailure->alternativeSessions)->toHaveCount(0);
    expect($this->session->fresh()->queue_version)->toBe(9);
});

// D-639 (domains/04-booking/spec.md §4.3 butir 5 tabel): kolom ketiga baru memisahkan "ganda" (BOOK-03) dari "memakai kuota"; Tidak Hadir
// tetap ditolak sebagai ganda tetapi tidak lagi memenuhi kuota. Menggantikan dataset lama dengan satu kolom `true` untuk no_show.
it('BOOK-03/04, D-97/126, D-639: duplikat memakai tujuh status termasuk selesai terlambat dan tidak hadir, kuota memakai enam status tanpa tidak hadir', function (string $status, string $label, bool $duplicate, bool $consumesCapacity) {
    $this->session->update(['capacity' => 1]);
    Appointment::factory()->for($this->session, 'session')->create(['patient_id' => $this->patient->id, 'status' => $status]);
    if (! $duplicate) {
        expect(app(CreateStaffAppointment::class)->handle($this->staff, $this->patient, $this->session)->status)->toBe(AppointmentStatus::Registered);

        return;
    }
    try {
        app(CreateStaffAppointment::class)->handle($this->staff, $this->patient, $this->session);
        $this->fail('Duplikat harus ditolak sebelum kuota.');
    } catch (ValidationException $exception) {
        expect($exception)->not->toBeInstanceOf(AppointmentCapacityExceeded::class)
            ->and($exception->errors())->toBe(['patient_id' => [$this->patient->name.' sudah terdaftar di sesi ini ('.$label.')']]);
    }
    if (! $consumesCapacity) {
        // Tidak Hadir: tempatnya sudah kembali ke kuota, pasien lain diterima.
        expect(app(CreateStaffAppointment::class)->handle($this->staff, Patient::factory()->create(), $this->session)->status)->toBe(AppointmentStatus::Registered);

        return;
    }
    staffAppointmentCapacityFailure(fn () => app(CreateStaffAppointment::class)->handle($this->staff, Patient::factory()->create(), $this->session));
    $this->assertDatabaseCount('appointments', 1);
    $this->assertDatabaseCount('appointment_events', 0);
    expect($this->session->fresh()->queue_version)->toBe(7);
})->with([
    ['pending_approval', 'Menunggu Persetujuan', true, true], ['registered', 'Terdaftar', true, true],
    ['waiting', 'Menunggu', true, true], ['in_service', 'Sedang Diperiksa', true, true], ['completed', 'Selesai', true, true],
    ['late', 'Terlambat', true, true], ['no_show', 'Tidak Hadir', true, false], ['rejected', 'Ditolak', false, false], ['cancelled', 'Dibatalkan', false, false],
]);

it('TC-45, D-126: alternatif terdekat sesudah sesi diminta disaring sebelum batas config dan tidak mengubah data', function (int $limit) {
    config(['clinic.alternative_sessions_max' => $limit]);
    $this->session->update(['capacity' => 0]);
    $base = ['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id];
    // Semua penghalang dibuat sebelum sesi valid agar LIMIT yang terlalu awal terdeteksi.
    foreach ([
        ['starts_at' => '2036-11-19 08:00:00', 'ends_at' => '2036-11-19 08:30:00'],
        ['state' => SessionState::Closed], ['state' => SessionState::Cancelled], ['capacity' => 0],
        ['doctor_id' => Doctor::factory()->create()->id], ['branch_id' => Branch::factory()->create()->id],
        ['starts_at' => '2037-11-10 17:00:00', 'ends_at' => '2037-11-10 17:30:00'],
    ] as $index => $invalid) {
        $start = CarbonImmutable::parse('2036-11-20 08:10:00', 'UTC')->addMinutes($index);
        AppointmentSession::factory()->create(array_replace($base, ['starts_at' => $start, 'ends_at' => $start->addMinutes(30)], $invalid));
    }
    $duplicate = AppointmentSession::factory()->create($base + ['starts_at' => '2036-11-20 08:02:00', 'ends_at' => '2036-11-20 08:32:00']);
    Appointment::factory()->for($duplicate, 'session')->create(['patient_id' => $this->patient->id]);
    $full = AppointmentSession::factory()->create($base + ['starts_at' => '2036-11-20 08:03:00', 'ends_at' => '2036-11-20 08:33:00', 'capacity' => 1]);
    Appointment::factory()->for($full, 'session')->create(['status' => AppointmentStatus::Completed]);
    $valid = collect();
    foreach (['03:00', '01:00', '02:00', '02:01', '05:00', '04:00', '06:00'] as $time) {
        $start = CarbonImmutable::parse('2036-11-21 '.$time, 'UTC');
        $candidate = AppointmentSession::factory()->create($base + ['starts_at' => $start, 'ends_at' => $start->addMinutes(30), 'capacity' => 3]);
        Appointment::factory()->for($candidate, 'session')->create(['status' => AppointmentStatus::PendingApproval]);
        Appointment::factory()->for($candidate, 'session')->create(['status' => AppointmentStatus::Cancelled]);
        $valid->push($candidate);
    }
    // D-547: pendaftaran factory ikut memesan nomor di tanggal ini; yang dijaga: pendaftaran ditolak tidak mengubah deret nomor.
    $sequences = DB::table('number_sequences')->orderBy('key')->get()->toJson();
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        $queries[] = strtolower($query->sql);
    });

    $failure = staffAppointmentCapacityFailure(fn () => app(CreateStaffAppointment::class)->handle($this->staff, $this->patient, $this->session));

    $expected = [$valid[1]->id, $valid[2]->id, $valid[3]->id, $valid[0]->id, $valid[5]->id];
    expect($failure->alternativeSessions->modelKeys())->toBe(array_slice($expected, 0, $limit));
    foreach ($failure->alternativeSessions as $candidate) {
        expect($candidate)->filled_capacity->toBe(1)->remaining_capacity->toBe(2)
            ->doctor_id->toBe($this->doctor->id)->branch_id->toBe($this->branch->id)->state->toBe(SessionState::Open);
    }
    expect(collect($queries)->filter(fn (string $sql) => str_starts_with($sql, 'insert') || str_starts_with($sql, 'update')))->toHaveCount(0);
    $this->assertDatabaseCount('appointment_events', 0);
    // domains/04-booking/data.md §2 butir 5 dan 03-data-model.md §5: nomor ikut batal bila pendaftaran gagal, jadi isi number_sequences tidak berubah.
    expect(DB::table('number_sequences')->orderBy('key')->get()->toJson())->toBe($sequences);
    expect($this->session->fresh()->queue_version)->toBe(7);
})->with(['default lima' => 5, 'config dua' => 2]);

it('TC-45, D-116/126: alternatif menerima sesi berjalan dan seluruh tanggal horizon lokal termasuk akhir bulan', function () {
    $this->travelTo(CarbonImmutable::parse('2037-01-31 16:30:00', 'UTC'));
    config(['clinic.booking_horizon_months' => 1]);
    $this->session->update(['starts_at' => '2037-01-31 15:00:00', 'ends_at' => '2037-01-31 17:00:00', 'capacity' => 0]);
    $base = ['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id];
    $running = AppointmentSession::factory()->create($base + ['starts_at' => '2037-01-31 16:00:00', 'ends_at' => '2037-01-31 17:00:00']);
    $last = AppointmentSession::factory()->create($base + ['starts_at' => '2037-02-28 16:59:59', 'ends_at' => '2037-02-28 17:30:00']);
    AppointmentSession::factory()->create($base + ['starts_at' => '2037-02-28 17:00:00', 'ends_at' => '2037-02-28 17:30:00']);

    $failure = staffAppointmentCapacityFailure(fn () => app(CreateStaffAppointment::class)->handle($this->staff, $this->patient, $this->session));

    expect($failure->alternativeSessions->modelKeys())->toBe([$running->id, $last->id]);
});

it('BOOK-12, D-126: menerima sesi berjalan tepat mulai hingga satu detik sebelum selesai', function (string $startsAt) {
    $this->session->update(['starts_at' => $startsAt, 'ends_at' => '2036-11-10 10:00:01']);
    expect(app(CreateStaffAppointment::class)->handle($this->staff, $this->patient, $this->session)->status)->toBe(AppointmentStatus::Registered);
})->with(['2036-11-10 09:30:00', '2036-11-10 10:00:00']);

it('D-116/126: relasi model lama tidak menghindari validasi data sesi terbaru dan urutan pelanggaran pertama', function (string $first) {
    Appointment::factory()->for($this->session, 'session')->create(['patient_id' => $this->patient->id]);
    $this->session->load('doctor', 'branch');
    AppointmentSession::query()->whereKey($this->session->id)->update(match ($first) {
        'ditutup' => ['state' => 'closed', 'capacity' => 0],
        'dibatalkan' => ['state' => 'cancelled', 'capacity' => 0],
        'tepat selesai' => ['ends_at' => now(), 'capacity' => 0],
        'horizon' => ['starts_at' => '2037-11-10 17:00:00', 'ends_at' => '2037-11-10 17:30:00', 'capacity' => 0],
        'duplikat' => ['capacity' => 0],
    });
    [$field, $message] = match ($first) {
        'ditutup', 'dibatalkan', 'tepat selesai' => ['appointment_session_id', 'Sesi ini sudah ditutup'],
        'horizon' => ['appointment_session_id', 'Pendaftaran paling jauh 12 bulan ke depan. Silakan pilih sesi lain.'],
        'duplikat' => ['patient_id', $this->patient->name.' sudah terdaftar di sesi ini (Menunggu Persetujuan)'],
    };
    try {
        app(CreateStaffAppointment::class)->handle($this->staff, $this->patient, $this->session);
        $this->fail('Pelanggaran harus ditolak.');
    } catch (ValidationException $exception) {
        expect($exception)->not->toBeInstanceOf(AppointmentCapacityExceeded::class)
            ->and($exception->errors())->toBe([$field => [$message]]);
    }
    $this->assertDatabaseCount('appointment_events', 0);
    expect($this->session->fresh()->queue_version)->toBe(7);
})->with(['ditutup', 'dibatalkan', 'tepat selesai', 'horizon', 'duplikat']);

it('D-116/126: horizon menerima tanggal lokal terakhir dan menolak detik pertama tanggal berikutnya', function (string $timezone, string $lastStart) {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 16:00:00', 'UTC'));
    $this->branch->update(['timezone' => $timezone]);
    $start = CarbonImmutable::parse($lastStart, 'UTC');
    $this->session->update(['starts_at' => $start, 'ends_at' => $start->addMinutes(30)]);
    expect(app(CreateStaffAppointment::class)->handle($this->staff, $this->patient, $this->session)->status)->toBe(AppointmentStatus::Registered);
    $this->session->update(['starts_at' => $start->addSecond(), 'ends_at' => $start->addMinutes(30)]);
    try {
        app(CreateStaffAppointment::class)->handle($this->staff, Patient::factory()->create(), $this->session);
        $this->fail('Tanggal sesudah horizon harus ditolak.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe(['appointment_session_id' => ['Pendaftaran paling jauh 12 bulan ke depan. Silakan pilih sesi lain.']]);
    }
})->with(['WIB' => ['Asia/Jakarta', '2037-11-10 16:59:59'], 'WIT berganti tanggal lokal' => ['Asia/Jayapura', '2037-11-11 14:59:59']]);

it('ACCESS-07, D-126: permission wajib termasuk pemilik praktik dan Superadmin', function (string $role) {
    $user = $this->staff;
    if ($role === 'superadmin') {
        $user = User::factory()->create();
        $user->assignRole('superadmin');
    }
    Role::findByName($role)->revokePermissionTo('appointments.manage');
    try {
        app(CreateStaffAppointment::class)->handle($user, $this->patient, $this->session);
        $this->fail('Tanpa permission harus ditolak.');
    } catch (AuthorizationException $exception) {
        expect($exception->status())->not->toBe(404);
    }
    $this->assertDatabaseCount('appointments', 0);
})->with(['doctor', 'superadmin']);

it('ACCESS-07, D-126: asisten aktif hanya beroperasi pada pasangan dokter dan cabang tepat', function (string $scope) {
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->create();
    if ($scope === 'aktif') {
        expect(app(CreateStaffAppointment::class)->handle($assistant, $this->patient, $this->session)->approved_by_user_id)->toBe($assistant->id);

        return;
    }
    expect(Gate::forUser($assistant)->inspect('createForStaff', [Appointment::class, $this->session])->allowed())->toBeTrue();
    match ($scope) {
        'cabang lain' => $this->session->update(['branch_id' => Branch::factory()->create()->id]),
        'dokter lain' => $this->session->update(['doctor_id' => Doctor::factory()->create()->id]),
        'dicabut' => DoctorAssistantAssignment::query()->where('assistant_user_id', $assistant->id)->update(['status' => 'revoked']),
        'belum konfigurasi' => DoctorAssistantAssignment::query()->where('assistant_user_id', $assistant->id)->update(['status' => 'pending_configuration']),
        'dokter nonaktif' => $this->doctor->update(['is_active' => false]),
        'cabang nonaktif' => $this->branch->update(['is_active' => false]),
        'pasangan nonaktif' => DoctorBranch::query()->where('doctor_id', $this->doctor->id)->where('branch_id', $this->branch->id)->update(['is_active' => false]),
    };
    try {
        app(CreateStaffAppointment::class)->handle($assistant, $this->patient, $this->session);
        $this->fail('Di luar scope harus 404.');
    } catch (AuthorizationException $exception) {
        expect($exception->status())->toBe(404);
    }
    $this->assertDatabaseCount('appointments', 0);
    expect($this->session->fresh()->queue_version)->toBe(7);
})->with(['aktif', 'cabang lain', 'dokter lain', 'dicabut', 'belum konfigurasi', 'dokter nonaktif', 'cabang nonaktif', 'pasangan nonaktif']);

it('D-126, D-232: Superadmin melewati scope praktik tetapi pendaftaran baru ke praktik nonaktif ditolak', function () {
    $superadmin = User::factory()->create();
    $superadmin->assignRole('superadmin');
    expect(app(CreateStaffAppointment::class)->handle($superadmin, $this->patient, $this->session)->approved_by_user_id)->toBe($superadmin->id);

    $other = Patient::factory()->create();
    $this->doctor->update(['is_active' => false]);
    $this->branch->update(['is_active' => false]);
    DoctorBranch::query()->where('doctor_id', $this->doctor->id)->where('branch_id', $this->branch->id)->update(['is_active' => false]);
    try {
        app(CreateStaffAppointment::class)->handle($superadmin, $other, $this->session);
        $this->fail('Praktik nonaktif harus ditolak untuk Superadmin.');
    } catch (ValidationException $exception) {
        expect($exception->status)->toBe(422)->and($exception->errors())->toBe(['appointment_session_id' => ['Sesi ini sudah ditutup']]);
    }
    expect(Appointment::query()->where('patient_id', $other->id)->exists())->toBeFalse();
});

it('D-126: ID pasien atau sesi hilang ditolak dan pasien dibaca ulang', function (string $missing) {
    if ($missing === 'pasien') {
        $this->patient->id = 999999;
    } else {
        $this->session->id = 999999;
    }
    expect(fn () => app(CreateStaffAppointment::class)->handle($this->staff, $this->patient, $this->session))->toThrow(ModelNotFoundException::class);
    $this->assertDatabaseCount('appointments', 0);
})->with(['pasien', 'sesi']);

it('domains/04-booking/data.md §3, D-126: SELECT pertama mengunci sesi sebelum seluruh pembacaan scope dan validasi', function () {
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        if (str_starts_with(strtolower($query->sql), 'select')) {
            $queries[] = strtolower($query->sql);
        }
    });
    app(CreateStaffAppointment::class)->handle($this->staff, $this->patient, $this->session);
    expect($queries[0])->toContain('`appointment_sessions`')->toContain('for update');
});

it('TC-54, domains/04-booking/data.md §3, D-126: kegagalan event atau versi membatalkan pendaftaran antrean referensi dan seluruh efek', function (string $failure) {
    Notification::fake();
    $eventName = $failure === 'event' ? 'eloquent.created: '.AppointmentEvent::class : 'eloquent.updated: '.AppointmentSession::class;
    Event::listen($eventName, fn () => throw new RuntimeException('Penyimpanan gagal.'));
    try {
        expect(fn () => app(CreateStaffAppointment::class)->handle($this->staff, $this->patient, $this->session))->toThrow(RuntimeException::class, 'Penyimpanan gagal.');
    } finally {
        Event::forget($eventName);
    }
    $this->assertDatabaseCount('appointments', 0);
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseMissing('number_sequences', ['key' => 'appointment_reference:20361120']);
    expect($this->session->fresh()->queue_version)->toBe(7);
    Notification::assertNothingSent();
    $retry = app(CreateStaffAppointment::class)->handle($this->staff, $this->patient, $this->session);
    expect($retry)->reference_number->toBe('BK-20361120-0001')->queue_number->toBe(1);
})->with(['event', 'versi']);
