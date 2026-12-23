<?php

use App\Actions\Appointments\ApplyToSelectedAppointments;
use App\Actions\Appointments\ApproveAppointment;
use App\Actions\Appointments\CreateOnlineAppointment;
use App\Actions\Appointments\CreateStaffAppointment;
use App\Actions\Appointments\RescheduleAppointment;
use App\Actions\Queue\RestoreAppointmentToQueue;
use App\Enums\AppointmentStatus;
use App\Enums\SelectedAppointmentOutcome;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Support\WhatsappSendChoice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * PK-31, domains/04-booking/spec.md §4.3 (D-491, D-498, D-499, D-500, D-630..D-633): satu pasien tidak boleh punya dua
 * pendaftaran berjalan yang jam sesinya beririsan, lintas cabang, di semua jalur pendaftaran. Rumus irisan: domains/03-schedule-sessions/data.md §2.
 *
 * Sesi yang sudah ada (`$this->existing`): Kamis, 20 November 2036, 09.00-11.00 WIB (02:00-04:00 UTC), cabang "Padang Uji".
 * Sesi tujuan (`$this->target`): cabang "Bukittinggi Uji" (WITA), dokter lain; jamnya diatur tiap test.
 */
const OVERLAP_PATIENT_TEXT = ':name sudah punya pendaftaran lain di jam yang sama: Kamis, 20 November 2036 09.00–11.00 WIB di Padang Uji. Pilih sesi lain.';
const OVERLAP_STAFF_TEXT = ':name sudah punya pendaftaran lain di jam yang sama: :reference, Kamis, 20 November 2036 09.00–11.00 WIB di Padang Uji. Pilih sesi lain.';

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 00:00:00', 'UTC'));
    $this->owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->patient = Patient::factory()->create(['account_user_id' => $this->owner->id, 'name' => 'Siti Rahma']);
    $this->familyMember = Patient::factory()->create(['account_user_id' => $this->owner->id, 'name' => 'Anak Siti']);

    $this->branchPadang = Branch::factory()->create(['name' => 'Padang Uji', 'timezone' => 'Asia/Jakarta']);
    $this->doctorPadang = User::factory()->doctor()->create()->doctor()->sole();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctorPadang->id, 'branch_id' => $this->branchPadang->id]);
    $this->existing = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctorPadang->id, 'branch_id' => $this->branchPadang->id,
        'starts_at' => '2036-11-20 02:00:00', 'ends_at' => '2036-11-20 04:00:00',
    ]);

    $this->branchBukittinggi = Branch::factory()->create(['name' => 'Bukittinggi Uji', 'timezone' => 'Asia/Makassar']);
    $this->doctorTarget = User::factory()->doctor()->withCurrentConsent()->create()->doctor()->sole();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctorTarget->id, 'branch_id' => $this->branchBukittinggi->id]);
    $this->registrar = User::factory()->assistantOf($this->doctorTarget, $this->branchBukittinggi)->withCurrentConsent()->create();
    $this->target = fn (string $startsAt, string $endsAt): AppointmentSession => AppointmentSession::factory()->create([
        'doctor_id' => $this->doctorTarget->id, 'branch_id' => $this->branchBukittinggi->id, 'capacity' => 5,
        'starts_at' => $startsAt, 'ends_at' => $endsAt,
    ]);
    $this->book = fn (Patient $patient, AppointmentSession $session, AppointmentStatus $status = AppointmentStatus::Registered, array $attributes = []): Appointment => Appointment::factory()->create([
        'patient_id' => $patient->id, 'appointment_session_id' => $session->id, 'status' => $status,
        'created_by_user_id' => $this->owner->id, ...$attributes,
    ]);
    $this->clash = fn (AppointmentStatus $status = AppointmentStatus::Registered, ?Patient $patient = null): Appointment => ($this->book)($patient ?? $this->patient, $this->existing, $status);

    /**
     * Menjalankan satu jalur terhadap sesi tujuan `$target`. Jalur yang butuh pendaftaran sendiri (pindah, setujui, pulihkan)
     * membuatnya lebih dulu di sesi `$target` atau sesi asal yang tidak beririsan dengan siapa pun, lewat factory (tanpa pemeriksaan).
     */
    $this->attempt = function (string $path, Patient $patient, AppointmentSession $target) {
        $owner = $this->owner;
        $registrar = $this->registrar;
        $origin = fn (): Appointment => ($this->book)($patient, AppointmentSession::factory()->create([
            'doctor_id' => $this->doctorTarget->id, 'branch_id' => $this->branchBukittinggi->id,
            'starts_at' => '2036-11-25 02:00:00', 'ends_at' => '2036-11-25 03:00:00',
        ]));

        return match ($path) {
            'daring' => app(CreateOnlineAppointment::class)->handle($owner, $patient, $target),
            'walk-in' => app(CreateStaffAppointment::class)->handle($registrar, $patient, $target),
            'pindah mandiri' => app(RescheduleAppointment::class)->handle($origin(), $owner, $target, byStaff: false),
            'pindah petugas' => app(RescheduleAppointment::class)->handle($origin(), $registrar, $target, byStaff: true, whatsapp: new WhatsappSendChoice(false, null)),
            'setujui' => app(ApproveAppointment::class)->handle(($this->book)($patient, $target, AppointmentStatus::PendingApproval), $registrar, new WhatsappSendChoice(false, null)),
            'pulihkan' => (function () use ($patient, $target, $registrar) {
                $noShow = ($this->book)($patient, $target, AppointmentStatus::NoShow, ['queue_number' => 1, 'sort_order' => 1]);
                $this->travelTo($target->starts_at); // D-635: Pulihkan hanya pada hari sesi; harapan tidak berubah.

                return app(RestoreAppointmentToQueue::class)->handle($noShow, $registrar);
            })(),
        };
    };
    $this->errorsOf = function (Closure $attempt): array {
        try {
            $attempt();
        } catch (ValidationException $exception) {
            return $exception->errors();
        }

        return [];
    };
    $this->patientText = fn (string $name = 'Siti Rahma'): string => str_replace(':name', $name, OVERLAP_PATIENT_TEXT);
    $this->staffText = fn (Appointment $clash, string $name = 'Siti Rahma'): string => str_replace([':name', ':reference'], [$name, $clash->reference_number], OVERLAP_STAFF_TEXT);
    /** Teks menurut jalur: jalur pasien (daring, pindah mandiri) memakai teks pasien, sisanya teks petugas dengan nomor referensi. */
    $this->expectedErrors = function (string $path, Appointment $clash, string $name = 'Siti Rahma'): array {
        $key = $path === 'pulihkan' ? 'status' : 'patient_id';
        $text = in_array($path, ['daring', 'pindah mandiri'], true) ? ($this->patientText)($name) : ($this->staffText)($clash, $name);

        return [$key => [$text]];
    };
});

