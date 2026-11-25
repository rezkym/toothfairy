<?php

use App\Actions\MedicalRecords\SaveMedicalRecord;
use App\Enums\AccountStatus;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\FamilyRelationship;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\MedicalRecord;
use App\Models\Patient;
use App\Models\ScheduleException;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Database\Seeders\NearNowScheduleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

// D-274 (keputusan user 23 Nov 2026): seeder uji jadwal juga membuat pendaftaran dan kunjungan uji. Senin 2026-11-16 07:10 UTC = 14:10 WIB.
// Hari ini lokal (WIB) = 2026-11-15 17:00 s.d. 2026-11-16 17:00 UTC; riwayat 1–4 hari lalu pukul 10:00 WIB.
const NEAR_NOW_DATA_TODAY_START = '2026-11-15 17:00:00';
const NEAR_NOW_DATA_TODAY_END = '2026-11-16 17:00:00';
const NEAR_NOW_DATA_NOW = '2026-11-16 07:10:00';

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(NEAR_NOW_DATA_NOW, 'UTC'));
});

function nearNowDataRun(): void
{
    test()->artisan('db:seed', ['--class' => NearNowScheduleSeeder::class])->assertSuccessful();
}

function nearNowDataAccount(): User
{
    $account = User::factory()->create();
    $account->assignRole('patient');
    Patient::factory()->create([
        'account_user_id' => $account->id, 'relationship_to_account' => FamilyRelationship::Self,
        'name' => 'Pemilik Akun Fiktif', 'created_by_user_id' => $account->id,
    ]);

    return $account;
}

function nearNowDataDoctor(?Branch $branch = null, bool $active = true): Doctor
{
    $doctor = Doctor::factory()->create(['is_active' => $active]);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => ($branch ?? Branch::factory()->create())->id, 'is_active' => true]);

    return $doctor;
}

/** @return array<string, int> Jumlah pendaftaran dokter di sesi hari ini per status, urut nama status. */
function nearNowDataTodayStatuses(Doctor $doctor): array
{
    $counts = Appointment::query()
        ->whereHas('session', fn ($session) => $session->where('doctor_id', $doctor->id)
            ->where('starts_at', '>=', NEAR_NOW_DATA_TODAY_START)->where('starts_at', '<', NEAR_NOW_DATA_TODAY_END))
        ->get()->countBy(fn (Appointment $appointment): string => $appointment->status->value)->all();
    ksort($counts);

    return $counts;
}

/** @return array<string, int> */
function nearNowDataTotals(): array
{
    return [
        'appointments' => Appointment::query()->count(), 'visits' => Visit::query()->count(), 'patients' => Patient::query()->count(),
        'records' => MedicalRecord::query()->count(), 'sessions' => AppointmentSession::query()->count(),
        'events' => AppointmentEvent::query()->count(),
    ];
}

it('D-274: setiap dokter aktif mendapat pendaftaran hari ini dengan status beragam, kuota sesi pertama penuh', function () {
    nearNowDataAccount();
    $doctors = [nearNowDataDoctor(), nearNowDataDoctor()];

    nearNowDataRun();

    foreach ($doctors as $doctor) {
        expect(nearNowDataTodayStatuses($doctor))->toBe([
            'cancelled' => 1, 'completed' => 1, 'in_service' => 1, 'no_show' => 1,
            'pending_approval' => 3, 'registered' => 4, 'waiting' => 1,
        ]);
        $first = AppointmentSession::query()->where('doctor_id', $doctor->id)->where('starts_at', '>=', NEAR_NOW_DATA_TODAY_START)->orderBy('starts_at')->firstOrFail();
        expect($first->appointments()->consumingCapacity()->count())->toBe($first->capacity);
        expect(Appointment::query()->whereHas('session', fn ($session) => $session->where('doctor_id', $doctor->id))
            ->where('status', AppointmentStatus::PendingApproval)->pluck('source')->unique()->all())->toBe([AppointmentSource::Online]);
    }
});

