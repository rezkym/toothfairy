<?php

use App\Actions\MedicalRecords\SaveMedicalRecord;
use App\Enums\AppointmentStatus;
use App\Enums\FamilyRelationship;
use App\Enums\Gender;
use App\Enums\SessionAttentionReason;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\BranchOpeningException;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\PracticeSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\NearNow\NearNowAppointmentFlow;
use Database\Seeders\NearNow\NearNowAvailablePatient;
use Database\Seeders\NearNowScheduleSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/NearNowRuleHelpers.php';

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-16 14:10', 'Asia/Jakarta')->utc());
});

function ruleAccounts(): void
{
    User::factory()->create(['name' => 'Ratna'])->assignRole('superadmin');
    $owner = User::factory()->create(['name' => 'Mira', 'phone' => '6280000000301']);
    $owner->assignRole('patient');
    Patient::factory()->create(['name' => 'Mira', 'phone' => $owner->phone, 'birth_date' => '1986-05-10', 'gender' => Gender::Female,
        'account_user_id' => $owner->id, 'relationship_to_account' => FamilyRelationship::Self]);
}

function ruleDoctor(Branch $branch, int $number = 1): Doctor
{
    $doctor = Doctor::factory()->create(['display_name' => "drg. Rani {$number}", 'late_after_minutes' => null]);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'is_active' => true]);

    return $doctor;
}

function ruleRun(string $local = '2026-11-16 14:10'): string
{
    test()->travelTo(CarbonImmutable::parse($local, 'Asia/Jakarta')->utc());
    test()->withoutMockingConsoleOutput();
    expect(Artisan::call('db:seed', ['--class' => NearNowScheduleSeeder::class]))->toBe(0);

    return Artisan::output();
}

function ruleSession(Doctor $doctor, Branch $branch, string $start): AppointmentSession
{
    $time = CarbonImmutable::parse("2026-11-17 {$start}", 'Asia/Jakarta')->utc();

    return AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'starts_at' => $time, 'ends_at' => $time->addHour()]);
}

it('PK-57 pemeriksa mendeteksi setiap pelanggaran', function () {
    $branch = Branch::factory()->withOpeningHours('08:00', '16:00')->create(['name' => 'Melati']);
    $doctor = ruleDoctor($branch);
    $schedule = PracticeSchedule::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'day_of_week' => 2,
        'start_time' => '17:00:00', 'end_time' => '19:00:00', 'is_active' => true]);
    $patient = Patient::factory()->create(['name' => 'Lina']);
    $first = ruleSession($doctor, $branch, '17:00');
    $second = ruleSession($doctor, $branch, '17:30');
    foreach ([$first, $second] as $session) {
        Appointment::factory()->registered()->create(['appointment_session_id' => $session->id, 'patient_id' => $patient->id, 'status' => AppointmentStatus::InService]);
    }
    expect(nearNowViolations())->toBe(["jadwal {$schedule->id}", "sesi {$first->id}", "sesi {$second->id}", "bentrok dokter {$doctor->id}",
        "bentrok pasien {$patient->id}", "pemeriksaan ganda dokter {$doctor->id}", "pemeriksaan ganda pasien {$patient->id}"]);
});

it('PK-57 tiga dokter satu cabang tidak berebut pasien', function () {
    ruleAccounts();
    $branch = Branch::factory()->withOpeningHours()->create(['name' => 'Melati']);
    foreach (range(1, 3) as $i) {
        ruleDoctor($branch, $i);
    }
    ruleRun();
    expect(nearNowViolations())->toBe([])->and(Appointment::where('status', AppointmentStatus::InService)->count())->toBe(3);
});

it('PK-57 dua dokter Senin lalu Selasa tetap dapat membuat data', function () {
    ruleAccounts();
    $branch = Branch::factory()->withOpeningHours()->create(['name' => 'Melati']);
    ruleDoctor($branch);
    ruleDoctor($branch, 2);
    ruleRun();
    ruleRun('2026-11-17 10:10');
    expect(nearNowViolations())->toBe([]);
});

