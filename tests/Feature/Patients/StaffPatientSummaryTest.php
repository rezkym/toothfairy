<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;

/**
 * D-341 (keputusan user 2 Des 2026 + keputusan orchestrator Q5, Q6, Q10, Q12): prop `summary` di `staff/patients/show` untuk
 * isi kanan tab Ringkasan = `{upcoming_appointments, recent_visits}`. Dimuat hanya bila tab aktif = Ringkasan (pola D-255);
 * tab lain `summary: null`. "Mendatang" = pendaftaran pasien ini dalam `Appointment::operableBy`, status belum final
 * (pending_approval, registered, waiting, in_service, late), tanggal sesi ≥ hari ini menurut zona cabang sesi itu, urut sesi naik.
 * `recent_visits` = 3 kunjungan terbaru dalam scope baca klinis, `null` bagi yang tanpa hak baca klinis (D-242, D-244).
 */
beforeEach(function () {
    $this->withoutVite();
    // 16.30 UTC = 23.30 WIB (10 Mar) = 00.30 WITA (11 Mar): zona cabang menentukan "hari ini" (Q10).
    $this->travelTo(CarbonImmutable::parse('2036-03-10 16:30:00', 'UTC'));

    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->doctor->update(['display_name' => 'drg. Rina Pertama']);
    $this->branch = Branch::factory()->create(['name' => 'Cabang Melati', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->patient = Patient::factory()->create(['name' => 'Siti Aminah']);

    $this->makeSession = function (string $startsAtUtc, ?Branch $branch = null, mixed $doctor = null): AppointmentSession {
        $start = CarbonImmutable::parse($startsAtUtc, 'UTC');

        return AppointmentSession::factory()->create([
            'doctor_id' => ($doctor ?? $this->doctor)->id, 'branch_id' => ($branch ?? $this->branch)->id,
            'starts_at' => $start, 'ends_at' => $start->addMinutes(30),
        ]);
    };
    $this->makeAppointment = fn (AppointmentSession $session, AppointmentStatus $status = AppointmentStatus::Registered): Appointment => Appointment::factory()
        ->create(['patient_id' => $this->patient->id, 'appointment_session_id' => $session->id, 'status' => $status]);
    $this->makeVisit = function (string $startedAtUtc, ?User $doctorUser = null): Visit {
        $doctor = ($doctorUser ?? $this->staff)->doctor()->sole();
        DoctorBranch::query()->firstOrCreate(['doctor_id' => $doctor->id, 'branch_id' => $this->branch->id]);
        $session = ($this->makeSession)($startedAtUtc, null, $doctor);

        return Visit::factory()->for(Appointment::factory()->for($session, 'session')->for($this->patient)
            ->state(['status' => AppointmentStatus::Completed]))->create(['started_at' => CarbonImmutable::parse($startedAtUtc, 'UTC')]);
    };
    $this->open = fn (?User $user = null, array $query = []) => $this->actingAs($user ?? $this->staff)
        ->get(route('staff.patients.show', ['patient' => $this->patient, ...$query]))->assertOk();
    // Satu pendaftaran di praktik petugas agar pasien lolos aturan detail D-132 pada semua uji.
    $this->anchor = ($this->makeAppointment)(($this->makeSession)('2036-03-20 01:00:00'));
});

it('D-341, D-255: summary hanya dimuat di tab Ringkasan; tab lain, tab klinis, dan tab tak dikenal sesuai aturan', function () {
    ($this->makeVisit)('2036-02-01 01:00:00');

    foreach ([[], ['tab' => 'summary'], ['tab' => 'odontogram']] as $query) {
        $summary = ($this->open)(null, $query)->inertiaProps('summary');
        expect($summary)->toBeArray()->toHaveKeys(['upcoming_appointments', 'recent_visits']);
    }

    foreach (['visits', 'files', 'follow-ups'] as $tab) {
        expect(($this->open)(null, ['tab' => $tab])->inertiaProps('summary'))->toBeNull("tab {$tab}");
    }
});

it('D-341 Q12: recent_visits = 3 kunjungan terbaru (started_at turun, id turun) dalam scope klinis, hanya field riwayat', function () {
    $visits = collect(['2036-02-01 01:00:00', '2036-02-03 01:00:00', '2036-02-02 01:00:00', '2036-02-04 01:00:00', '2036-01-01 01:00:00'])
        ->map(fn (string $at) => ($this->makeVisit)($at));
    $otherDoctor = User::factory()->doctor()->withCurrentConsent()->create();
    ($this->makeVisit)('2036-03-01 01:00:00', $otherDoctor); // kunjungan dokter lain: di luar scope baca klinis, tidak ikut.

    $recent = ($this->open)()->inertiaProps('summary.recent_visits');

    expect(array_column($recent, 'id'))->toBe([$visits[3]->id, $visits[1]->id, $visits[2]->id])
        ->and(array_keys($recent[0]))->toBe(['id', 'started_at', 'doctor_name', 'branch_name', 'branch_timezone'])
        ->and($recent[0])->toMatchArray(['doctor_name' => 'drg. Rina Pertama', 'branch_name' => 'Cabang Melati', 'branch_timezone' => 'Asia/Jakarta']);
});

it('D-341 Q12, D-242, D-244: Admin cabang dan Superadmin tanpa medical-records.view menerima recent_visits null dan tidak ada data kunjungan di respons', function (string $actor) {
    ($this->makeVisit)('2036-02-01 01:00:00');
    $user = match ($actor) {
        'admin' => User::factory()->adminOf($this->branch)->withCurrentConsent()->create(),
        'superadmin' => User::factory()->withCurrentConsent()->create()->assignRole('superadmin'),
    };
    Role::findByName('superadmin', 'web')->revokePermissionTo('medical-records.view');

    foreach ([[], ['tab' => 'visits']] as $query) {
        $page = ($this->open)($user, $query);

        expect($page->inertiaProps('summary'))->toBeArray()->toHaveKeys(['upcoming_appointments', 'recent_visits'])
            ->and($page->inertiaProps('summary.recent_visits'))->toBeNull()
            ->and($page->inertiaProps('can_view_clinical'))->toBeFalse();
    }
})->with(['admin', 'superadmin']);

it('D-341 Q10: hanya status belum final yang mendatang (pending_approval, registered, waiting, in_service, late)', function (AppointmentStatus $status, bool $listed) {
    $this->anchor->update(['status' => AppointmentStatus::Completed]);
    $appointment = ($this->makeAppointment)(($this->makeSession)('2036-03-21 01:00:00'), $status);

    $ids = array_column(($this->open)()->inertiaProps('summary.upcoming_appointments'), 'id');

    expect(in_array($appointment->id, $ids, true))->toBe($listed);
})->with([
    [AppointmentStatus::PendingApproval, true],
    [AppointmentStatus::Registered, true],
    [AppointmentStatus::Waiting, true],
    [AppointmentStatus::InService, true],
    [AppointmentStatus::Late, true],
    [AppointmentStatus::Rejected, false],
    [AppointmentStatus::Completed, false],
    [AppointmentStatus::NoShow, false],
    [AppointmentStatus::Cancelled, false],
]);

it('D-341 Q10: tanggal sesi dibandingkan dengan hari ini menurut zona cabang sesi itu', function () {
    $makassar = Branch::factory()->create(['name' => 'Cabang Makassar', 'timezone' => 'Asia/Makassar']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $makassar->id]);
    $this->anchor->update(['status' => AppointmentStatus::Cancelled]);

    // Sekarang 10 Mar 23.30 WIB = 11 Mar 00.30 WITA. 15.30 UTC = 10 Mar 22.30 WIB (hari ini, sudah lewat jamnya); 15.45 UTC = 10 Mar 23.45 WITA (kemarin).
    $todayJakarta = ($this->makeAppointment)(($this->makeSession)('2036-03-10 15:30:00'));
    $yesterdayMakassar = ($this->makeAppointment)(($this->makeSession)('2036-03-10 15:45:00', $makassar));
    $yesterdayJakarta = ($this->makeAppointment)(($this->makeSession)('2036-03-09 15:30:00'));
    $tomorrowMakassar = ($this->makeAppointment)(($this->makeSession)('2036-03-11 01:00:00', $makassar));

    $ids = array_column(($this->open)()->inertiaProps('summary.upcoming_appointments'), 'id');

    expect($ids)->toContain($todayJakarta->id, $tomorrowMakassar->id)
        ->not->toContain($yesterdayMakassar->id)->not->toContain($yesterdayJakarta->id);
});

it('D-341 Q10: urut tanggal dan jam sesi naik; whitelist field, label status dari enum, tanpa field sensitif', function () {
    $later = ($this->makeAppointment)(($this->makeSession)('2036-03-25 02:00:00'), AppointmentStatus::PendingApproval);
    $earlier = ($this->makeAppointment)(($this->makeSession)('2036-03-12 03:00:00'), AppointmentStatus::Waiting);

    $rows = ($this->open)()->inertiaProps('summary.upcoming_appointments');

    expect(array_column($rows, 'id'))->toBe([$earlier->id, $this->anchor->id, $later->id])
        ->and(array_keys($rows[0]))->toBe(['id', 'starts_at', 'ends_at', 'branch_timezone', 'doctor_name', 'branch_name', 'status', 'status_label', 'can_view'])
        ->and($rows[0])->toMatchArray([
            'id' => $earlier->id, 'starts_at' => '2036-03-12T03:00:00.000000Z', 'branch_timezone' => 'Asia/Jakarta',
            'doctor_name' => 'drg. Rina Pertama', 'branch_name' => 'Cabang Melati', 'status' => 'waiting', 'status_label' => 'Menunggu',
        ])->and($rows[2]['status_label'])->toBe('Menunggu Persetujuan');
});

it('D-341 Q10: pendaftaran di praktik di luar operableBy tidak ikut walau milik pasien yang sama', function () {
    $foreignDoctor = User::factory()->doctor()->withCurrentConsent()->create();
    $foreignBranch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $foreignDoctor->doctor->id, 'branch_id' => $foreignBranch->id]);
    $foreign = ($this->makeAppointment)(($this->makeSession)('2036-03-12 03:00:00', $foreignBranch, $foreignDoctor->doctor));

    $ids = array_column(($this->open)()->inertiaProps('summary.upcoming_appointments'), 'id');

    expect($ids)->toBe([$this->anchor->id])->not->toContain($foreign->id);
});