it('D-274, D-147, D-152: data uji memenuhi invarian antrean yang sama dengan data nyata', function () {
    nearNowDataAccount();
    nearNowDataDoctor();
    nearNowDataDoctor();

    nearNowDataRun();

    foreach (AppointmentSession::query()->with('appointments')->get() as $session) {
        $numbered = $session->appointments->whereNotNull('queue_number');
        $inService = $session->appointments->where('status', AppointmentStatus::InService);
        expect($numbered->pluck('queue_number')->sort()->values()->all())->toBe($numbered->isEmpty() ? [] : range(1, $numbered->count()))
            ->and($numbered->every(fn (Appointment $appointment): bool => $appointment->sort_order === $appointment->queue_number))->toBeTrue()
            ->and($session->appointments->filter(fn (Appointment $appointment): bool => $appointment->status->consumesCapacity())->count())->toBeLessThanOrEqual($session->capacity)
            ->and($inService->count())->toBeLessThanOrEqual(1)
            ->and($session->current_appointment_id)->toEqual($inService->first()?->id)
            ->and($session->appointments->filter(fn (Appointment $appointment): bool => $appointment->status->consumesCapacity())->pluck('patient_id')->duplicates()->all())->toBe([]);
    }

    $appointments = Appointment::query()->with(['visit', 'session.branch', 'events'])->get();
    expect($appointments->pluck('reference_number')->duplicates()->all())->toBe([]);
    foreach ($appointments as $appointment) {
        $needsVisit = in_array($appointment->status, [AppointmentStatus::InService, AppointmentStatus::Completed], true);
        expect($appointment->visit !== null)->toBe($needsVisit)
            ->and($appointment->events->sortBy('id')->last()?->to_status)->toBe($appointment->status)
            ->and($appointment->reference_number)->toMatch('/^BK-\d{8}-\d{4}$/');
        if ($appointment->visit !== null) {
            expect($appointment->visit->patient_id)->toEqual($appointment->patient_id)
                ->and($appointment->visit->doctor_id)->toEqual($appointment->session->doctor_id)
                ->and($appointment->visit->branch_id)->toEqual($appointment->session->branch_id)
                ->and($appointment->visit->finished_at !== null)->toBe($appointment->status === AppointmentStatus::Completed);
        }
    }
});

it('D-274: tiap dokter punya empat kunjungan selesai 1–4 hari lalu lengkap dengan catatan medis dasar', function () {
    nearNowDataAccount();
    $doctors = [nearNowDataDoctor(), nearNowDataDoctor()];

    nearNowDataRun();

    foreach ($doctors as $doctor) {
        $visits = Visit::query()->with(['appointment.session', 'appointment.patient'])->where('doctor_id', $doctor->id)
            ->where('started_at', '<', NEAR_NOW_DATA_TODAY_START)->orderBy('started_at')->get();
        expect($visits)->toHaveCount(4)
            ->and($visits->map(fn (Visit $visit): string => $visit->appointment->session->starts_at->toDateTimeString())->all())
            ->toBe(['2026-11-12 03:00:00', '2026-11-13 03:00:00', '2026-11-14 03:00:00', '2026-11-15 03:00:00']);
        foreach ($visits as $visit) {
            $session = $visit->appointment->session;
            $record = MedicalRecord::query()->where('visit_id', $visit->id)->sole();
            expect($visit->appointment->status)->toBe(AppointmentStatus::Completed)
                ->and($visit->started_at->between($session->starts_at, $session->ends_at))->toBeTrue()
                ->and($visit->finished_at?->between($visit->started_at, $session->ends_at))->toBeTrue()
                ->and($visit->appointment->patient->name)->toStartWith('Uji Fiktif ')
                ->and($record->complaint)->not->toBeEmpty()
                ->and($record->diagnosis)->not->toBeEmpty()
                ->and($record->treatment)->not->toBeEmpty()
                ->and($record->updated_by_user_id)->toEqual($doctor->user_id)
                ->and($session->current_appointment_id)->toBeNull()
                ->and($session->appointments()->count())->toBe(1);
        }
    }
});