it('PK-57 enam dokter di dua cabang mengikuti jam buka dan pengecualian', function (string $local, array $starts, bool $closed = false) {
    ruleAccounts();
    $branches = [];
    foreach (['Melati', 'Mawar'] as $name) {
        $branch = Branch::factory()->create(['name' => $name]);
        if ($closed) {
            BranchOpeningException::factory()->create(['branch_id' => $branch->id, 'date' => '2026-11-16']);
        }
        $branches[] = $branch;
    }
    $doctors = [];
    foreach (range(1, 6) as $i) {
        $doctors[] = ruleDoctor($branches[$i % 2], $i);
    }
    $output = ruleRun($local);
    expect(nearNowViolations())->toBe([]);
    $day = CarbonImmutable::parse($local, 'Asia/Jakarta')->startOfDay();
    foreach ($doctors as $doctor) {
        $sessions = AppointmentSession::where('doctor_id', $doctor->id)->where('starts_at', '>=', $day->utc())
            ->where('starts_at', '<', $day->addDay()->utc())->orderBy('starts_at')->get();
        expect($sessions->map(fn ($s) => $s->starts_at->setTimezone('Asia/Jakarta')->format('H:i'))->all())->toBe($starts);
        foreach ($sessions as $session) {
            expect($session->starts_at->toImmutable()->addHour()->equalTo($session->ends_at))->toBeTrue();
        }
    }
    if ($local === '2026-11-16 14:10') {
        expect($output)->toContain('tidak ada pasien bebas')->and(Appointment::where('status', AppointmentStatus::PendingApproval)->count())->toBe(4);
    }
})->with([
    ['2026-11-16 00:10', ['08:00', '09:00', '10:00', '11:00', '12:00']],
    ['2026-11-16 07:10', ['08:00', '09:00', '10:00', '11:00', '12:00']],
    ['2026-11-16 10:10', ['10:00', '11:00', '12:00', '13:00', '14:00']],
    ['2026-11-16 14:10', ['14:00', '15:00', '16:00', '17:00', '18:00']],
    ['2026-11-16 17:10', ['17:00', '18:00', '19:00']],
    ['2026-11-16 19:30', ['19:00']],
    ['2026-11-16 21:30', []], ['2026-11-15 10:00', []], ['2026-11-16 10:00', [], true],
]);

it('PK-57 jam yang sudah diatur tetap sama termasuk riwayat', function () {
    ruleAccounts();
    $branch = Branch::factory()->withOpeningHours('08:00', '16:00')->create(['name' => 'Melati']);
    ruleDoctor($branch);
    $before = $branch->openingHours()->orderBy('id')->get()->toArray();
    expect(ruleRun())->toContain('di luar jam buka');
    expect($branch->openingHours()->orderBy('id')->get()->toArray())->toBe($before)
        ->and(AppointmentSession::all()->every(fn ($s) => $s->ends_at->setTimezone('Asia/Jakarta')->format('H:i') <= '16:00'))->toBeTrue()
        ->and(nearNowViolations())->toBe([]);
});

it('PK-57 hanya cabang terpakai diisi dan dampaknya dilaporkan', function () {
    ruleAccounts();
    $branch = Branch::factory()->create(['name' => 'Melati']);
    $unused = Branch::factory()->create(['name' => 'Mawar']);
    $doctor = ruleDoctor($branch);
    $empty = ruleSession($doctor, $branch, '20:00');
    $busy = ruleSession($doctor, $branch, '21:00');
    Appointment::factory()->registered()->create(['appointment_session_id' => $busy->id]);
    $output = ruleRun();
    expect($branch->openingHours()->orderBy('day_of_week')->get()->map(fn ($h) => [$h->day_of_week, $h->opens_at, $h->closes_at])->all())
        ->toBe(array_map(fn ($d) => [$d, '08:00', '20:00'], range(1, 6)))
        ->and($unused->openingHours()->count())->toBe(0)
        ->and($empty->refresh()->state)->toBe(SessionState::Cancelled)
        ->and($busy->refresh()->state)->not->toBe(SessionState::Cancelled)
        ->and($busy->attention_reason)->toBe(SessionAttentionReason::OutsideOpeningHours)
        ->and($output)->toContain('Melati: jam buka diisi Senin–Sabtu 08.00–20.00', '1 sesi dibatalkan', '1 sesi perlu ditangani');
});

it('PK-57 tanpa Superadmin cabang kosong dilewati', function () {
    $branch = Branch::factory()->create(['name' => 'Melati']);
    $doctor = ruleDoctor($branch);
    expect(ruleRun())->toContain('Melati', 'tanpa Superadmin aktif')
        ->and($branch->openingHours()->count())->toBe(0)->and(AppointmentSession::count())->toBe(0)->and($doctor->refresh()->late_after_minutes)->toBeNull();
});

