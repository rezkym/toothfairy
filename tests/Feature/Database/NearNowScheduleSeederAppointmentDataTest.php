<?php

use App\Actions\MedicalRecords\SaveMedicalRecord;
use App\Enums\AccountStatus;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\FamilyRelationship;
use App\Enums\Gender;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordTreatment;
use App\Models\OdontogramEntry;
use App\Models\Patient;
use App\Models\PracticeSchedule;
use App\Models\ScheduleException;
use App\Models\User;
use App\Models\Visit;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Database\Seeders\NearNowScheduleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

// D-274 (keputusan user 23 Nov 2026): seeder uji jadwal juga membuat pendaftaran dan kunjungan uji. Senin 2026-11-16 07:10 UTC = 14:10 WIB.
// D-393 (keputusan user 4 Des 2026, domains/03-schedule-sessions/data.md §NearNowScheduleSeeder): nama seperti asli dengan penanda nomor HP demo, identitas lengkap, sesi kuota 1,
// rekam medis lengkap + odontogram, dan 1 Tidak Hadir riwayat per dokter (keputusan orchestrator turunan D-393).
// Hari ini lokal (WIB) = 2026-11-15 17:00 s.d. 2026-11-16 17:00 UTC; riwayat 1–6 hari lalu (10–15 Nov) di hari praktik pola.
const NEAR_NOW_DATA_TODAY_START = '2026-11-15 17:00:00';
const NEAR_NOW_DATA_TODAY_END = '2026-11-16 17:00:00';
const NEAR_NOW_DATA_NOW = '2026-11-16 07:10:00';
const NEAR_NOW_DATA_DEMO_PHONE_PREFIX = '628000000';

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(NEAR_NOW_DATA_NOW, 'UTC'));
});

function nearNowDataRun(): void
{
    test()->artisan('db:seed', ['--class' => NearNowScheduleSeeder::class])->assertSuccessful();
}

/** Akun pasien demo (D-88: nomor 62800000003xx) dengan pasien self berumur 40 tahun, perempuan. */
function nearNowDataAccount(string $phone = '6280000000301'): User
{
    $account = User::factory()->create(['phone' => $phone]);
    $account->assignRole('patient');
    Patient::factory()->create([
        'account_user_id' => $account->id, 'relationship_to_account' => FamilyRelationship::Self, 'phone' => $phone,
        'name' => 'Pemilik Akun', 'birth_date' => '1986-05-10', 'gender' => Gender::Female, 'created_by_user_id' => $account->id,
    ]);

    return $account;
}

function nearNowDataDoctor(?Branch $branch = null, bool $active = true): Doctor
{
    $doctor = Doctor::factory()->create(['is_active' => $active]);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => ($branch ?? Branch::factory()->withOpeningHours()->create())->id, 'is_active' => true]);

    return $doctor;
}

/** Hari ISO yang merupakan hari praktik pola D-393 (domains/03-schedule-sessions/data.md §NearNowScheduleSeeder; profil = doctor_id % 3), tanpa hari ini (Senin). */
function nearNowDataPracticeIsoDays(Doctor $doctor): array
{
    return [[2, 3, 4, 5], [3, 4, 5, 6], [2, 4, 5, 6]][$doctor->id % 3];
}

function nearNowDataIsMarked(Patient $patient): bool
{
    return str_starts_with((string) $patient->phone, NEAR_NOW_DATA_DEMO_PHONE_PREFIX)
        || str_starts_with((string) $patient->accountUser?->phone, NEAR_NOW_DATA_DEMO_PHONE_PREFIX);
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
        'events' => AppointmentEvent::query()->count(), 'odontogram' => OdontogramEntry::query()->count(),
        'schedules' => PracticeSchedule::query()->count(), 'treatment_choices' => MedicalRecordTreatment::query()->count(),
    ];
}