const OVERLAP_PATHS = ['daring', 'walk-in', 'pindah mandiri', 'pindah petugas', 'setujui', 'pulihkan'];

// ---------------------------------------------------------------- batas irisan, lintas cabang, keluarga

it('§4.3.2, 03/data.md §2: irisan satu menit ditolak di setiap jalur, lintas cabang, dengan pesan dan kunci yang tepat', function (string $path) {
    $clash = ($this->clash)();
    $target = ($this->target)('2036-11-20 03:59:00', '2036-11-20 05:00:00');

    $errors = ($this->errorsOf)(fn () => ($this->attempt)($path, $this->patient, $target));

    expect($errors)->toBe(($this->expectedErrors)($path, $clash))
        ->and(Appointment::query()->where('appointment_session_id', $target->id)->where('patient_id', $this->patient->id)->count())
        ->toBe(in_array($path, ['setujui', 'pulihkan'], true) ? 1 : 0);
})->with(OVERLAP_PATHS);

it('§4.3.2, 03/data.md §2: sesi yang tepat bersambung (selesai 11.00, mulai 11.00) diterima di setiap jalur', function (string $path, string $startsAt, string $endsAt) {
    ($this->clash)();
    $target = ($this->target)($startsAt, $endsAt);

    ($this->attempt)($path, $this->patient, $target);

    expect(Appointment::query()->where('appointment_session_id', $target->id)->where('patient_id', $this->patient->id)->count())->toBe(1);
})->with(function () {
    foreach (OVERLAP_PATHS as $path) {
        yield "$path, bersambung sesudah" => [$path, '2036-11-20 04:00:00', '2036-11-20 05:00:00'];
        yield "$path, bersambung sebelum" => [$path, '2036-11-20 01:00:00', '2036-11-20 02:00:00'];
    }
});