it('PK-57 toleransi diisi hanya jika kosong dan punya jadwal atau sesi', function () {
    $branch = Branch::factory()->withOpeningHours()->create(['name' => 'Melati']);
    $first = ruleDoctor($branch);
    $second = ruleDoctor($branch, 2);
    $second->update(['late_after_minutes' => 30]);
    $third = ruleDoctor(Branch::factory()->create(['name' => 'Mawar']), 3);
    ruleRun();
    expect($first->refresh()->late_after_minutes)->toBe(15)->and($second->refresh()->late_after_minutes)->toBe(30)
        ->and($third->refresh()->late_after_minutes)->toBeNull()->and(ruleRun())->not->toContain('toleransi keterlambatan diisi');
});

it('PK-57 status antrean dan titipan mengikuti waktu setempat', function (string $local, array $today, array $later) {
    ruleAccounts();
    ruleDoctor(Branch::factory()->create(['name' => 'Melati']));
    $output = ruleRun($local);
    $day = CarbonImmutable::parse($local, 'Asia/Jakarta')->startOfDay();
    $rows = Appointment::with('session')->orderBy('id')->get();
    $statuses = fn ($items) => $items->map(fn ($a) => $a->status->value)->values()->all();
    expect($statuses($rows->filter(fn ($a) => $a->session->starts_at->setTimezone('Asia/Jakarta')->isSameDay($day))))->toBe($today)
        ->and($statuses($rows->filter(fn ($a) => $a->session->starts_at >= $day->addDay())))->toBe($later)
        ->and(nearNowViolations())->toBe([]);
    if ($later !== []) {
        expect($output)->toContain('titipan');
    }
})->with([
    ['2026-11-16 07:10', ['cancelled', 'registered', 'registered', 'pending_approval', 'registered'], []],
    ['2026-11-16 19:30', ['cancelled', 'in_service'], ['pending_approval', 'registered']],
    ['2026-11-16 21:30', [], ['pending_approval', 'registered']],
    ['2026-11-15 10:00', [], ['pending_approval', 'registered']],
]);

it('PK-57 pengulangan tidak mengubah jumlah baris semua tabel', function (string $time) {
    ruleAccounts();
    ruleDoctor(Branch::factory()->create(['name' => 'Melati']));
    $counts = fn () => collect(Schema::getTableListing(schemaQualified: false))->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()])->all();
    ruleRun("2026-11-16 {$time}");
    $before = $counts();
    ruleRun("2026-11-16 {$time}");
    expect($counts())->toBe($before)->and(nearNowViolations())->toBe([]);
})->with(['14:10', '19:30', '21:30']);

it('PK-57 pemeriksaan Senin dipertahankan sampai selesai dan dapat dimulai lagi', function () {
    ruleAccounts();
    $doctor = ruleDoctor(Branch::factory()->create(['name' => 'Melati']));
    ruleRun();
    expect(nearNowViolations())->toBe([]);
    $active = Appointment::where('status', AppointmentStatus::InService)->sole();
    $before = $active->getAttributes();
    foreach (['2026-11-17 10:10', '2026-11-18 21:30', '2026-11-19 10:10'] as $local) {
        expect(ruleRun($local))->toContain("{$doctor->display_name}: {$active->patient->name} masih Sedang Diperiksa di sesi 16/11 14:00. Riwayat dilewati dan tidak ada pemeriksaan baru sampai ditandai Selesai.")
            ->and($active->refresh()->getAttributes())->toBe($before)->and(nearNowViolations())->toBe([]);
    }
    app(NearNowAppointmentFlow::class)->complete($active, $doctor->user);
    ruleRun('2026-11-20 10:10');
    expect($active->refresh()->status)->toBe(AppointmentStatus::Completed)
        ->and(Appointment::where('status', AppointmentStatus::InService)->count())->toBe(1)->and(nearNowViolations())->toBe([]);
});

it('PK-57 kegagalan transaksi hanya menyisakan jam buka lalu dapat dicoba lagi', function () {
    ruleAccounts();
    $branch = Branch::factory()->create(['name' => 'Melati']);
    $doctor = ruleDoctor($branch);
    $this->mock(SaveMedicalRecord::class)->shouldReceive('handle')->andThrow(new RuntimeException('gagal uji'));
    expect(fn () => app(NearNowScheduleSeeder::class)->run())->toThrow(RuntimeException::class, 'gagal uji');
    expect($branch->openingHours()->count())->toBe(6)->and(AppointmentSession::count())->toBe(0)->and(PracticeSchedule::count())->toBe(0)
        ->and(Appointment::count())->toBe(0)->and($doctor->refresh()->late_after_minutes)->toBeNull()->and(nearNowViolations())->toBe([]);
    app()->forgetInstance(SaveMedicalRecord::class);
    ruleRun();
    expect(Appointment::count())->toBeGreaterThan(0)->and(nearNowViolations())->toBe([]);
});