it('D-274, D-393: setiap dokter aktif mendapat pendaftaran hari ini dengan status beragam di sesi kuota 1, sesi kelima kosong', function () {
    nearNowDataAccount();
    $doctors = [nearNowDataDoctor(), nearNowDataDoctor()];

    nearNowDataRun();

    foreach ($doctors as $doctor) {
        expect(nearNowDataTodayStatuses($doctor))->toBe([
            'cancelled' => 1, 'in_service' => 1, 'pending_approval' => 1, 'registered' => 1, 'waiting' => 1,
        ]);
        $sessions = AppointmentSession::query()->with('appointments')->where('doctor_id', $doctor->id)
            ->where('starts_at', '>=', NEAR_NOW_DATA_TODAY_START)->where('starts_at', '<', NEAR_NOW_DATA_TODAY_END)->orderBy('starts_at')->get();
        expect($sessions->map(fn (AppointmentSession $session): array => $session->appointments->sortBy('id')
            ->map(fn (Appointment $appointment): string => $appointment->status->value)->values()->all())->all())
            ->toBe([['cancelled', 'in_service'], ['waiting'], ['pending_approval'], ['registered'], []])
            ->and($sessions->first()?->appointments()->consumingCapacity()->count())->toBe($sessions->first()?->capacity)
            ->and($sessions->pluck('capacity')->unique()->values()->all())->toEqual([1]);
        $online = Appointment::query()->whereHas('session', fn ($session) => $session->where('doctor_id', $doctor->id)->where('starts_at', '>=', NEAR_NOW_DATA_TODAY_START))
            ->whereIn('status', [AppointmentStatus::PendingApproval, AppointmentStatus::Registered])->get();
        expect($online->pluck('source')->unique()->values()->all())->toBe([AppointmentSource::Online])
            ->and($online->firstWhere('status', AppointmentStatus::Registered)?->approved_by_user_id)->toEqual($doctor->user_id);
    }
});

