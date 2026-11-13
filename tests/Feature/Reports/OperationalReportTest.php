<?php

use App\Actions\Reports\BuildOperationalReport;
use App\Enums\AppointmentStatus;
use App\Enums\AssignmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\MedicalRecord;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:00:00', 'UTC'));
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->branch = Branch::factory()->create();
    $this->practice = DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->filters = ['date_from' => '2036-11-10', 'date_to' => '2036-11-16', 'period' => 'week',
        'branch_id' => null, 'doctor_id' => null, 'status' => null, 'source' => null];
    $this->makeAppointment = function (string $startsAt, array $attributes = [], ?DoctorBranch $practice = null): Appointment {
        $practice ??= $this->practice;
        $session = AppointmentSession::query()->where('doctor_id', $practice->doctor_id)->where('starts_at', $startsAt)->first()
            ?? AppointmentSession::factory()->create(['doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id,
                'starts_at' => $startsAt, 'ends_at' => CarbonImmutable::parse($startsAt, 'UTC')->addHour()]);

        return Appointment::factory()->registered()->for($session, 'session')->create([
            'status' => AppointmentStatus::Completed, 'queue_number' => $session->appointments()->count() + 1, ...$attributes,
        ]);
    };
    $this->makeVisit = fn (Appointment $appointment): Visit => Visit::factory()->for($appointment)->create([
        'started_at' => now()->subHour(),
        'finished_at' => $appointment->status === AppointmentStatus::Completed ? now() : null,
    ]);
    $this->report = fn (array $filters = [], ?User $actor = null): array => app(BuildOperationalReport::class)
        ->handle([...$this->filters, ...$filters], $actor ?? $this->staff);
});

it('REPORT-01/04/07, D-208: hasil kosong memiliki kontrak lengkap, sembilan status berlabel dan angka nol', function () {
    $report = ($this->report)();
    expect(array_keys($report))->toBe(['filters', 'timezone', 'counts', 'status_counts', 'visits_by_doctor', 'visits_by_branch', 'top_treatments', 'can_view_treatments'])
        ->and($report['filters'])->toBe($this->filters)->and($report['timezone'])->toBe('Asia/Jakarta')
        ->and($report['counts'])->toBe(['registered' => 0, 'completed' => 0, 'cancelled' => 0, 'ever_late' => 0,
            'no_show' => 0, 'new_patients' => 0, 'returning_patients' => 0])
        ->and($report['visits_by_doctor'])->toBe([])->and($report['visits_by_branch'])->toBe([])
        ->and($report['top_treatments'])->toBe([])->and($report['can_view_treatments'])->toBeTrue();
    expect(array_keys($report['status_counts']))->toBe(array_column(AppointmentStatus::cases(), 'value'));
    foreach (AppointmentStatus::cases() as $status) {
        expect($report['status_counts'][$status->value])->toBe(['label' => $status->label(), 'count' => 0]);
    }
});

it('REPORT-04, TC-04, DL-44, D-161/208: terdaftar enam status dan pernah terlambat unik walau kini selesai atau batal', function () {
    foreach (AppointmentStatus::cases() as $status) {
        $appointment = ($this->makeAppointment)('2036-11-10 02:00:00', ['status' => $status,
            'created_at' => '2036-10-01 00:00:00', 'approved_at' => '2036-10-02 00:00:00']);
        if (in_array($status, [AppointmentStatus::Completed, AppointmentStatus::Cancelled], true)) {
            AppointmentEvent::factory()->count(2)->for($appointment)->create(['to_status' => AppointmentStatus::Late,
                'occurred_at' => '2036-12-01 00:00:00']);
        } else {
            AppointmentEvent::factory()->for($appointment)->create(['to_status' => AppointmentStatus::Waiting]);
        }
    }
    $report = ($this->report)();
    expect($report['counts'])->toBe(['registered' => 6, 'completed' => 1, 'cancelled' => 1, 'ever_late' => 2,
        'no_show' => 1, 'new_patients' => 0, 'returning_patients' => 0]);
    foreach (AppointmentStatus::cases() as $status) {
        expect($report['status_counts'][$status->value]['count'])->toBe(1);
    }
    expect(AppointmentEvent::query()->count())->toBe(11)->and(Visit::query()->count())->toBe(0);
    // REPORT-01: membaca ulang mencerminkan transaksi baru, tanpa cache atau evaluasi status saat baca.
    ($this->makeAppointment)('2036-11-10 02:00:00', ['status' => AppointmentStatus::Registered]);
    expect(($this->report)()['counts']['registered'])->toBe(7)->and(AppointmentEvent::query()->count())->toBe(11);
});