it('PK-57 langkah riwayat tanpa pasien bebas dilaporkan', function () {
    ruleAccounts();
    ruleDoctor(Branch::factory()->withOpeningHours()->create(['name' => 'Melati']));
    $picker = app(NearNowAvailablePatient::class);
    $this->mock(NearNowAvailablePatient::class)->shouldReceive('pick')
        ->andReturnUsing(fn (array $patients, int $offset, AppointmentSession $session, AppointmentStatus $target): ?Patient => $session->ends_at->isPast()
            ? null : $picker->pick($patients, $offset, $session, $target));

    expect(ruleRun('2026-11-16 23:40'))->toContain('langkah riwayat dilewati karena tidak ada pasien bebas');
});

function ruleMorningBranch(): Branch
{
    $branch = Branch::factory()->withOpeningHours('08:00', '20:00')->create(['name' => 'Melati']);
    // Profil pagi ditentukan oleh id dokter yang habis dibagi tiga.
    $doctor = Doctor::factory()->create(['id' => 3, 'display_name' => 'drg. Rani']);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'is_active' => true]);

    return $branch;
}

it('PK-57 pengecualian lampau membatasi sesi riwayat tanpa memotong jadwal mingguan', function () {
    ruleAccounts();
    $branch = ruleMorningBranch();
    BranchOpeningException::factory()->open('10:00', '12:00')->create(['branch_id' => $branch->id, 'date' => '2026-11-10']);
    BranchOpeningException::factory()->create(['branch_id' => $branch->id, 'date' => '2026-11-11']);
    ruleRun();

    $visit = Appointment::where('status', AppointmentStatus::Completed)->whereHas('session', fn ($q) => $q->whereDate('starts_at', '2026-11-10'))->sole();
    expect($visit->session->starts_at->setTimezone('Asia/Jakarta')->format('H:i'))->toBe('10:00')
        ->and(AppointmentSession::whereBetween('starts_at', ['2026-11-10 17:00:00', '2026-11-11 16:59:59'])->count())->toBe(0)
        ->and(PracticeSchedule::where('day_of_week', 2)->where('is_active', true)->get()->map(fn ($s) => [$s->start_time, $s->end_time])->all())
        ->toBe([['08:00:00', '13:00:00']])->and(nearNowViolations())->toBe([]);
});

it('PK-57 penutupan cabang minggu depan dilaporkan terpisah dari libur pola', function () {
    $branch = ruleMorningBranch();
    BranchOpeningException::factory()->create(['branch_id' => $branch->id, 'date' => '2026-11-17']);

    expect(ruleRun('2026-11-16 21:30'))->toContain('tanggal dilewati: 17/11 (cabang tutup).',
        'libur 21/11, 22/11). 5 slot di luar jam buka.', 'hari ini dilewati: tidak ada slot tersisa di dalam jam buka. 2 slot di luar jam buka.')
        ->not->toContain('libur 17/11');
});

it('PK-57 pilot tutup tujuh hari tidak menggagalkan riwayat dokter lain', function () {
    ruleAccounts();
    config(['clinic.pilot_branch_name' => 'Pilot']);
    $pilot = Branch::factory()->withOpeningHours('08:00', '20:00')->create(['name' => 'Pilot']);
    foreach (range(16, 22) as $day) {
        BranchOpeningException::factory()->create(['branch_id' => $pilot->id, 'date' => "2026-11-{$day}"]);
    }
    $first = Doctor::factory()->create(['display_name' => 'drg. Ana']);
    $second = ruleDoctor(Branch::factory()->withOpeningHours('08:00', '20:00')->create(['name' => 'Melati']));
    $output = ruleRun();
    $bookings = fn (Doctor $doctor) => Appointment::whereHas('session', fn ($query) => $query->where('doctor_id', $doctor->id))->exists();

    expect($output)->toContain('drg. Ana — Pilot: hari ini dilewati: cabang tutup.', 'drg. Ana — Pilot: 0 sesi baru')
        ->and(DoctorBranch::where('doctor_id', $first->id)->exists())->toBeFalse()
        ->and(PracticeSchedule::where('doctor_id', $first->id)->exists())->toBeFalse()
        ->and(AppointmentSession::where('doctor_id', $first->id)->exists())->toBeFalse()
        ->and($bookings($first))->toBeFalse()->and($bookings($second))->toBeTrue()
        ->and(nearNowViolations())->toBe([]);
});