it('D-341 Q10, D-242: Admin hanya melihat pendaftaran mendatang di praktik cabangnya', function (string $scope) {
    $otherDoctor = User::factory()->doctor()->withCurrentConsent()->create();
    $otherBranch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $otherDoctor->doctor->id, 'branch_id' => $otherBranch->id]);
    $other = ($this->makeAppointment)(($this->makeSession)('2036-03-12 03:00:00', $otherBranch, $otherDoctor->doctor));

    [$branches, $expectedIds] = match ($scope) {
        'cabang sendiri' => [[$this->branch], [$this->anchor->id]],
        'cabang lain' => [[$otherBranch], [$other->id]],
        'dua cabang' => [[$this->branch, $otherBranch], [$other->id, $this->anchor->id]],
    };
    $admin = User::factory()->adminOf(...$branches)->withCurrentConsent()->create();

    $rows = ($this->open)($admin)->inertiaProps('summary.upcoming_appointments');

    expect(array_column($rows, 'id'))->toBe($expectedIds);
})->with(['cabang sendiri', 'cabang lain', 'dua cabang']);

it('D-341 Q10: pendaftaran milik pasien lain tidak ikut', function () {
    $another = Appointment::factory()->create(['appointment_session_id' => ($this->makeSession)('2036-03-12 03:00:00')->id, 'status' => AppointmentStatus::Registered]);

    $ids = array_column(($this->open)()->inertiaProps('summary.upcoming_appointments'), 'id');

    expect($ids)->toBe([$this->anchor->id])->not->toContain($another->id);
});