it('D-274: tanggal pengecualian jadwal tidak diberi kunjungan riwayat, tanggal sebelumnya dipakai sebagai gantinya', function () {
    nearNowDataAccount();
    $branch = Branch::factory()->create();
    $doctor = nearNowDataDoctor($branch);
    ScheduleException::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'date' => '2026-11-15']);

    nearNowDataRun();

    $dates = Visit::query()->where('doctor_id', $doctor->id)->where('started_at', '<', NEAR_NOW_DATA_TODAY_START)->orderBy('started_at')
        ->get()->map(fn (Visit $visit): string => $visit->started_at->setTimezone('Asia/Jakarta')->toDateString())->all();
    expect($dates)->toBe(['2026-11-11', '2026-11-12', '2026-11-13', '2026-11-14']);
});

it('D-274: 16 pasien uji berawalan "Uji Fiktif " dibuat, tiga anggota keluarga akun pertama dan sisanya tanpa akun', function () {
    $account = nearNowDataAccount();
    nearNowDataDoctor();

    nearNowDataRun();

    $uji = Patient::query()->where('name', 'like', 'Uji Fiktif %')->get();
    expect($uji)->toHaveCount(16)
        ->and($uji->whereNotNull('account_user_id')->pluck('account_user_id')->unique()->all())->toEqual([$account->id])
        ->and($uji->whereNotNull('account_user_id'))->toHaveCount(3)
        ->and($uji->whereNull('account_user_id'))->toHaveCount(13)
        ->and($uji->pluck('medical_record_number')->every(fn (string $number): bool => preg_match('/^RM-\d{4}-\d{5}$/', $number) === 1))->toBeTrue()
        ->and(Patient::query()->count())->toBe(17);
});

it('D-274: dijalankan dua kali tidak menggandakan pasien, pendaftaran, kunjungan, catatan medis, atau sesi', function () {
    nearNowDataAccount();
    nearNowDataDoctor();
    nearNowDataDoctor();

    nearNowDataRun();
    $first = nearNowDataTotals();
    nearNowDataRun();

    expect($first['appointments'])->toBeGreaterThan(0)->and($first['visits'])->toBeGreaterThan(0)
        ->and(nearNowDataTotals())->toBe($first);
});

it('D-274: tanpa akun pasien aktif bagian pendaftaran dan kunjungan dilewati dengan peringatan, jadwal dan sesi tetap dibuat', function () {
    nearNowDataDoctor();
    Patient::factory()->create(['account_user_id' => null]);

    $this->artisan('db:seed', ['--class' => NearNowScheduleSeeder::class])
        ->expectsOutputToContain('Pendaftaran dan kunjungan uji dilewati: belum ada akun pasien aktif berpasien; jalankan DemoDataSeeder dulu.')
        ->assertSuccessful();

    expect(AppointmentSession::query()->count())->toBe(100)
        ->and(Appointment::query()->count())->toBe(0)->and(Visit::query()->count())->toBe(0)
        ->and(Patient::query()->count())->toBe(1);
});

it('D-274: akun pasien nonaktif tidak dihitung sebagai akun pasien aktif', function () {
    $account = nearNowDataAccount();
    $account->forceFill(['account_status' => AccountStatus::Inactive])->save();
    nearNowDataDoctor();

    nearNowDataRun();

    expect(Appointment::query()->count())->toBe(0);
});

it('D-274: dokter nonaktif atau tanpa praktik tidak diberi pendaftaran maupun kunjungan', function () {
    nearNowDataAccount();
    $active = nearNowDataDoctor();
    $inactive = nearNowDataDoctor(active: false);
    $released = Doctor::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $released->id, 'branch_id' => Branch::factory()->create()->id, 'is_active' => false]);

    nearNowDataRun();

    $handledBy = fn (Doctor $doctor): int => Appointment::query()->whereHas('session', fn ($session) => $session->where('doctor_id', $doctor->id))->count();
    expect($handledBy($active))->toBeGreaterThan(0)->and($handledBy($inactive))->toBe(0)->and($handledBy($released))->toBe(0)
        ->and(Visit::query()->whereIn('doctor_id', [$inactive->id, $released->id])->count())->toBe(0);
});