it('PK-57 jendela pagi di luar jam mingguan tidak berarti hari ini habis', function () {
    $branch = Branch::factory()->withOpeningHours('14:00', '20:00')->create(['name' => 'Melati']);
    ruleDoctor($branch);
    BranchOpeningException::factory()->open('06:00', '20:00')->create(['branch_id' => $branch->id, 'date' => '2026-11-16']);
    expect(ruleRun('2026-11-16 06:10'))->toContain('hari ini dilewati: semua slot yang direncanakan di luar jam buka mingguan. 5 slot di luar jam buka.')
        ->and(AppointmentSession::where('starts_at', '<', '2026-11-16 17:00:00')->count())->toBe(0);
});

it('PK-57 pemeriksa mendeteksi sesi tanpa pasangan praktik aktif kecuali sesi dibatalkan', function () {
    $branch = Branch::factory()->withOpeningHours()->create(['name' => 'Melati']);
    $doctor = Doctor::factory()->create(['display_name' => 'drg. Ana']);
    $session = ruleSession($doctor, $branch, '10:00');
    ruleSession($doctor, $branch, '11:00')->update(['state' => SessionState::Cancelled]);
    expect(nearNowViolations())->toBe(["sesi {$session->id} tanpa pasangan aktif"]);
});

// Karakterisasi sebelum dan sesudah pemisahan perencanaan dan penulisan sesi.
it('PK-57 WIT sebelum buka memakai lima sesi lokal dan tidak menggandakan pendaftaran', function () {
    ruleAccounts();
    ruleDoctor(Branch::factory()->withOpeningHours('08:00', '20:00')->create(['name' => 'Melati', 'timezone' => 'Asia/Jayapura']));
    // 05.10 WIB = 07.10 WIT = 22.10 UTC sehari sebelumnya.
    ruleRun('2026-11-16 05:10');
    $sessions = AppointmentSession::where('starts_at', '>=', '2026-11-15 15:00:00')->where('starts_at', '<', '2026-11-16 15:00:00')->orderBy('starts_at')->get();
    expect($sessions->map(fn ($s) => $s->starts_at->setTimezone('Asia/Jayapura')->format('H:i'))->all())
        ->toBe(['08:00', '09:00', '10:00', '11:00', '12:00'])
        ->and($sessions->last()->ends_at->setTimezone('Asia/Jayapura')->format('H:i'))->toBe('13:00')
        ->and(Appointment::whereIn('appointment_session_id', $sessions->modelKeys())->orderBy('id')->get()->map(fn ($a) => $a->status->value)->all())
        ->toBe(['cancelled', 'registered', 'registered', 'pending_approval', 'registered']);
    $count = Appointment::count();
    ruleRun('2026-11-16 05:10');
    expect(Appointment::count())->toBe($count)->and(nearNowViolations())->toBe([]);
});

it('PK-57 WIB dan WIT berbagi pasien uji tanpa bentrok', function () {
    ruleAccounts();
    foreach (['Asia/Jakarta', 'Asia/Jayapura'] as $index => $zone) {
        $branch = Branch::factory()->withOpeningHours('08:00', '20:00')->create(['name' => "Cabang {$index}", 'timezone' => $zone]);
        ruleDoctor($branch, $index + 1);
    }
    ruleRun('2026-11-16 10:10');
    expect(Appointment::where('status', AppointmentStatus::InService)->count())->toBe(2)
        ->and(nearNowViolations())->toBe([]);
});

function ruleSchedule(Doctor $doctor, Branch $branch, int $day, string $from, string $until, int $minutes = 60): PracticeSchedule
{
    return PracticeSchedule::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'day_of_week' => $day,
        'start_time' => $from, 'end_time' => $until, 'session_duration_minutes' => $minutes]);
}

it('PK-57 pola pemeriksa menangkap irisan di batas pekan lintas zona', function () {
    $west = Branch::factory()->withOpeningHours()->create(['name' => 'Barat', 'timezone' => 'Asia/Jakarta']);
    $east = Branch::factory()->withOpeningHours()->create(['name' => 'Timur', 'timezone' => 'Asia/Jayapura']);
    $doctor = ruleDoctor($west);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $east->id, 'is_active' => true]);
    ruleSchedule($doctor, $west, 7, '22:00', '23:00');
    ruleSchedule($doctor, $east, 1, '00:00', '01:00');
    expect(nearNowViolations())->toBe(["bentrok jadwal dokter {$doctor->id}"]);
});