it('D-638, D-508: seeder mematuhi aturan satu pemeriksaan aktif; tepat satu Sedang Diperiksa per dokter, tanpa dokter atau pasien dengan dua', function () {
    nearNowDataAccount();
    $doctors = [nearNowDataDoctor(), nearNowDataDoctor()];

    nearNowDataRun();

    foreach ($doctors as $doctor) {
        $inService = Appointment::query()->where('status', AppointmentStatus::InService)
            ->whereHas('session', fn ($session) => $session->where('doctor_id', $doctor->id))->get();
        expect($inService)->toHaveCount(1)
            ->and($inService->first()->session->starts_at->greaterThanOrEqualTo(NEAR_NOW_DATA_TODAY_START))->toBeTrue();
    }
    $inService = fn () => Appointment::query()->where('status', AppointmentStatus::InService)
        ->join('appointment_sessions', 'appointment_sessions.id', '=', 'appointments.appointment_session_id');
    expect($inService()->groupBy('appointment_sessions.doctor_id')->havingRaw('count(*) > 1')->pluck('appointment_sessions.doctor_id')->all())->toBe([])
        ->and($inService()->groupBy('appointments.patient_id')->havingRaw('count(*) > 1')->pluck('appointments.patient_id')->all())->toBe([]);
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

it('D-274, D-393: tiap dokter punya empat kunjungan selesai di hari praktik pola dengan rekam medis lengkap dan odontogram', function () {
    nearNowDataAccount();
    $doctors = [nearNowDataDoctor(), nearNowDataDoctor()];

    nearNowDataRun();

    foreach ($doctors as $doctor) {
        $visits = Visit::query()->with(['appointment.session', 'appointment.patient.accountUser'])->where('doctor_id', $doctor->id)
            ->where('started_at', '<', NEAR_NOW_DATA_TODAY_START)->orderBy('started_at')->get();
        $localDates = $visits->map(fn (Visit $visit): CarbonImmutable => ClinicClock::toBranchTimezone($visit->appointment->session->starts_at, 'Asia/Jakarta'));
        expect($visits)->toHaveCount(4)
            ->and($localDates->map(fn (CarbonImmutable $date): string => $date->toDateString())->unique())->toHaveCount(4)
            ->and($localDates->every(fn (CarbonImmutable $date): bool => in_array($date->dayOfWeekIso, nearNowDataPracticeIsoDays($doctor), true)
                && $date->greaterThanOrEqualTo(CarbonImmutable::parse('2026-11-10', 'Asia/Jakarta'))))->toBeTrue();
        foreach ($visits as $index => $visit) {
            $session = $visit->appointment->session;
            $firstPatternStart = PracticeSchedule::query()->where('doctor_id', $doctor->id)->where('day_of_week', $localDates[$index]->dayOfWeekIso)->min('start_time');
            $record = MedicalRecord::query()->where('visit_id', $visit->id)->sole();
            expect($visit->appointment->status)->toBe(AppointmentStatus::Completed)
                ->and($localDates[$index]->format('H:i:s'))->toBe($firstPatternStart)
                ->and($session->capacity)->toEqual(1)
                ->and($visit->started_at->between($session->starts_at, $session->ends_at))->toBeTrue()
                ->and($visit->finished_at?->between($visit->started_at, $session->ends_at))->toBeTrue()
                ->and(nearNowDataIsMarked($visit->appointment->patient))->toBeTrue()
                ->and($visit->appointment->patient->name)->not->toStartWith('Uji Fiktif')
                ->and(array_filter($record->only(['complaint', 'findings', 'diagnosis', 'treatment', 'medication', 'summary', 'recommendation']), fn (?string $value): bool => trim((string) $value) !== ''))->toHaveCount(7)
                ->and($record->internal_note)->toBeNull()
                ->and($record->updated_by_user_id)->toEqual($doctor->user_id)
                ->and(OdontogramEntry::query()->active()->where('visit_id', $visit->id)->count())->toBeGreaterThanOrEqual(1)
                ->and(OdontogramEntry::query()->where('visit_id', $visit->id)->pluck('patient_id')->unique()->values()->all())->toEqual([$visit->patient_id])
                ->and($session->current_appointment_id)->toBeNull()
                ->and($session->appointments()->count())->toBe(1);
        }
    }
});

it('D-393: tiap dokter punya satu pendaftaran Tidak Hadir riwayat di hari praktik pola, tanpa kunjungan', function () {
    nearNowDataAccount();
    $doctors = [nearNowDataDoctor(), nearNowDataDoctor()];

    nearNowDataRun();

    foreach ($doctors as $doctor) {
        $noShow = Appointment::query()->with(['session', 'patient.accountUser', 'visit'])->where('status', AppointmentStatus::NoShow)
            ->whereHas('session', fn ($session) => $session->where('doctor_id', $doctor->id))->sole();
        $date = ClinicClock::toBranchTimezone($noShow->session->starts_at, 'Asia/Jakarta');
        expect($noShow->session->starts_at->lessThan(CarbonImmutable::parse(NEAR_NOW_DATA_TODAY_START, 'UTC')))->toBeTrue()
            ->and(in_array($date->dayOfWeekIso, nearNowDataPracticeIsoDays($doctor), true))->toBeTrue()
            ->and($noShow->visit)->toBeNull()
            ->and($noShow->session->capacity)->toEqual(1)
            ->and($noShow->session->appointments()->count())->toBe(1)
            ->and(nearNowDataIsMarked($noShow->patient))->toBeTrue();
    }
});

it('D-274, D-393: tanggal pengecualian jadwal tidak diberi kunjungan riwayat, hari praktik sebelumnya dipakai sebagai gantinya', function () {
    nearNowDataAccount();
    $branch = Branch::factory()->withOpeningHours()->create();
    $doctor = nearNowDataDoctor($branch);
    $practiceDates = [];
    for ($daysAgo = 1; $daysAgo <= 6; $daysAgo++) {
        $date = CarbonImmutable::parse('2026-11-16', 'Asia/Jakarta')->subDays($daysAgo);
        if (in_array($date->dayOfWeekIso, nearNowDataPracticeIsoDays($doctor), true)) {
            $practiceDates[] = $date->toDateString();
        }
    }
    ScheduleException::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'date' => $practiceDates[0]]);

    nearNowDataRun();

    $dates = Visit::query()->where('doctor_id', $doctor->id)->where('started_at', '<', NEAR_NOW_DATA_TODAY_START)->orderBy('started_at')
        ->get()->map(fn (Visit $visit): string => $visit->started_at->setTimezone('Asia/Jakarta')->toDateString())->all();
    $expected = array_slice(array_slice($practiceDates, 1), 0, 4);
    sort($expected);
    expect($dates)->toBe($expected)->and($dates)->not->toContain($practiceDates[0]);
});