it('REPORT-05, DL-44, D-208 USER: pasien unik baru atau ulang memakai kunjungan selesai sebelumnya seluruh klinik', function () {
    $new = Patient::factory()->create();
    $returning = Patient::factory()->create();
    $inServiceHistory = Patient::factory()->create();
    $foreign = DoctorBranch::factory()->create(['is_active' => false]);
    $previous = ($this->makeAppointment)('2036-11-09 16:59:59', ['patient_id' => $returning->id, 'source' => 'online'], $foreign);
    ($this->makeVisit)($previous);
    // Tidak selesai bukan riwayat completed; completed tanpa Visit juga bukan kunjungan completed.
    ($this->makeVisit)(($this->makeAppointment)('2036-11-08 02:00:00', ['patient_id' => $inServiceHistory->id, 'status' => AppointmentStatus::InService], $foreign));
    ($this->makeAppointment)('2036-11-08 02:00:00', ['patient_id' => $new->id], $foreign);
    foreach ([$new, $new, $returning, $returning, $inServiceHistory] as $patient) {
        ($this->makeVisit)(($this->makeAppointment)('2036-11-10 02:00:00', ['patient_id' => $patient->id]));
    }
    foreach (['day', 'week', 'month'] as $period) {
        $report = ($this->report)(['period' => $period, 'source' => 'offline', 'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
        expect($report['counts']['new_patients'])->toBe(2)->and($report['counts']['returning_patients'])->toBe(1)
            ->and($report['counts']['completed'])->toBe(5)
            ->and($report['visits_by_doctor'])->toBe([['doctor_id' => $this->doctor->id, 'doctor_name' => $this->doctor->display_name, 'visit_count' => 5]]);
    }
    $report = ($this->report)(['date_from' => '2036-11-11']);
    expect($report['counts']['new_patients'])->toBe(0)->and($report['counts']['returning_patients'])->toBe(0);
});

it('REPORT-05, D-208: tabel kunjungan hanya completed, berurut jumlah lalu ID serta label dokter dan cabang', function () {
    $second = DoctorBranch::factory()->create();
    $third = DoctorBranch::factory()->create();
    foreach ([$this->practice, $second, $second, $third] as $practice) {
        ($this->makeVisit)(($this->makeAppointment)('2036-11-10 02:00:00', [], $practice));
    }
    ($this->makeVisit)(($this->makeAppointment)('2036-11-10 02:00:00', ['status' => AppointmentStatus::InService], $third));
    ($this->makeAppointment)('2036-11-10 02:00:00', [], $third);
    $second->doctor()->update(['is_active' => false]);
    $second->branch()->update(['is_active' => false]);
    $second->update(['is_active' => false]);
    $superadmin = User::factory()->create()->assignRole('superadmin');
    $report = ($this->report)([], $superadmin);
    expect($report['visits_by_doctor'])->toBe([
        ['doctor_id' => $second->doctor_id, 'doctor_name' => $second->doctor()->sole()->display_name, 'visit_count' => 2],
        ['doctor_id' => $this->doctor->id, 'doctor_name' => $this->doctor->display_name, 'visit_count' => 1],
        ['doctor_id' => $third->doctor_id, 'doctor_name' => $third->doctor()->sole()->display_name, 'visit_count' => 1],
    ])->and($report['visits_by_branch'])->toBe([
        ['branch_id' => $second->branch_id, 'branch_name' => $second->branch()->sole()->name, 'visit_count' => 2],
        ['branch_id' => $this->branch->id, 'branch_name' => $this->branch->name, 'visit_count' => 1],
        ['branch_id' => $third->branch_id, 'branch_name' => $third->branch()->sole()->name, 'visit_count' => 1],
    ]);
});

it('REPORT-02, TC-35, D-208: tujuh hari dan bulan konsisten untuk angka aditif tanpa memperluas rentang eksplisit', function () {
    foreach (range(10, 16) as $day) {
        $appointment = ($this->makeAppointment)("2036-11-{$day} 02:00:00");
        ($this->makeVisit)($appointment);
        AppointmentEvent::factory()->for($appointment)->create(['to_status' => AppointmentStatus::Late]);
    }
    ($this->makeVisit)(($this->makeAppointment)('2036-11-30 02:00:00'));
    $week = ($this->report)();
    $month = ($this->report)(['date_from' => '2036-11-01', 'date_to' => '2036-11-30', 'period' => 'month']);
    $totals = ['registered' => 0, 'completed' => 0, 'ever_late' => 0];
    foreach (range(1, 30) as $day) {
        $date = sprintf('2036-11-%02d', $day);
        $report = ($this->report)(['date_from' => $date, 'date_to' => $date, 'period' => 'day']);
        foreach (array_keys($totals) as $key) {
            $totals[$key] += $report['counts'][$key];
        }
    }
    expect($week['counts']['completed'])->toBe(7)->and($totals)->toBe(['registered' => 8, 'completed' => 8, 'ever_late' => 7]);
    foreach ($totals as $key => $total) {
        expect($month['counts'][$key])->toBe($total);
    }
    foreach (['day', 'month'] as $period) {
        expect(($this->report)(['period' => $period])['counts'])->toBe($week['counts']);
    }
});

it('REPORT-02, D-73/208: batas kalender zona klinik inklusif awal eksklusif akhir tanpa tambahan sesi running', function () {
    foreach (['Asia/Jakarta', 'Asia/Jayapura'] as $timezone) {
        config(['clinic.timezone' => $timezone]);
        $start = CarbonImmutable::parse('2036-11-10', $timezone)->utc();
        $this->travelTo($start->addMinutes(30));
        foreach ([$start->subSecond(), $start, $start->addDay()->subSecond(), $start->addDay()] as $instant) {
            ($this->makeAppointment)($instant->format('Y-m-d H:i:s'), ['status' => AppointmentStatus::Waiting]);
        }
        $report = ($this->report)(['date_from' => '2036-11-10', 'date_to' => '2036-11-10', 'period' => 'day']);
        expect($report['timezone'])->toBe($timezone)->and($report['counts']['registered'])->toBe(2)
            ->and($report['status_counts']['waiting']['count'])->toBe(2);
        // Pisahkan fixture zona pertama dari pengamatan zona kedua tanpa menghapus baris.
        Appointment::query()->update(['status' => AppointmentStatus::Rejected]);
    }
});

it('REPORT-03/07/08, TC-35, D-208: setiap filter diterapkan ke seluruh angka tabel pasien dan tindakan', function () {
    $second = DoctorBranch::factory()->create();
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->create();
    DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $assistant->id, 'doctor_id' => $second->doctor_id,
        'branch_id' => $second->branch_id, 'status' => AssignmentStatus::Active]);
    foreach ([[$this->practice, 'online'], [$this->practice, 'offline'], [$second, 'offline']] as [$practice, $source]) {
        $appointment = ($this->makeAppointment)('2036-11-10 02:00:00', ['source' => $source], $practice);
        MedicalRecord::factory()->for(($this->makeVisit)($appointment))->create(['treatment' => 'Tambal']);
        AppointmentEvent::factory()->for($appointment)->create(['to_status' => AppointmentStatus::Late]);
    }
    ($this->makeAppointment)('2036-11-10 02:00:00', ['status' => AppointmentStatus::Cancelled]);
    foreach ([['doctor_id' => $second->doctor_id], ['branch_id' => $second->branch_id], ['source' => 'online'],
        ['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'source' => 'offline', 'status' => 'completed']] as $filters) {
        $report = ($this->report)($filters, $assistant);
        expect($report['counts'])->toBe(['registered' => 1, 'completed' => 1, 'cancelled' => 0, 'ever_late' => 1,
            'no_show' => 0, 'new_patients' => 1, 'returning_patients' => 0])
            ->and($report['top_treatments'])->toBe([['treatment' => 'Tambal', 'visit_count' => 1]])
            ->and($report['visits_by_doctor'])->toHaveCount(1)->and($report['visits_by_branch'])->toHaveCount(1);
    }
    $report = ($this->report)(['status' => 'cancelled'], $assistant);
    expect($report['counts']['registered'])->toBe(0)->and($report['counts']['completed'])->toBe(0)
        ->and($report['counts']['cancelled'])->toBe(1)->and($report['counts']['new_patients'])->toBe(0)
        ->and($report['top_treatments'])->toBe([])->and($report['visits_by_doctor'])->toBe([]);
});

it('REPORT-07, OQ-13, D-208: tindakan trim whitespace, case-sensitive, bukan sinonim, top sepuluh dan urutan stabil', function () {
    $treatments = [null, '', '   ', " \t\r\n ", ' Tambal ', "\n\tTambal\r ", 'tambal', 'TAMBAL', 'Tambal  gigi'];
    foreach (range(1, 11) as $index) {
        $treatments[] = sprintf('Jenis %02d', $index);
    }
    foreach ($treatments as $treatment) {
        MedicalRecord::factory()->for(($this->makeVisit)(($this->makeAppointment)('2036-11-10 02:00:00')))
            ->create(['treatment' => $treatment, 'internal_note' => 'RAHASIA', 'diagnosis' => 'RAHASIA']);
    }
    MedicalRecord::factory()->for(($this->makeVisit)(($this->makeAppointment)('2036-11-10 02:00:00', ['status' => AppointmentStatus::InService])))
        ->create(['treatment' => 'Belum selesai']);
    $report = ($this->report)();
    $expected = [['treatment' => 'Tambal', 'visit_count' => 2]];
    foreach (range(1, 9) as $index) {
        $expected[] = ['treatment' => sprintf('Jenis %02d', $index), 'visit_count' => 1];
    }
    expect($report['top_treatments'])->toBe($expected);
    // Persempit kumpulan agar variasi case dan spasi internal terbukti sebagai jenis berbeda.
    $records = MedicalRecord::query()->where('treatment', 'like', 'Jenis %')->get();
    foreach ($records as $record) {
        $record->visit()->firstOrFail()->appointment()->update(['status' => AppointmentStatus::Cancelled]);
    }
    expect(($this->report)()['top_treatments'])->toBe([
        ['treatment' => 'Tambal', 'visit_count' => 2], ['treatment' => 'TAMBAL', 'visit_count' => 1],
        ['treatment' => 'Tambal  gigi', 'visit_count' => 1], ['treatment' => 'tambal', 'visit_count' => 1],
    ]);
});

it('REPORT-08, D-208: filter asing silang dan hilang tidak membuka scope serta pencabutan assignment langsung berlaku', function () {
    $foreign = DoctorBranch::factory()->create();
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->create();
    foreach ([$this->practice, $foreign] as $practice) {
        $appointment = ($this->makeAppointment)('2036-11-10 02:00:00', [], $practice);
        MedicalRecord::factory()->for(($this->makeVisit)($appointment))->create(['treatment' => 'Tambal']);
        AppointmentEvent::factory()->for($appointment)->create(['to_status' => AppointmentStatus::Late]);
    }
    foreach ([$this->staff, $assistant] as $actor) {
        expect(($this->report)([], $actor)['counts']['completed'])->toBe(1);
        foreach ([['doctor_id' => $foreign->doctor_id], ['branch_id' => $foreign->branch_id],
            ['doctor_id' => $this->doctor->id, 'branch_id' => $foreign->branch_id], ['doctor_id' => PHP_INT_MAX]] as $filters) {
            $report = ($this->report)($filters, $actor);
            expect(array_sum($report['counts']))->toBe(0)->and($report['visits_by_doctor'])->toBe([])
                ->and($report['visits_by_branch'])->toBe([])->and($report['top_treatments'])->toBe([]);
        }
    }
    DoctorAssistantAssignment::query()->where('assistant_user_id', $assistant->id)->update(['status' => AssignmentStatus::Revoked]);
    expect(array_sum(($this->report)([], $assistant)['counts']))->toBe(0);
    foreach ([$this->doctor, $this->branch, $this->practice] as $inactive) {
        $inactive->update(['is_active' => false]);
        expect(array_sum(($this->report)()['counts']))->toBe(0);
        $inactive->update(['is_active' => true]);
    }
});

it('REPORT-08/10, D-208 USER: angka operasional tidak memberi akses tindakan tanpa scope dan izin klinis', function () {
    MedicalRecord::factory()->for(($this->makeVisit)(($this->makeAppointment)('2036-11-10 02:00:00')))->create(['treatment' => 'Tambal']);
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->create();
    expect(($this->report)([], $assistant)['top_treatments'])->toBe([['treatment' => 'Tambal', 'visit_count' => 1]]);
    $superadmin = User::factory()->create()->assignRole('superadmin')->givePermissionTo('medical-records.view');
    Role::findByName('assistant')->revokePermissionTo('medical-records.view');
    $assistant->unsetRelation('roles')->unsetRelation('permissions');
    foreach ([$assistant, $superadmin] as $actor) {
        $report = ($this->report)([], $actor);
        expect($report['counts']['completed'])->toBe(1)->and($report['can_view_treatments'])->toBeFalse()
            ->and($report['top_treatments'])->toBe([]);
    }
});

it('REPORT-08, D-208: reports.view wajib termasuk Superadmin dan izin lain tidak menggantikannya', function () {
    $actor = User::factory()->create()->givePermissionTo('appointments.manage');
    expect(fn () => ($this->report)([], $actor))->toThrow(AuthorizationException::class);
    $superadmin = User::factory()->create()->assignRole('superadmin');
    Role::findByName('superadmin')->revokePermissionTo('reports.view');
    expect(fn () => ($this->report)([], $superadmin))->toThrow(AuthorizationException::class);
    $actor->givePermissionTo('reports.view');
    expect(array_sum(($this->report)([], $actor)['counts']))->toBe(0);
});

it('NFR-08, TC-04, D-208: query agregat tetap ketika data bertambah dan membaca tidak menulis data pelayanan', function () {
    $measure = function (): array {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $report = ($this->report)();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        return [$report, $queries];
    };
    ($this->report)(); // Hangatkan role/izin saja, bukan cache hasil laporan.
    [$empty, $smallQueries] = $measure();
    foreach (range(1, 20) as $index) {
        $appointment = ($this->makeAppointment)('2036-11-10 02:00:00');
        MedicalRecord::factory()->for(($this->makeVisit)($appointment))->create(['treatment' => 'Tambal']);
    }
    [$large, $largeQueries] = $measure();
    expect($empty['counts']['completed'])->toBe(0)->and($large['counts']['completed'])->toBe(20)
        ->and(count($largeQueries))->toBe(count($smallQueries))->toBeLessThanOrEqual(8)
        ->and(collect($largeQueries)->contains(fn (array $query): bool => str_contains(strtolower($query['query']), 'group by')))->toBeTrue()
        ->and(collect($largeQueries)->filter(fn (array $query): bool => ! str_starts_with(strtolower($query['query']), 'select')))->toBeEmpty();
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('visits', 20);
    $this->assertDatabaseCount('medical_records', 20);
});