it('PK-57 pola Selasa memakai jadwal lama dan hanya menambah rentang bebas sesuai jatah', function (bool $full) {
    ruleAccounts();
    $branch = ruleMorningBranch();
    $doctor = Doctor::sole();
    $old = ruleSchedule($doctor, $branch, 2, '08:00', '13:00');
    if ($full) {
        foreach (range(8, 12) as $hour) {
            $start = CarbonImmutable::parse("2026-11-17 {$hour}:00", 'Asia/Jakarta')->utc();
            AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'practice_schedule_id' => $old->id,
                'starts_at' => $start, 'ends_at' => $start->addHour(), 'capacity' => 1]);
        }
    }
    ruleRun('2026-11-17 10:10');
    $sessions = AppointmentSession::whereDate('starts_at', '2026-11-17')->orderBy('starts_at')->get();
    expect($sessions)->toHaveCount(5)
        ->and($sessions->where('practice_schedule_id', $old->id))->toHaveCount($full ? 5 : 3)
        ->and(Appointment::where('status', AppointmentStatus::InService)->sole()->session->practice_schedule_id)->toBe($old->id)
        ->and(PracticeSchedule::where('day_of_week', 2)->orderBy('start_time')->pluck('start_time')->all())
        ->toBe($full ? ['08:00:00'] : ['08:00:00', '13:00:00'])
        ->and(nearNowViolations())->toBe([]);
})->with([true, false]);

it('PK-57 pola terbelah oleh jadwal cabang WIT dan melaporkan bentrok', function () {
    $branch = ruleMorningBranch();
    $east = Branch::factory()->withOpeningHours()->create(['name' => 'Timur', 'timezone' => 'Asia/Jayapura']);
    $doctor = Doctor::sole();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $east->id, 'is_active' => true]);
    ruleSchedule($doctor, $east, 1, '18:00', '19:00');
    $output = ruleRun();
    expect(PracticeSchedule::where('branch_id', $branch->id)->where('day_of_week', 1)->orderBy('start_time')->get()->map(fn ($s) => [$s->start_time, $s->end_time])->all())
        ->toBe([['14:00:00', '16:00:00'], ['17:00:00', '19:00:00']])
        ->and($output)->toContain('1 slot dilewati karena beririsan dengan jadwal lain.')
        ->and(nearNowViolations())->toBe([]);
});

it('PK-57 pola Senin berikutnya menggunakan empat slot lama dan satu slot baru', function () {
    ruleAccounts();
    ruleMorningBranch();
    ruleRun();
    $old = PracticeSchedule::where('day_of_week', 1)->sole();
    ruleRun('2026-11-23 15:10');
    $new = PracticeSchedule::where('day_of_week', 1)->where('start_time', '19:00:00')->sole();
    expect($new->end_time)->toBe('20:00:00')
        ->and(AppointmentSession::whereDate('starts_at', '2026-11-23')->orderBy('starts_at')->pluck('practice_schedule_id')->all())
        ->toBe([$old->id, $old->id, $old->id, $old->id, $new->id])->and(nearNowViolations())->toBe([]);
    $counts = fn () => [PracticeSchedule::count(), AppointmentSession::count(), Appointment::count()];
    $before = $counts();
    ruleRun('2026-11-23 15:10');
    expect($counts())->toBe($before);
});

it('PK-57 pola tujuh hari berturut-turut tidak menimbulkan irisan', function () {
    ruleAccounts();
    $first = ruleMorningBranch();
    $second = Branch::factory()->withOpeningHours('08:00', '20:00')->create(['name' => 'Mawar']);
    foreach ([1 => $first, 2 => $second] as $id => $branch) {
        $doctor = Doctor::factory()->create(['id' => $id, 'display_name' => "drg. Ayu {$id}"]);
        DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'is_active' => true]);
    }
    foreach (['07:10', '10:10', '14:10', '17:10', '21:30', '12:10', '09:10'] as $offset => $time) {
        $date = '2026-11-'.(16 + $offset);
        ruleRun("{$date} {$time}");
        expect(nearNowViolations())->toBe([]);
        if ($time !== '21:30') {
            expect(AppointmentSession::whereDate('starts_at', $date)->distinct()->count('doctor_id'))->toBe(3);
        }
    }
});