it('D-274, D-393: 16 pasien uji dengan penanda nomor HP demo, tiga anggota keluarga akun demo dan 13 tanpa akun bernomor tetap', function () {
    $account = nearNowDataAccount();
    nearNowDataDoctor();

    nearNowDataRun();

    $new = Patient::query()->with('accountUser')->where('name', '!=', 'Pemilik Akun')->orderBy('id')->get();
    $family = $new->whereNotNull('account_user_id');
    $offline = $new->whereNull('account_user_id');
    expect($new)->toHaveCount(16)
        ->and($new->every(fn (Patient $patient): bool => nearNowDataIsMarked($patient)))->toBeTrue()
        ->and($new->filter(fn (Patient $patient): bool => str_contains($patient->name, 'Fiktif')))->toHaveCount(0)
        ->and($family->pluck('account_user_id')->unique()->values()->all())->toEqual([$account->id])
        ->and($family->map(fn (Patient $patient): string => $patient->relationship_to_account->value)->sort()->values()->all())->toBe(['child', 'parent', 'spouse'])
        ->and($family->pluck('phone')->filter()->all())->toBe([])
        ->and($offline->pluck('phone')->sort()->values()->all())->toBe(array_map(fn (int $n): string => sprintf('62800000005%02d', $n), range(1, 13)))
        ->and($new->pluck('medical_record_number')->every(fn (string $number): bool => preg_match('/^RM-\d{4}-\d{5}$/', $number) === 1))->toBeTrue()
        ->and(Patient::query()->count())->toBe(17);
});

it('D-393: pasien uji punya NIK fiktif 16 digit berformat benar, tanggal lahir, jenis kelamin, alamat, dan umur keluarga masuk akal', function () {
    nearNowDataAccount();
    nearNowDataDoctor();

    nearNowDataRun();

    $new = Patient::query()->where('name', '!=', 'Pemilik Akun')->orderBy('id')->get();
    foreach ($new as $patient) {
        $day = (int) $patient->birth_date->format('d') + ($patient->gender === Gender::Female ? 40 : 0);
        expect($patient->nik)->toMatch('/^\d{16}$/')
            ->and(substr((string) $patient->nik, 6, 6))->toBe(sprintf('%02d', $day).$patient->birth_date->format('my'))
            ->and($patient->gender)->toBeInstanceOf(Gender::class)
            ->and(trim((string) $patient->address))->not->toBe('');
    }
    expect($new->pluck('nik')->duplicates()->all())->toBe([]);

    // Pemilik akun 40 tahun, perempuan (domains/03-schedule-sessions/data.md §NearNowScheduleSeeder).
    $byRelationship = $new->whereNotNull('account_user_id')->keyBy(fn (Patient $patient): string => $patient->relationship_to_account->value);
    expect($byRelationship['child']->birth_date->age)->toBeGreaterThanOrEqual(3)->toBeLessThanOrEqual(18)
        ->and($byRelationship['spouse']->birth_date->age)->toBeGreaterThanOrEqual(35)->toBeLessThanOrEqual(45)
        ->and($byRelationship['spouse']->gender)->toBe(Gender::Male)
        ->and($byRelationship['parent']->birth_date->age)->toBeGreaterThanOrEqual(62)->toBeLessThanOrEqual(75);

    $bands = $new->whereNull('account_user_id')->map(fn (Patient $patient): string => match (true) {
        $patient->birth_date->age >= 4 && $patient->birth_date->age <= 11 => 'anak',
        $patient->birth_date->age >= 18 && $patient->birth_date->age <= 55 => 'dewasa',
        $patient->birth_date->age >= 60 && $patient->birth_date->age <= 80 => 'lansia',
        default => 'di luar rentang',
    });
    expect($bands->unique()->sort()->values()->all())->toBe(['anak', 'dewasa', 'lansia']);
});

it('D-393: kasus rekam medis bervariasi, gigi susu untuk anak dan gigi tetap untuk dewasa, kondisi dari ToothConditionSeeder', function () {
    nearNowDataAccount();
    nearNowDataDoctor();
    nearNowDataDoctor();

    nearNowDataRun();

    $visits = Visit::query()->with('patient')->whereNotNull('finished_at')->get();
    expect(MedicalRecord::query()->whereIn('visit_id', $visits->pluck('id'))->pluck('diagnosis')->unique()->count())->toBeGreaterThan(1);
    foreach ($visits as $visit) {
        $teeth = OdontogramEntry::query()->where('visit_id', $visit->id)->pluck('tooth_number')->map(fn ($number): int => (int) $number);
        $isChild = $visit->patient->birth_date->diffInYears($visit->started_at) < 12;
        expect($teeth->every(fn (int $number): bool => $isChild ? $number >= 51 && $number <= 85 : $number >= 11 && $number <= 48))->toBeTrue();
    }
    expect(OdontogramEntry::query()->join('tooth_conditions', 'tooth_conditions.id', '=', 'odontogram_entries.tooth_condition_id')->pluck('tooth_conditions.code')->unique()
        ->diff(['caries', 'filling', 'temporary_filling', 'root_canal_treatment', 'extracted', 'mobile', 'root_remnant', 'unerupted_impacted', 'healthy'])->all())->toBe([]);
});