it('§4.3.4: anggota keluarga di akun yang sama pada jam yang sama diterima (per pasien, bukan per akun)', function (string $path) {
    ($this->clash)();
    $target = ($this->target)('2036-11-20 03:00:00', '2036-11-20 05:00:00');

    ($this->attempt)($path, $this->familyMember, $target);

    expect(Appointment::query()->where('appointment_session_id', $target->id)->where('patient_id', $this->familyMember->id)->count())->toBe(1);
})->with(['daring', 'walk-in', 'setujui']);

it('§4.3.5, D-499: hanya lima status berjalan yang menolak; Selesai, Tidak Hadir, Dibatalkan, dan Ditolak tidak', function (string $path, AppointmentStatus $status, bool $blocks) {
    $clash = ($this->clash)($status);
    $target = ($this->target)('2036-11-20 03:00:00', '2036-11-20 05:00:00');

    $errors = ($this->errorsOf)(fn () => ($this->attempt)($path, $this->patient, $target));

    expect($errors)->toBe($blocks ? ($this->expectedErrors)($path, $clash) : []);
})->with(function () {
    $blocking = [AppointmentStatus::PendingApproval, AppointmentStatus::Registered, AppointmentStatus::Late, AppointmentStatus::Waiting, AppointmentStatus::InService];
    foreach (OVERLAP_PATHS as $path) {
        foreach (AppointmentStatus::cases() as $status) {
            yield "$path, pendaftaran lain {$status->value}" => [$path, $status, in_array($status, $blocking, true)];
        }
    }
});

it('§4.3.5: predikat enum menghitung persis lima status dan terpisah dari consumesCapacity', function () {
    expect(AppointmentStatus::overlapBlockingValues())->toBe(['pending_approval', 'registered', 'waiting', 'in_service', 'late'])
        ->and(AppointmentStatus::Completed->blocksOverlappingBooking())->toBeFalse()
        ->and(AppointmentStatus::Completed->consumesCapacity())->toBeTrue()
        ->and(AppointmentStatus::NoShow->blocksOverlappingBooking())->toBeFalse()
        // D-639: Tidak Hadir melepas kuota (tadinya toBeTrue); jam beririsan tetap tidak menghalangi.
        ->and(AppointmentStatus::NoShow->consumesCapacity())->toBeFalse()
        ->and(AppointmentStatus::Late->blocksOverlappingBooking())->toBeTrue();
});

it('BOOK-03: sesi yang sama tetap ditolak lewat pemeriksaan lama (Selesai tetap ditolak mendaftar lagi), bukan pemeriksaan jam beririsan', function () {
    ($this->book)($this->patient, $this->existing, AppointmentStatus::Completed);

    $errors = ($this->errorsOf)(fn () => app(CreateOnlineAppointment::class)->handle($this->owner, $this->patient, $this->existing));

    expect($errors)->toBe(['patient_id' => ['Siti Rahma sudah terdaftar di sesi ini (Selesai)']]);
});