it('PK-57 pola sesi manual hanya menahan slot pada tanggalnya', function () {
    $branch = ruleMorningBranch();
    $manual = ruleSession(Doctor::sole(), $branch, '10:00');
    ruleRun();
    $schedule = PracticeSchedule::where('day_of_week', 2)->sole();
    expect([$schedule->start_time, $schedule->end_time])->toBe(['08:00:00', '13:00:00'])
        ->and($manual->refresh()->practice_schedule_id)->toBeNull()
        ->and(AppointmentSession::where('practice_schedule_id', $schedule->id)->count())->toBe(4);
    ruleRun('2026-11-23 14:10');
    expect(AppointmentSession::where('practice_schedule_id', $schedule->id)->whereDate('starts_at', '2026-11-24')->count())->toBe(5)
        ->and(nearNowViolations())->toBe([]);
});

it('PK-57 pola menjaga jadwal petugas dan melewati slot yang tidak cocok', function () {
    $branch = ruleMorningBranch();
    $doctor = Doctor::sole();
    $old = ruleSchedule($doctor, $branch, 1, '14:00', '15:00');
    $short = ruleSchedule($doctor, $branch, 1, '16:00', '17:00', 30);
    $attributes = fn () => [$old->refresh()->getAttributes(), $short->refresh()->getAttributes()];
    $before = $attributes();
    $output = ruleRun();
    expect($attributes())->toBe($before)
        ->and($output)->toContain('1 slot dilewati karena beririsan dengan jadwal lain.')
        ->and(AppointmentSession::whereDate('starts_at', '2026-11-16')->orderBy('starts_at')->get()
            ->map(fn ($s) => $s->starts_at->setTimezone('Asia/Jakarta')->format('H:i'))->all())->toBe(['14:00', '15:00', '17:00', '18:00'])
        ->and(nearNowViolations())->toBe([]);
});

it('PK-57 pola sore Senin lalu Selasa tidak beririsan', function () {
    $branch = Branch::factory()->withOpeningHours('08:00', '20:00')->create(['name' => 'Melati']);
    $doctor = Doctor::factory()->create(['id' => 1, 'display_name' => 'drg. Rani']);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'is_active' => true]);
    ruleRun();
    ruleRun('2026-11-17 10:10');
    expect(nearNowViolations())->toBe([]);
});

it('PK-57 T5 jadwal cabang nonaktif tidak menghalangi sesi di cabang aktif', function () {
    $melati = Branch::factory()->withOpeningHours('08:00', '20:00')->create(['name' => 'Melati']);
    $mawar = Branch::factory()->withOpeningHours('08:00', '20:00')->create(['name' => 'Mawar']);
    $doctor = ruleDoctor($melati);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $mawar->id, 'is_active' => true]);
    // Jadwal lama belum terbit saat Melati dinonaktifkan.
    $old = ruleSchedule($doctor, $melati, 1, '14:00', '19:00');
    $before = $old->refresh()->getAttributes();
    $melati->update(['is_active' => false]);

    ruleRun('2026-11-23 14:10');

    expect(AppointmentSession::whereDate('starts_at', '2026-11-23')->where('branch_id', $mawar->id)->count())->toBe(5)
        ->and(AppointmentSession::where('branch_id', $melati->id)->count())->toBe(0)
        ->and($old->refresh()->getAttributes())->toBe($before)
        ->and(nearNowViolations())->toBe([]);
});

it('PK-57 T5 pilot memakai jadwal lama yang akan bisa terbit setelah pasangan dibuat', function () {
    config(['clinic.pilot_branch_name' => 'Pilot']);
    $pilot = Branch::factory()->withOpeningHours('08:00', '20:00')->create(['name' => 'Pilot']);
    $doctor = Doctor::factory()->create(['display_name' => 'drg. Ana']);
    $old = ruleSchedule($doctor, $pilot, 1, '15:00', '17:00');
    $before = $old->refresh()->getAttributes();

    ruleRun();

    expect(DoctorBranch::where('doctor_id', $doctor->id)->where('is_active', true)->sole()->branch_id)->toBe($pilot->id)
        ->and(AppointmentSession::whereDate('starts_at', '2026-11-16')->where('practice_schedule_id', $old->id)->count())->toBe(2)
        ->and($old->refresh()->getAttributes())->toBe($before)
        ->and(nearNowViolations())->toBe([]);
});