it('D-393, D-1026: tiap kunjungan selesai memilih tindakan dari bank sesuai kasusnya, dengan rincian di catatan tindakan', function () {
    nearNowDataAccount();
    nearNowDataDoctor();
    nearNowDataDoctor();

    nearNowDataRun();

    // Teks rincian => kode tindakan bawaan, per kasus demo.
    $cases = [
        'Resin komposit gigi 36 (oklusal).' => ['tooth_filling'],
        'Gigi 46: pulpektomi, pengisian obat saluran akar, dan tambalan sementara.' => ['root_canal_treatment', 'temporary_filling'],
        'Seluruh rahang, dengan pemolesan.' => ['scaling'],
        'Gigi 31, anestesi lokal.' => ['permanent_tooth_extraction'],
        'Sisa akar gigi 15, anestesi lokal.' => ['permanent_tooth_extraction'],
        'Pemeriksaan dan pemolesan tambalan gigi 36.' => ['post_treatment_checkup'],
        'Glass ionomer gigi 84.' => ['tooth_filling'],
        'Gigi 71, anestesi topikal.' => ['primary_tooth_extraction'],
    ];
    $visits = Visit::query()->with('doctor')->whereNotNull('finished_at')->get();
    expect($visits)->toHaveCount(8);
    foreach ($visits as $visit) {
        $record = MedicalRecord::query()->where('visit_id', $visit->id)->sole();
        $choices = DB::table('medical_record_treatments')->join('treatments', 'treatments.id', '=', 'medical_record_treatments.treatment_id')
            ->where('medical_record_id', $record->id)->whereNull('superseded_at')->orderBy('medical_record_treatments.id')
            ->get(['treatments.code', 'treatments.name', 'medical_record_treatments.treatment_name', 'medical_record_treatments.recorded_by_user_id']);
        expect($cases)->toHaveKey((string) $record->treatment)
            ->and($choices->pluck('code')->all())->toBe($cases[(string) $record->treatment])
            ->and($choices->pluck('treatment_name')->all())->toBe($choices->pluck('name')->all())
            ->and($choices->pluck('recorded_by_user_id')->unique()->values()->all())->toEqual([$visit->doctor->user_id]);
    }
});

it('D-274, D-393: dijalankan dua kali tidak menggandakan pasien, pendaftaran, kunjungan, catatan medis, odontogram, jadwal, atau sesi', function () {
    nearNowDataAccount();
    nearNowDataDoctor();
    nearNowDataDoctor();

    nearNowDataRun();
    $first = nearNowDataTotals();
    nearNowDataRun();

    expect($first['appointments'])->toBeGreaterThan(0)->and($first['visits'])->toBeGreaterThan(0)->and($first['odontogram'])->toBeGreaterThan(0)
        ->and($first['treatment_choices'])->toBeGreaterThan(0)->and(nearNowDataTotals())->toBe($first);
});

it('D-274: tanpa akun pasien aktif bagian pendaftaran dan kunjungan dilewati dengan peringatan, jadwal dan sesi tetap dibuat', function () {
    $doctor = nearNowDataDoctor();
    Patient::factory()->create(['account_user_id' => null]);

    $this->artisan('db:seed', ['--class' => NearNowScheduleSeeder::class])
        ->expectsOutputToContain('Pendaftaran dan kunjungan uji dilewati: belum ada akun pasien aktif berpasien; jalankan DemoDataSeeder dulu.')
        ->assertSuccessful();

    expect(AppointmentSession::query()->where('doctor_id', $doctor->id)->count())->toBeGreaterThan(5)
        ->and(Appointment::query()->count())->toBe(0)->and(Visit::query()->count())->toBe(0)
        ->and(Patient::query()->count())->toBe(1);
});