it('§4.3.2: pendaftaran aktif sesi yang jamnya beririsan dihitung walau sesinya Ditutup atau Dibatalkan (yang menentukan status pendaftaran)', function () {
    $clash = ($this->clash)();
    $this->existing->update(['state' => SessionState::Cancelled]);
    $target = ($this->target)('2036-11-20 03:00:00', '2036-11-20 05:00:00');

    $errors = ($this->errorsOf)(fn () => app(CreateStaffAppointment::class)->handle($this->registrar, $this->patient, $target));

    expect($errors)->toBe(['patient_id' => [($this->staffText)($clash)]]);
});

// ---------------------------------------------------------------- pindah jadwal (D-500)

it('§4.3.6, D-500: pindah jadwal ke sesi yang beririsan dengan pendaftaran asal diterima (mandiri dan petugas)', function (bool $byStaff) {
    $originSession = ($this->target)('2036-11-21 02:00:00', '2036-11-21 04:00:00');
    $origin = ($this->book)($this->patient, $originSession);
    $target = ($this->target)('2036-11-21 03:00:00', '2036-11-21 05:00:00');

    $replacement = app(RescheduleAppointment::class)->handle($origin, $byStaff ? $this->registrar : $this->owner, $target, $byStaff, whatsapp: $byStaff ? new WhatsappSendChoice(false, null) : null);

    expect($replacement->appointment_session_id)->toBe($target->id)->and($replacement->rescheduled_from_appointment_id)->toBe($origin->id);
})->with(['mandiri' => false, 'petugas' => true]);

it('§4.3.6, D-500: pindah jadwal tetap ditolak oleh pendaftaran aktif LAIN pasien yang beririsan dengan sesi tujuan', function (bool $byStaff) {
    $clash = ($this->clash)();
    $originSession = ($this->target)('2036-11-21 02:00:00', '2036-11-21 04:00:00');
    $origin = ($this->book)($this->patient, $originSession);
    $target = ($this->target)('2036-11-20 03:00:00', '2036-11-20 05:00:00');

    $errors = ($this->errorsOf)(fn () => app(RescheduleAppointment::class)->handle($origin, $byStaff ? $this->registrar : $this->owner, $target, $byStaff, whatsapp: $byStaff ? new WhatsappSendChoice(false, null) : null));

    expect($errors)->toBe(['patient_id' => [$byStaff ? ($this->staffText)($clash) : ($this->patientText)()]])
        ->and($origin->refresh()->status)->toBe(AppointmentStatus::Registered)
        ->and(Appointment::query()->where('rescheduled_from_appointment_id', $origin->id)->exists())->toBeFalse();
})->with(['mandiri' => false, 'petugas' => true]);

// ---------------------------------------------------------------- persetujuan (tunggal, pengganti, massal)

it('§4.4.5, D-500: menyetujui pengganti yang hanya beririsan dengan pendaftaran asal diterima dan asal dibatalkan', function () {
    $originSession = ($this->target)('2036-11-21 02:00:00', '2036-11-21 04:00:00');
    $origin = ($this->book)($this->patient, $originSession);
    $target = ($this->target)('2036-11-21 03:00:00', '2036-11-21 05:00:00');
    $replacement = app(RescheduleAppointment::class)->handle($origin, $this->owner, $target, byStaff: false);

    $approved = app(ApproveAppointment::class)->handle($replacement, $this->registrar, new WhatsappSendChoice(false, null));

    expect($approved->status)->toBe(AppointmentStatus::Registered)->and($origin->refresh()->status)->toBe(AppointmentStatus::Cancelled);
});