// Karakterisasi keluaran sebelum dan sesudah pemusatan tipe rencana.
it('PK-57 T5 melaporkan saat seluruh slot hari ini beririsan', function () {
    $branch = ruleMorningBranch();
    ruleSchedule(Doctor::sole(), $branch, 1, '14:00', '19:00', 30);

    expect(ruleRun())->toContain('drg. Rani — Melati: hari ini dilewati: ada irisan dengan jadwal lain. 5 slot dilewati karena beririsan dengan jadwal lain.')
        ->and(AppointmentSession::whereDate('starts_at', '2026-11-16')->count())->toBe(0)
        ->and(nearNowViolations())->toBe([]);
});

it('PK-57 T5 melaporkan jumlah slot riwayat yang beririsan', function () {
    ruleAccounts();
    $branch = ruleMorningBranch();
    ruleSchedule(Doctor::sole(), $branch, 2, '09:00', '10:00', 30);

    expect(ruleRun())->toContain('drg. Rani — riwayat: 1 slot dilewati karena beririsan dengan jadwal lain.')
        ->and(nearNowViolations())->toBe([]);
});

it('PK-57 T5 sesi hari ini pada jam penuh memakai jadwal lama setelah cabang buka 08.30', function () {
    $branch = Branch::factory()->withOpeningHours('08:30', '16:30')->create(['name' => 'Melati']);
    $doctor = Doctor::factory()->create(['id' => 3, 'display_name' => 'drg. Rani']);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'is_active' => true]);
    ruleRun();
    $old = PracticeSchedule::where('day_of_week', 2)->sole();
    expect([$old->start_time, $old->end_time])->toBe(['09:00:00', '13:00:00']);

    ruleRun('2026-11-24 07:10');

    $sessions = AppointmentSession::whereDate('starts_at', '2026-11-24')->orderBy('starts_at')->get();
    expect($sessions)->toHaveCount(5)
        ->and($sessions->map(fn ($s) => $s->starts_at->setTimezone('Asia/Jakarta')->format('H:i'))->all())
        ->toBe(['09:00', '10:00', '11:00', '12:00', '13:00']);
    $new = PracticeSchedule::where('day_of_week', 2)->where('start_time', '13:00:00')->sole();
    expect($sessions->pluck('practice_schedule_id')->all())->toBe([$old->id, $old->id, $old->id, $old->id, $new->id])
        ->and($new->end_time)->toBe('14:00:00')
        ->and(nearNowViolations())->toBe([]);
});

it('PK-57 T5 cabang dengan jam buka kurang dari satu sesi melewati hari ini', function () {
    $branch = Branch::factory()->withOpeningHours('08:30', '09:15')->create(['name' => 'Melati']);
    ruleDoctor($branch);

    expect(ruleRun('2026-11-16 07:10'))->toContain('drg. Rani 1 — Melati: hari ini dilewati: semua slot yang direncanakan di luar jam buka mingguan. 5 slot di luar jam buka.')
        ->and(AppointmentSession::whereDate('starts_at', '2026-11-16')->count())->toBe(0)
        ->and(nearNowViolations())->toBe([]);
});

it('PK-57 T5 pengecualian buka 06.30 menghasilkan sesi di jam penuh', function () {
    $branch = ruleMorningBranch();
    BranchOpeningException::factory()->open('06:30', '20:00')->create(['branch_id' => $branch->id, 'date' => '2026-11-16']);

    ruleRun('2026-11-16 06:10');

    $sessions = AppointmentSession::whereDate('starts_at', '2026-11-16')->orderBy('starts_at')->get();
    expect($sessions->map(fn ($s) => $s->starts_at->setTimezone('Asia/Jakarta')->format('H:i'))->all())
        ->toBe(['08:00', '09:00', '10:00', '11:00'])
        ->and(nearNowViolations())->toBe([]);
});

it('PK-57 T5 pembulatan jam buka larut tidak menggeser jendela hari ini ke besok', function () {
    $branch = ruleMorningBranch();
    BranchOpeningException::factory()->open('23:30', '23:59')->create(['branch_id' => $branch->id, 'date' => '2026-11-16']);

    expect(ruleRun())->toContain('drg. Rani — Melati: hari ini dilewati: terlalu dekat tengah malam.');
    $sessions = AppointmentSession::whereBetween('starts_at', ['2026-11-15 17:00:00', '2026-11-17 16:59:59'])->orderBy('starts_at')->get();
    expect($sessions->map(fn ($s) => $s->starts_at->setTimezone('Asia/Jakarta')->format('d H:i'))->all())
        ->toBe(['17 08:00', '17 09:00', '17 10:00', '17 11:00', '17 12:00'])
        ->and(nearNowViolations())->toBe([]);
});