it('D-393: akun pasien aktif yang bukan akun demo tidak dipakai sebagai pemilik data uji', function () {
    nearNowDataAccount('6281234567890');
    nearNowDataDoctor();

    $this->artisan('db:seed', ['--class' => NearNowScheduleSeeder::class])
        ->expectsOutputToContain('Pendaftaran dan kunjungan uji dilewati: belum ada akun pasien aktif berpasien; jalankan DemoDataSeeder dulu.')
        ->assertSuccessful();

    expect(Appointment::query()->count())->toBe(0)->and(Patient::query()->count())->toBe(1);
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
    DoctorBranch::factory()->create(['doctor_id' => $released->id, 'branch_id' => Branch::factory()->withOpeningHours()->create()->id, 'is_active' => false]);

    nearNowDataRun();

    $handledBy = fn (Doctor $doctor): int => Appointment::query()->whereHas('session', fn ($session) => $session->where('doctor_id', $doctor->id))->count();
    expect($handledBy($active))->toBeGreaterThan(0)->and($handledBy($inactive))->toBe(0)->and($handledBy($released))->toBe(0)
        ->and(Visit::query()->whereIn('doctor_id', [$inactive->id, $released->id])->count())->toBe(0);
});

it('D-274, D-393: tanpa pengiriman ke layanan luar; notifikasi dan audit tertulis seperti data nyata', function () {
    Http::fake();
    Queue::fake();
    nearNowDataAccount();
    nearNowDataDoctor();

    nearNowDataRun();

    Http::assertNothingSent();
    Queue::assertNothingPushed();
    expect(DB::table('notifications')->count())->toBeGreaterThan(0)
        ->and(DB::table('activity_log')->where('log_name', 'medical-records')->where('description', 'save_medical_record')->count())->toBeGreaterThan(0)
        ->and(DB::table('activity_log')->where('log_name', 'medical-records')->where('description', 'save_odontogram')->count())->toBeGreaterThan(0)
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
    // Pendaftaran uji hari ini sudah ada (pasien bertanda nomor HP demo), jadi hanya riwayat yang berjalan; SaveMedicalRecord dibuat gagal.
    $busy = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $doctor->branches()->firstOrFail()->id,
        'starts_at' => '2026-11-16 07:00:00', 'ends_at' => '2026-11-16 07:30:00',
    ]);
    Appointment::factory()->registered()->create([
        'appointment_session_id' => $busy->id, 'patient_id' => Patient::factory()->create(['phone' => '6280000000599', 'account_user_id' => null])->id,
    ]);
    $this->mock(SaveMedicalRecord::class)->shouldReceive('handle')->andThrow(new RuntimeException('gagal uji'));

    expect(fn () => app(NearNowScheduleSeeder::class)->run())->toThrow(RuntimeException::class, 'gagal uji');

    expect(now('UTC')->toDateTimeString())->toBe(NEAR_NOW_DATA_NOW)
        ->and(CarbonImmutable::now('UTC')->toDateTimeString())->toBe(NEAR_NOW_DATA_NOW);
});

it('D-274: di atas DB yang sudah berisi, sesi yang sudah punya pendaftaran tidak disentuh dan pasien lain tidak berubah', function () {
    $account = nearNowDataAccount();
    $doctor = nearNowDataDoctor();
    $existingPatient = Patient::factory()->create(['name' => 'Pasien Lama']);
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
        ->and(nearNowDataTodayStatuses($doctor)['pending_approval'])->toBe(1);
});

it('D-274, D-236, D-393: ringkasan konsol per dokter dan catatan toleransi terlambat', function () {
    nearNowDataAccount();
    $doctor = nearNowDataDoctor();
    $doctor->forceFill(['display_name' => 'drg. Uji Satu'])->save();

    $this->artisan('db:seed', ['--class' => NearNowScheduleSeeder::class])
        ->expectsOutputToContain('Pasien uji baru: 16.')
        ->expectsOutputToContain('drg. Uji Satu — pendaftaran uji hari ini: 5; kunjungan riwayat: 4; tidak hadir riwayat: 1.')
        ->expectsOutputToContain('drg. Uji Satu: toleransi keterlambatan diisi 15 menit.')
        ->assertSuccessful();

    $this->artisan('db:seed', ['--class' => NearNowScheduleSeeder::class])
        ->expectsOutputToContain('Pasien uji baru: 0.')
        ->expectsOutputToContain('drg. Uji Satu — pendaftaran uji hari ini: 0; kunjungan riwayat: 0; tidak hadir riwayat: 0.')
        ->assertSuccessful();
});