it('D-341 Q6: can_view per baris = Gate viewForStaff; Admin cabang dan Superadmin melihat pendaftaran dalam lingkupnya', function (string $actor) {
    $second = ($this->makeAppointment)(($this->makeSession)('2036-03-12 03:00:00'));
    $user = match ($actor) {
        'dokter' => $this->staff,
        'admin' => User::factory()->adminOf($this->branch)->withCurrentConsent()->create(),
        'superadmin' => User::factory()->withCurrentConsent()->create()->assignRole('superadmin'),
    };

    $rows = ($this->open)($user)->inertiaProps('summary.upcoming_appointments');

    expect(array_column($rows, 'id'))->toBe([$second->id, $this->anchor->id]);
    foreach ($rows as $row) {
        $appointment = Appointment::query()->with('session.doctor', 'session.branch')->findOrFail($row['id']);
        expect($row['can_view'])->toBe(Gate::forUser($user)->allows('viewForStaff', $appointment));
    }
})->with(['dokter', 'admin', 'superadmin']);

it('D-341, 05-code-style.md §7.3: query Ringkasan tidak tumbuh seiring jumlah baris (eager loading, preventLazyLoading aktif)', function () {
    $seed = function (int $from, int $to) {
        foreach (range($from, $to) as $number) {
            ($this->makeAppointment)(($this->makeSession)(CarbonImmutable::parse('2036-04-01 01:00:00', 'UTC')->addDays($number)->toDateTimeString()));
            ($this->makeVisit)(CarbonImmutable::parse('2036-01-01 01:00:00', 'UTC')->addDays($number)->toDateTimeString());
        }
    };
    $countQueries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        ($this->open)();

        return count(DB::getQueryLog());
    };

    $seed(1, 2);
    ($this->open)(); // pemanasan: cache izin/role
    $few = $countQueries();
    $seed(3, 14);

    expect($countQueries())->toBe($few);
});