it('§4.4.5: menyetujui pengganti ditolak bila pendaftaran aktif lain pasien (bukan asal) beririsan dengan sesi pengganti', function () {
    $originSession = ($this->target)('2036-11-21 02:00:00', '2036-11-21 04:00:00');
    $origin = ($this->book)($this->patient, $originSession);
    $target = ($this->target)('2036-11-20 03:00:00', '2036-11-20 05:00:00');
    $replacement = ($this->book)($this->patient, $target, AppointmentStatus::PendingApproval, ['rescheduled_from_appointment_id' => $origin->id]);
    $clash = ($this->clash)();

    $errors = ($this->errorsOf)(fn () => app(ApproveAppointment::class)->handle($replacement, $this->registrar, new WhatsappSendChoice(false, null)));

    expect($errors)->toBe(['patient_id' => [($this->staffText)($clash)]])
        ->and($replacement->refresh()->status)->toBe(AppointmentStatus::PendingApproval)->and($origin->refresh()->status)->toBe(AppointmentStatus::Registered);
});

it('§4.4.6: persetujuan massal melewati baris yang bentrok dengan alasan sebesar pesan galat dan memproses sisanya', function () {
    $clash = ($this->clash)();
    $target = ($this->target)('2036-11-20 03:00:00', '2036-11-20 05:00:00');
    $blocked = ($this->book)($this->patient, $target, AppointmentStatus::PendingApproval, ['created_at' => '2036-11-09 00:00:00']);
    $fine = ($this->book)($this->familyMember, $target, AppointmentStatus::PendingApproval, ['created_at' => '2036-11-09 00:00:01']);

    $result = app(ApplyToSelectedAppointments::class)->handle([$blocked->id, $fine->id], $this->registrar, 'appointments.manage', fn (Appointment $row, User $actor): Appointment => app(ApproveAppointment::class)->handle($row, $actor, new WhatsappSendChoice(false, null)));

    $outcomes = collect($result->rows)->keyBy('id');
    expect($outcomes[$blocked->id]['outcome'])->toBe(SelectedAppointmentOutcome::Skipped)
        ->and($outcomes[$blocked->id]['reason'])->toBe(($this->staffText)($clash))
        ->and($outcomes[$fine->id]['outcome'])->toBe(SelectedAppointmentOutcome::Processed)
        ->and($blocked->refresh()->status)->toBe(AppointmentStatus::PendingApproval)
        ->and($fine->refresh()->status)->toBe(AppointmentStatus::Registered);
});

// ---------------------------------------------------------------- pulihkan antrean

it('05-queue §Tidak Hadir dan pemulihan: pemulihan dari Terlambat tidak memeriksa irisan (status Terlambat sudah dihitung), dirinya sendiri dikecualikan', function () {
    $target = ($this->target)('2036-11-20 03:00:00', '2036-11-20 05:00:00');
    $late = ($this->book)($this->patient, $target, AppointmentStatus::Late, ['queue_number' => 1, 'sort_order' => 1]);
    ($this->clash)(AppointmentStatus::Completed);
    $this->travelTo($target->starts_at); // D-635: Pulihkan hanya pada hari sesi; harapan tidak berubah.

    $restored = app(RestoreAppointmentToQueue::class)->handle($late, $this->registrar);

    expect($restored->status)->toBe(AppointmentStatus::Waiting);
});

// ---------------------------------------------------------------- penguncian (D-631)