it('D-274: tanpa pengiriman ke layanan luar; notifikasi dan audit tertulis seperti data nyata', function () {
    Http::fake();
    Queue::fake();
    nearNowDataAccount();
    nearNowDataDoctor();

    nearNowDataRun();

    Http::assertNothingSent();
    Queue::assertNothingPushed();
    expect(DB::table('notifications')->count())->toBeGreaterThan(0)
        ->and(DB::table('activity_log')->where('log_name', 'medical-records')->count())->toBeGreaterThan(0)
        ->and(DB::table('activity_log')->where('description', 'cancel_appointment')->count())->toBeGreaterThan(0);
});

it('D-274: jam semula kembali setelah seeder selesai', function () {
    nearNowDataAccount();
    nearNowDataDoctor();

    nearNowDataRun();

    expect(now('UTC')->toDateTimeString())->toBe(NEAR_NOW_DATA_NOW)
        ->and(CarbonImmutable::now('UTC')->toDateTimeString())->toBe(NEAR_NOW_DATA_NOW);
});

it('D-274: jam semula kembali walau langkah riwayat gagal di tengah jalan', function () {
    nearNowDataAccount();
    $doctor = nearNowDataDoctor();
    // Pendaftaran uji hari ini sudah ada, jadi hanya riwayat yang berjalan; SaveMedicalRecord dibuat gagal pada langkah riwayat.
    $busy = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $doctor->branches()->firstOrFail()->id,
        'starts_at' => '2026-11-16 07:00:00', 'ends_at' => '2026-11-16 07:30:00',
    ]);
    Appointment::factory()->registered()->create([
        'appointment_session_id' => $busy->id, 'patient_id' => Patient::factory()->create(['name' => 'Uji Fiktif Penanda'])->id,
    ]);
    $this->mock(SaveMedicalRecord::class)->shouldReceive('handle')->andThrow(new RuntimeException('gagal uji'));

    expect(fn () => app(NearNowScheduleSeeder::class)->run())->toThrow(RuntimeException::class, 'gagal uji');

    expect(now('UTC')->toDateTimeString())->toBe(NEAR_NOW_DATA_NOW)
        ->and(CarbonImmutable::now('UTC')->toDateTimeString())->toBe(NEAR_NOW_DATA_NOW);
});

it('D-274: di atas DB yang sudah berisi, sesi yang sudah punya pendaftaran tidak disentuh dan pasien lain tidak berubah', function () {
    $account = nearNowDataAccount();
    $doctor = nearNowDataDoctor();
    $existingPatient = Patient::factory()->create(['name' => 'Pasien Lama Fiktif']);
    $busy = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $doctor->branches()->firstOrFail()->id,
        'starts_at' => '2026-11-16 07:00:00', 'ends_at' => '2026-11-16 07:30:00',
    ]);
    $existing = Appointment::factory()->registered()->create(['appointment_session_id' => $busy->id, 'patient_id' => $existingPatient->id]);
    $patientBefore = $existingPatient->fresh()?->toArray();
    $appointmentBefore = $existing->fresh()?->toArray();

    nearNowDataRun();

    expect($busy->appointments()->count())->toBe(1)
        ->and($existingPatient->fresh()?->toArray())->toBe($patientBefore)
        ->and($existing->fresh()?->toArray())->toBe($appointmentBefore)
        ->and($account->fresh()?->exists)->toBeTrue()
        ->and(nearNowDataTodayStatuses($doctor)['pending_approval'])->toBe(3);
});

it('D-274: ringkasan konsol per dokter dan catatan toleransi terlambat', function () {
    nearNowDataAccount();
    $doctor = nearNowDataDoctor();
    $doctor->forceFill(['display_name' => 'drg. Uji Satu'])->save();

    $this->artisan('db:seed', ['--class' => NearNowScheduleSeeder::class])
        ->expectsOutputToContain('Pasien uji baru: 16.')
        ->expectsOutputToContain('drg. Uji Satu — pendaftaran uji hari ini: 12; kunjungan riwayat: 4.')
        ->expectsOutputToContain('Isi toleransi keterlambatan dokter agar scheduler menandai Terlambat.')
        ->assertSuccessful();

    $this->artisan('db:seed', ['--class' => NearNowScheduleSeeder::class])
        ->expectsOutputToContain('Pasien uji baru: 0.')
        ->expectsOutputToContain('drg. Uji Satu — pendaftaran uji hari ini: 0; kunjungan riwayat: 0.')
        ->assertSuccessful();
});