it('domains/04-booking/data.md §3, D-631, D-691: kunci sesi lebih dulu (pindah petugas didahului bacaan id serta kunci bersama dokter dan cabang), lalu baris pasien dikunci sebelum pemeriksaan irisan', function (string $path) {
    $target = ($this->target)('2036-11-20 04:00:00', '2036-11-20 05:00:00');
    ($this->clash)();
    $queries = [];
    $prepared = match ($path) {
        'daring' => fn () => app(CreateOnlineAppointment::class)->handle($this->owner, $this->patient, $target),
        'walk-in' => fn () => app(CreateStaffAppointment::class)->handle($this->registrar, $this->patient, $target),
        'pindah petugas' => (function () use ($target) {
            $origin = ($this->book)($this->patient, ($this->target)('2036-11-25 02:00:00', '2036-11-25 03:00:00'));

            return fn () => app(RescheduleAppointment::class)->handle($origin, $this->registrar, $target, byStaff: true, whatsapp: new WhatsappSendChoice(false, null));
        })(),
        'setujui' => (function () use ($target) {
            $pending = ($this->book)($this->patient, $target, AppointmentStatus::PendingApproval);

            return fn () => app(ApproveAppointment::class)->handle($pending, $this->registrar, new WhatsappSendChoice(false, null));
        })(),
        'pulihkan' => (function () use ($target) {
            $noShow = ($this->book)($this->patient, $target, AppointmentStatus::NoShow, ['queue_number' => 1, 'sort_order' => 1]);
            $this->travelTo($target->starts_at); // D-635: Pulihkan hanya pada hari sesi; harapan tidak berubah.

            return fn () => app(RestoreAppointmentToQueue::class)->handle($noShow, $this->registrar);
        })(),
    };
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        if (str_starts_with(strtolower($query->sql), 'select')) {
            $queries[] = strtolower($query->sql);
        }
    });

    $prepared();

    $overlapIndex = collect($queries)->search(fn (string $sql): bool => str_contains($sql, 'join `appointment_sessions`') && str_contains($sql, '`appointments`.`patient_id`'));
    // D-691: hanya pindah petugas mengunci dokter dan cabang lebih dulu (bacaan id, kunci bersama dokter, kunci bersama cabang).
    $sessionLock = collect($queries)->search(fn (string $sql): bool => str_starts_with($sql, 'select * from `appointment_sessions`'));
    expect($sessionLock)->toBe($path === 'pindah petugas' ? 3 : 0)
        ->and($queries[$sessionLock])->toContain('`appointment_sessions`')->toContain('for update')
        ->and($queries[$sessionLock + 1])->toContain('from `patients`')->toContain('for update')
        ->and($overlapIndex)->toBeInt()->toBeGreaterThan($sessionLock + 1);
})->with(['daring', 'walk-in', 'pindah petugas', 'setujui', 'pulihkan']);

it('D-630: pemeriksaan irisan memakai satu query tanpa N+1 (jumlah query sama untuk satu atau banyak pendaftaran lain)', function () {
    DB::enableQueryLog();
    $count = function (string $day) {
        $target = ($this->target)("$day 03:00:00", "$day 05:00:00");
        DB::flushQueryLog();
        app(CreateStaffAppointment::class)->handle($this->registrar, $this->patient, $target);

        return count(DB::getQueryLog());
    };
    $count('2036-11-21'); // pemanasan cache izin
    $single = $count('2036-11-22');
    foreach (['2036-11-23', '2036-11-24', '2036-11-26'] as $day) {
        ($this->book)($this->patient, ($this->target)("$day 08:00:00", "$day 09:00:00"));
    }

    expect($count('2036-11-27'))->toBe($single);
});

// ---------------------------------------------------------------- HTTP: 422 dengan kunci dan pesan yang benar

function overlapHttpErrors(TestResponse $response): array
{
    return $response->assertUnprocessable()->json('errors');
}

it('HTTP patient.appointments.store: 422 dengan kunci patient_id dan teks pasien', function () {
    ($this->clash)();
    $target = ($this->target)('2036-11-20 03:00:00', '2036-11-20 05:00:00');

    $response = $this->actingAs($this->owner)->postJson(route('patient.appointments.store'), [
        'patient_id' => $this->patient->id, 'appointment_session_id' => $target->id,
    ]);

    expect(overlapHttpErrors($response))->toBe(['patient_id' => [($this->patientText)()]]);
});

it('HTTP patient.appointments.reschedule: 422 dengan kunci patient_id dan teks pasien', function () {
    ($this->clash)();
    $origin = ($this->book)($this->patient, ($this->target)('2036-11-25 02:00:00', '2036-11-25 03:00:00'));
    $target = ($this->target)('2036-11-20 03:00:00', '2036-11-20 05:00:00');

    $response = $this->actingAs($this->owner)->postJson(route('patient.appointments.reschedule', $origin), ['appointment_session_id' => $target->id]);

    expect(overlapHttpErrors($response))->toBe(['patient_id' => [($this->patientText)()]]);
});

it('HTTP staff.walk-in.store (panel kalender, JSON): 422 dengan kunci patient_id dan teks petugas bernomor referensi', function () {
    $clash = ($this->clash)();
    $target = ($this->target)('2036-11-20 03:00:00', '2036-11-20 05:00:00');

    $response = $this->actingAs($this->registrar)->postJson(route('staff.walk-in.store'), [
        'patient_mode' => 'existing', 'patient_id' => $this->patient->id, 'appointment_session_id' => $target->id, 'identity_verified' => true,
    ]);

    expect(overlapHttpErrors($response))->toBe(['patient_id' => [($this->staffText)($clash)]]);
});

it('HTTP staff.appointments.reschedule (drag kalender, JSON): 422 dengan kunci patient_id dan teks petugas', function () {
    $clash = ($this->clash)();
    $origin = ($this->book)($this->patient, ($this->target)('2036-11-25 02:00:00', '2036-11-25 03:00:00'));
    $target = ($this->target)('2036-11-20 03:00:00', '2036-11-20 05:00:00');

    $response = $this->actingAs($this->registrar)->postJson(route('staff.appointments.reschedule', $origin), ['whatsapp_send' => false,
        'appointment_session_id' => $target->id, 'reason' => 'Pasien meminta pindah.',
    ]);

    expect(overlapHttpErrors($response))->toBe(['patient_id' => [($this->staffText)($clash)]]);
});

it('HTTP staff.appointments.approve: 422 dengan kunci patient_id dan teks petugas', function () {
    $clash = ($this->clash)();
    $target = ($this->target)('2036-11-20 03:00:00', '2036-11-20 05:00:00');
    $pending = ($this->book)($this->patient, $target, AppointmentStatus::PendingApproval);

    $response = $this->actingAs($this->registrar)->postJson(route('staff.appointments.approve', $pending), ['whatsapp_send' => false]);

    expect(overlapHttpErrors($response))->toBe(['patient_id' => [($this->staffText)($clash)]]);
});

it('HTTP staff.appointments.approve-selected: baris bentrok dilewati dengan alasan pesan galat di toast', function () {
    $clash = ($this->clash)();
    $target = ($this->target)('2036-11-20 03:00:00', '2036-11-20 05:00:00');
    $blocked = ($this->book)($this->patient, $target, AppointmentStatus::PendingApproval);

    $this->actingAs($this->registrar)->from(route('staff.approvals.index'))->post(route('staff.appointments.approve-selected'), ['whatsapp_send' => false, 'ids' => [$blocked->id]])->assertRedirect();

    $toast = null;
    $this->get(route('staff.approvals.index'))->assertInertia(function (Assert $page) use (&$toast): void {
        $toast = $page->toArray()['flash']['toast'] ?? null;
    });
    expect($toast['message'])->toContain(($this->staffText)($clash))->and($blocked->refresh()->status)->toBe(AppointmentStatus::PendingApproval);
});

it('HTTP staff.appointments.restore: 422 dengan kunci status dan teks petugas', function () {
    $clash = ($this->clash)();
    $target = ($this->target)('2036-11-20 03:00:00', '2036-11-20 05:00:00');
    $noShow = ($this->book)($this->patient, $target, AppointmentStatus::NoShow, ['queue_number' => 1, 'sort_order' => 1]);
    $this->travelTo($target->starts_at); // D-635: Pulihkan hanya pada hari sesi; harapan tidak berubah.

    $response = $this->actingAs($this->registrar)->postJson(route('staff.appointments.restore', $noShow));

    expect(overlapHttpErrors($response))->toBe(['status' => [($this->staffText)($clash)]]);
});
