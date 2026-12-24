<?php

use App\Actions\Reports\BuildOperationalReport;
use App\Enums\AppointmentStatus;
use App\Enums\AssignmentStatus;
use App\Enums\SessionDelayAction;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordTreatment;
use App\Models\Patient;
use App\Models\SessionDelayHistory;
use App\Models\Treatment;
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
    // D-1031: satu kunjungan beserta rekam medisnya; `$choices` = pilihan bank yang masih berlaku, `$note` = tulisan bebas.
    $this->makeRecord = function (?string $note = null, array $choices = [], array $attributes = [], ?DoctorBranch $practice = null): MedicalRecord {
        $appointment = ($this->makeAppointment)('2036-11-10 02:00:00', $attributes, $practice);
        $record = MedicalRecord::factory()->for(($this->makeVisit)($appointment))->create(['treatment' => $note]);
        foreach ($choices as $treatment) {
            MedicalRecordTreatment::factory()->create(['medical_record_id' => $record->id, 'treatment_id' => $treatment->id]);
        }

        return $record;
    };
    $this->report = fn (array $filters = [], ?User $actor = null): array => app(BuildOperationalReport::class)
        ->handle([...$this->filters, ...$filters], $actor ?? $this->staff);
    // D-763, D-764: sesi dengan panjang bebas dan kunjungan dengan jam mulai dan selesai eksplisit (UTC).
    $this->makeSession = fn (string $startsAt, int $minutes, ?DoctorBranch $practice = null): AppointmentSession => AppointmentSession::factory()->create([
        'doctor_id' => ($practice ?? $this->practice)->doctor_id, 'branch_id' => ($practice ?? $this->practice)->branch_id,
        'starts_at' => $startsAt, 'ends_at' => CarbonImmutable::parse($startsAt, 'UTC')->addMinutes($minutes)]);
    $this->makeTimedVisit = fn (Appointment $appointment, string $startedAt, ?string $finishedAt = null): Visit => Visit::factory()->for($appointment)->create([
        'started_at' => $startedAt, 'finished_at' => $finishedAt]);
    // D-769, D-770: satu baris riwayat jadwal mundur (pasang, ubah, hapus) pada sebuah sesi; alasan dan catatan tetap bawaan pabrik.
    $this->makeDelay = fn (AppointmentSession $session, SessionDelayAction $action, ?int $old, ?int $new, array $attributes = []): SessionDelayHistory => SessionDelayHistory::factory()->create([
        'appointment_session_id' => $session->id, 'action' => $action, 'old_minutes' => $old, 'new_minutes' => $new, ...$attributes]);
    // Sesi yang pernah ditandai: satu pendaftaran pada sesi itu, lalu pasang pertama kali dengan `$minutes` menit.
    $this->makeMarkedSession = function (string $startsAt, int $minutes, ?DoctorBranch $practice = null, array $appointment = []): AppointmentSession {
        $session = ($this->makeAppointment)($startsAt, $appointment, $practice)->session;
        ($this->makeDelay)($session, SessionDelayAction::Set, null, $minutes);

        return $session;
    };
});

it('REPORT-01/04/07, D-208: hasil kosong memiliki kontrak lengkap, sembilan status berlabel dan angka nol', function () {
    $report = ($this->report)();
    expect(array_keys($report))->toBe(['filters', 'timezone', 'counts', 'practice_time', 'session_delays', 'status_counts', 'visits_by_doctor', 'visits_by_branch', 'top_treatments', 'free_text_treatment_visits', 'can_view_treatments'])
        ->and($report['filters'])->toBe($this->filters)->and($report['timezone'])->toBe('Asia/Jakarta')
        ->and($report['counts'])->toBe(['registered' => 0, 'completed' => 0, 'cancelled' => 0, 'ever_late' => 0,
            'no_show' => 0, 'new_patients' => 0, 'returning_patients' => 0])
        ->and($report['visits_by_doctor'])->toBe([])->and($report['visits_by_branch'])->toBe([])
        ->and($report['top_treatments'])->toBe([])->and($report['free_text_treatment_visits'])->toBe(0)
        ->and($report['can_view_treatments'])->toBeTrue()
        ->and($report['practice_time'])->toBe(['average_exam_minutes' => null, 'after_hours_exams' => 0])
        ->and($report['session_delays'])->toBe(['marked_sessions' => 0, 'average_minutes' => null]);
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
    $tambal = Treatment::factory()->create(['name' => 'Tambal']);
    foreach ([[$this->practice, 'online'], [$this->practice, 'offline'], [$second, 'offline']] as [$practice, $source]) {
        $appointment = ($this->makeAppointment)('2036-11-10 02:00:00', ['source' => $source], $practice);
        $record = MedicalRecord::factory()->for(($this->makeVisit)($appointment))->create(['treatment' => null]);
        MedicalRecordTreatment::factory()->create(['medical_record_id' => $record->id, 'treatment_id' => $tambal->id]);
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

it('REPORT-07, D-1031: contoh spesifikasi — pilihan bank dihitung per nama dan kunjungan teks bebas saja dihitung satu baris tanpa isinya', function () {
    $tambal = Treatment::factory()->create(['name' => 'Tambal gigi']);
    $scaling = Treatment::factory()->create(['name' => 'Scaling']);
    ($this->makeRecord)('gigi 16, komposit', [$tambal, $scaling]); // Budi
    ($this->makeRecord)(null, [$tambal]); // Citra
    ($this->makeRecord)('cabut gigi susu'); // Dewi
    ($this->makeRecord)(); // Eko
    $report = ($this->report)();
    expect($report['top_treatments'])->toBe([['treatment' => 'Tambal gigi', 'visit_count' => 2], ['treatment' => 'Scaling', 'visit_count' => 1]])
        ->and($report['free_text_treatment_visits'])->toBe(1)
        ->and(json_encode($report))->not->toContain('cabut gigi susu')
        ->and(json_encode($report))->not->toContain('komposit');
});

it('REPORT-07, D-1031: nama sama dari dua cabang digabung mengikuti collation dan memakai nama tindakan berid terkecil', function () {
    $second = DoctorBranch::factory()->create();
    $first = Treatment::factory()->forBranch($this->branch)->create(['name' => 'Tambal gigi']);
    $other = Treatment::factory()->forBranch($second->branch)->create(['name' => 'TAMBAL GIGI']);
    ($this->makeRecord)(null, [$first]);
    ($this->makeRecord)(null, [$other], [], $second);
    ($this->makeRecord)(null, [$other], [], $second); // id lebih besar dipakai lebih banyak
    $superadmin = User::factory()->create()->assignRole('superadmin')->givePermissionTo('medical-records.view');
    expect(($this->report)([], $superadmin)['top_treatments'])->toBe([['treatment' => 'Tambal gigi', 'visit_count' => 3]])
        ->and(($this->report)(['branch_id' => $second->branch_id], $superadmin)['top_treatments'])
        ->toBe([['treatment' => 'TAMBAL GIGI', 'visit_count' => 2]]);
});

it('REPORT-07, D-1031: nama terbaru di bank dipakai, tindakan nonaktif tetap dihitung, pilihan yang dilepas tidak', function () {
    $renamed = Treatment::factory()->create(['name' => 'Tambal lama']);
    $inactive = Treatment::factory()->inactive()->create(['name' => 'Scaling']);
    $released = Treatment::factory()->create(['name' => 'Cabut gigi']);
    ($this->makeRecord)(null, [$renamed]);
    $record = ($this->makeRecord)(null, [$inactive]);
    MedicalRecordTreatment::factory()->create(['medical_record_id' => $record->id, 'treatment_id' => $released->id,
        'superseded_at' => '2036-11-10 00:30:00']);
    $renamed->update(['name' => 'Tambal gigi']);
    expect(($this->report)()['top_treatments'])->toBe([
        ['treatment' => 'Scaling', 'visit_count' => 1], ['treatment' => 'Tambal gigi', 'visit_count' => 1],
    ])->and(($this->report)()['free_text_treatment_visits'])->toBe(0);
});

it('REPORT-07, D-1031: satu kunjungan yang memilih dua tindakan senama dihitung sekali', function () {
    $old = Treatment::factory()->inactive()->create(['name' => 'Scaling']);
    $new = Treatment::factory()->create(['name' => 'Scaling']);
    ($this->makeRecord)(null, [$old, $new]);
    expect(($this->report)()['top_treatments'])->toBe([['treatment' => 'Scaling', 'visit_count' => 1]]);
});

it('REPORT-07, OQ-13, D-208, D-1031: teks bebas tanpa pilihan berlaku dihitung bila tidak kosong sesudah whitespace tepi dibuang', function () {
    $released = Treatment::factory()->create(['name' => 'Cabut gigi']);
    foreach ([null, '', '   ', " \t\r\n "] as $note) {
        ($this->makeRecord)($note);
    }
    foreach (['Tambal', "\n\tTambal\r ", 'x'] as $note) {
        ($this->makeRecord)($note);
    }
    $record = ($this->makeRecord)('cabut sisa akar');
    MedicalRecordTreatment::factory()->create(['medical_record_id' => $record->id, 'treatment_id' => $released->id,
        'superseded_at' => '2036-11-10 00:30:00']);
    ($this->makeRecord)('Belum selesai', [], ['status' => AppointmentStatus::InService]);
    $report = ($this->report)();
    expect($report['free_text_treatment_visits'])->toBe(4)->and($report['top_treatments'])->toBe([]);
});

it('REPORT-07, D-208, D-1031: top sepuluh dan urutan jumlah lalu nama, baris teks bebas di luar batas', function () {
    $treatments = [];
    foreach (range(1, 11) as $index) {
        $treatments[] = Treatment::factory()->create(['name' => sprintf('Jenis %02d', $index)]);
    }
    foreach ($treatments as $treatment) {
        ($this->makeRecord)(null, [$treatment]);
    }
    ($this->makeRecord)(null, [$treatments[10]]); // Jenis 11 dua kunjungan: naik ke urutan pertama.
    ($this->makeRecord)('tulisan bebas');
    $expected = [['treatment' => 'Jenis 11', 'visit_count' => 2]];
    foreach (range(1, 9) as $index) {
        $expected[] = ['treatment' => sprintf('Jenis %02d', $index), 'visit_count' => 1];
    }
    $report = ($this->report)();
    expect($report['top_treatments'])->toBe($expected)->and($report['free_text_treatment_visits'])->toBe(1);
});

it('REPORT-03/07, D-1031: filter cabang, dokter, status, sumber dan tanggal berlaku pada pilihan bank dan teks bebas', function () {
    $second = DoctorBranch::factory()->create();
    $tambal = Treatment::factory()->create(['name' => 'Tambal']);
    $scaling = Treatment::factory()->create(['name' => 'Scaling']);
    ($this->makeRecord)(null, [$tambal], ['source' => 'online']);
    ($this->makeRecord)('bebas satu', [], ['source' => 'online']);
    ($this->makeRecord)(null, [$scaling], ['source' => 'offline'], $second);
    ($this->makeRecord)('bebas dua', [], ['source' => 'offline'], $second);
    ($this->makeRecord)('belum selesai', [$scaling], ['status' => AppointmentStatus::InService]);
    $superadmin = User::factory()->create()->assignRole('superadmin')->givePermissionTo('medical-records.view');
    $seen = fn (array $filters): array => [
        array_column(($this->report)($filters, $superadmin)['top_treatments'], 'visit_count', 'treatment'),
        ($this->report)($filters, $superadmin)['free_text_treatment_visits'],
    ];
    expect($seen([]))->toBe([['Scaling' => 1, 'Tambal' => 1], 2])
        ->and($seen(['branch_id' => $second->branch_id]))->toBe([['Scaling' => 1], 1])
        ->and($seen(['doctor_id' => $this->doctor->id]))->toBe([['Tambal' => 1], 1])
        ->and($seen(['source' => 'offline']))->toBe([['Scaling' => 1], 1])
        ->and($seen(['status' => 'completed']))->toBe([['Scaling' => 1, 'Tambal' => 1], 2])
        ->and($seen(['status' => 'in_service']))->toBe([[], 0])
        ->and($seen(['date_from' => '2036-11-11']))->toBe([[], 0]);
});

it('REPORT-08/10, D-1031: angka teks bebas mengikuti scope dan izin klinis yang sama dengan pilihan bank', function () {
    $foreign = DoctorBranch::factory()->create();
    $tambal = Treatment::factory()->create(['name' => 'Tambal']);
    ($this->makeRecord)(null, [$tambal]);
    ($this->makeRecord)('bebas sendiri');
    ($this->makeRecord)('bebas asing', [], [], $foreign);
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->create();
    $admin = User::factory()->adminOf($this->branch)->create()->givePermissionTo('reports.view'); // D-244: Admin bercabang tanpa hak klinis.
    $superadmin = User::factory()->create()->assignRole('superadmin')->givePermissionTo('medical-records.view');
    expect(($this->report)([], $assistant)['free_text_treatment_visits'])->toBe(1)
        ->and(($this->report)([], $superadmin)['free_text_treatment_visits'])->toBe(2)
        ->and(($this->report)([], $admin)['can_view_treatments'])->toBeFalse()
        ->and(($this->report)([], $admin)['top_treatments'])->toBe([])
        ->and(($this->report)([], $admin)['free_text_treatment_visits'])->toBe(0);
    Role::findByName('assistant')->revokePermissionTo('medical-records.view');
    $assistant->unsetRelation('roles')->unsetRelation('permissions');
    $report = ($this->report)([], $assistant);
    expect($report['counts']['completed'])->toBe(2)->and($report['top_treatments'])->toBe([])
        ->and($report['free_text_treatment_visits'])->toBe(0);
});

it('REPORT-08, D-208: filter asing silang dan hilang tidak membuka scope serta pencabutan assignment langsung berlaku', function () {
    $foreign = DoctorBranch::factory()->create();
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->create();
    $tambal = Treatment::factory()->create(['name' => 'Tambal']);
    foreach ([$this->practice, $foreign] as $practice) {
        $appointment = ($this->makeAppointment)('2036-11-10 02:00:00', [], $practice);
        $record = MedicalRecord::factory()->for(($this->makeVisit)($appointment))->create(['treatment' => null]);
        MedicalRecordTreatment::factory()->create(['medical_record_id' => $record->id, 'treatment_id' => $tambal->id]);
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
    ($this->makeRecord)(null, [Treatment::factory()->create(['name' => 'Tambal'])]);
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->create();
    expect(($this->report)([], $assistant)['top_treatments'])->toBe([['treatment' => 'Tambal', 'visit_count' => 1]]);
    $superadmin = User::factory()->create()->assignRole('superadmin')->givePermissionTo('medical-records.view');
    Role::findByName('assistant')->revokePermissionTo('medical-records.view');
    $assistant->unsetRelation('roles')->unsetRelation('permissions');
    $report = ($this->report)([], $assistant);
    expect($report['counts']['completed'])->toBe(1)->and($report['can_view_treatments'])->toBeFalse()
        ->and($report['top_treatments'])->toBe([]);
    $report = ($this->report)([], $superadmin);
    expect($report['counts']['completed'])->toBe(1)->and($report['can_view_treatments'])->toBeTrue()
        ->and($report['top_treatments'])->toBe([['treatment' => 'Tambal', 'visit_count' => 1]]);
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
    $treatments = Treatment::factory()->count(5)->create();
    foreach (range(1, 20) as $index) {
        // Selang-seling: pilihan bank dan teks bebas saja.
        $index % 2 === 0 ? ($this->makeRecord)(null, [$treatments[$index % 5]]) : ($this->makeRecord)('Tambal');
    }
    [$large, $largeQueries] = $measure();
    expect($empty['counts']['completed'])->toBe(0)->and($large['counts']['completed'])->toBe(20)
        ->and(count($largeQueries))->toBe(count($smallQueries))->toBeLessThanOrEqual(9)
        ->and(collect($largeQueries)->contains(fn (array $query): bool => str_contains(strtolower($query['query']), 'group by')))->toBeTrue()
        ->and(collect($largeQueries)->filter(fn (array $query): bool => ! str_starts_with(strtolower($query['query']), 'select')))->toBeEmpty();
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('visits', 20);
    $this->assertDatabaseCount('medical_records', 20);
});

it('D-763, D-764: contoh spesifikasi — pemeriksaan selesai 20 dan 27 menit serta satu berjalan sedetik setelah sesi 09.00–12.00 memberi rata-rata 24 menit dan 1 setelah jam praktik', function () {
    ($this->makeSession)('2036-11-10 02:00:00', 180); // 09.00–12.00 WIB
    $first = ($this->makeAppointment)('2036-11-10 02:00:00');
    $second = ($this->makeAppointment)('2036-11-10 02:00:00');
    $running = ($this->makeAppointment)('2036-11-10 02:00:00', ['status' => AppointmentStatus::InService]);
    ($this->makeTimedVisit)($first, '2036-11-10 02:10:00', '2036-11-10 02:30:00');
    ($this->makeTimedVisit)($second, '2036-11-10 03:00:00', '2036-11-10 03:27:00');
    ($this->makeTimedVisit)($running, '2036-11-10 05:00:01');
    expect(($this->report)()['practice_time'])->toBe(['average_exam_minutes' => 24, 'after_hours_exams' => 1]);
});

it('D-764: rata-rata lama pemeriksaan dibulatkan ke menit bulat dengan setengah ke atas', function (int $seconds, int $minutes) {
    $appointment = ($this->makeAppointment)('2036-11-10 02:00:00');
    ($this->makeTimedVisit)($appointment, '2036-11-10 02:10:00', CarbonImmutable::parse('2036-11-10 02:10:00', 'UTC')->addSeconds($seconds)->format('Y-m-d H:i:s'));
    $practiceTime = ($this->report)()['practice_time'];
    expect($practiceTime['average_exam_minutes'])->toBeInt()->toBe($minutes)->and($practiceTime['after_hours_exams'])->toBe(0);
})->with([
    '23 menit 29 detik turun ke 23' => [1409, 23],
    '23 menit 30 detik naik ke 24' => [1410, 24],
]);

it('D-764: tanpa pemeriksaan selesai rata-rata null; berjalan, selesai tanpa jam selesai, dan bukan completed tidak dihitung', function () {
    $none = ['average_exam_minutes' => null, 'after_hours_exams' => 0];
    expect(($this->report)()['practice_time'])->toBe($none);
    $running = ($this->makeAppointment)('2036-11-10 02:00:00', ['status' => AppointmentStatus::InService]);
    ($this->makeTimedVisit)($running, '2036-11-10 02:10:00');
    expect(($this->report)()['practice_time'])->toBe($none);
    $withoutEnd = ($this->makeAppointment)('2036-11-10 02:00:00');
    ($this->makeTimedVisit)($withoutEnd, '2036-11-10 02:20:00');
    expect(($this->report)()['practice_time'])->toBe($none);
    $cancelled = ($this->makeAppointment)('2036-11-10 02:00:00', ['status' => AppointmentStatus::Cancelled]);
    ($this->makeTimedVisit)($cancelled, '2036-11-10 02:30:00', '2036-11-10 02:50:00');
    expect(($this->report)()['practice_time'])->toBe($none);
});

it('D-763: pemeriksaan tepat pada jam selesai sesi tidak dihitung, sedetik sesudahnya dihitung, sebelumnya tidak', function () {
    // Sesi 02.00–03.00 UTC (satu jam).
    $before = ($this->makeAppointment)('2036-11-10 02:00:00');
    ($this->makeTimedVisit)($before, '2036-11-10 02:59:59', '2036-11-10 03:10:00');
    expect(($this->report)()['practice_time']['after_hours_exams'])->toBe(0);
    $equal = ($this->makeAppointment)('2036-11-10 02:00:00');
    ($this->makeTimedVisit)($equal, '2036-11-10 03:00:00', '2036-11-10 03:10:00');
    expect(($this->report)()['practice_time']['after_hours_exams'])->toBe(0);
    $after = ($this->makeAppointment)('2036-11-10 02:00:00');
    ($this->makeTimedVisit)($after, '2036-11-10 03:00:01', '2036-11-10 03:10:00');
    expect(($this->report)()['practice_time']['after_hours_exams'])->toBe(1);
});

it('D-763: dihitung per pemeriksaan — satu pasien dengan dua pemeriksaan setelah jam praktik di dua sesi dihitung dua', function () {
    $patient = Patient::factory()->create();
    $first = ($this->makeAppointment)('2036-11-10 02:00:00', ['patient_id' => $patient->id]);
    $second = ($this->makeAppointment)('2036-11-10 05:00:00', ['patient_id' => $patient->id]);
    ($this->makeTimedVisit)($first, '2036-11-10 03:30:00', '2036-11-10 03:50:00');
    ($this->makeTimedVisit)($second, '2036-11-10 06:30:00', '2036-11-10 06:50:00');
    expect(($this->report)()['practice_time']['after_hours_exams'])->toBe(2);
});

it('D-763, D-208: hanya pendaftaran yang sesinya dalam rentang zona klinik dihitung — awal inklusif, akhir eksklusif', function () {
    // Rentang 10–16 Nov 2036 WIB = 9 Nov 17.00 UTC (inklusif) sampai 16 Nov 17.00 UTC (eksklusif); tiap sesi satu jam.
    foreach ([['2036-11-09 16:59:59', 50], ['2036-11-09 17:00:00', 10], ['2036-11-16 16:59:59', 20], ['2036-11-16 17:00:00', 50]] as [$startsAt, $minutes]) {
        $appointment = ($this->makeAppointment)($startsAt);
        $startedAt = CarbonImmutable::parse($startsAt, 'UTC')->addMinutes(61);
        ($this->makeTimedVisit)($appointment, $startedAt->format('Y-m-d H:i:s'), $startedAt->addMinutes($minutes)->format('Y-m-d H:i:s'));
    }
    // Dua yang di dalam rentang: 10 dan 20 menit memberi 15; dua di luar (50 menit) tidak ikut menggeser rata-rata atau hitungan.
    expect(($this->report)()['practice_time'])->toBe(['average_exam_minutes' => 15, 'after_hours_exams' => 2]);
});

it('D-763, D-764, REPORT-03: filter dokter, cabang, status, dan sumber berlaku untuk kedua angka waktu praktik', function () {
    $other = DoctorBranch::factory()->create();
    $superadmin = User::factory()->create()->assignRole('superadmin');
    $inside = ($this->makeAppointment)('2036-11-10 02:00:00', ['source' => 'online']);
    $outside = ($this->makeAppointment)('2036-11-10 02:00:00', ['source' => 'offline'], $other);
    $running = ($this->makeAppointment)('2036-11-10 05:00:00', ['source' => 'online', 'status' => AppointmentStatus::InService]);
    ($this->makeTimedVisit)($inside, '2036-11-10 02:10:00', '2036-11-10 02:20:00');     // 10 menit, dalam jam praktik
    ($this->makeTimedVisit)($outside, '2036-11-10 03:10:00', '2036-11-10 03:40:00');    // 30 menit, setelah jam praktik
    ($this->makeTimedVisit)($running, '2036-11-10 06:30:00');                           // berjalan, setelah jam praktik
    foreach ([
        'tanpa filter' => [[], 20, 2],
        'dokter pertama' => [['doctor_id' => $this->doctor->id], 10, 1],
        'dokter lain' => [['doctor_id' => $other->doctor_id], 30, 1],
        'cabang pertama' => [['branch_id' => $this->branch->id], 10, 1],
        'cabang lain' => [['branch_id' => $other->branch_id], 30, 1],
        'sumber online' => [['source' => 'online'], 10, 1],
        'sumber offline' => [['source' => 'offline'], 30, 1],
        'status completed' => [['status' => 'completed'], 20, 1],
        'status in_service' => [['status' => 'in_service'], null, 1],
        'status cancelled' => [['status' => 'cancelled'], null, 0],
    ] as $label => [$filters, $average, $afterHours]) {
        expect(($this->report)($filters, $superadmin)['practice_time'])->toBe(['average_exam_minutes' => $average, 'after_hours_exams' => $afterHours], $label);
    }
});

it('D-763, D-764, REPORT-08: asisten hanya melihat waktu praktik dari praktik penugasan aktifnya dan pencabutan langsung berlaku', function () {
    $foreign = DoctorBranch::factory()->create();
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->create();
    ($this->makeTimedVisit)(($this->makeAppointment)('2036-11-10 02:00:00'), '2036-11-10 02:10:00', '2036-11-10 02:20:00');
    ($this->makeTimedVisit)(($this->makeAppointment)('2036-11-10 05:00:00', ['status' => AppointmentStatus::InService]), '2036-11-10 06:30:00');
    ($this->makeTimedVisit)(($this->makeAppointment)('2036-11-10 02:00:00', [], $foreign), '2036-11-10 03:30:00', '2036-11-10 04:10:00');
    $own = ['average_exam_minutes' => 10, 'after_hours_exams' => 1];
    expect(($this->report)([], $assistant)['practice_time'])->toBe($own)->and(($this->report)([], $this->staff)['practice_time'])->toBe($own);
    DoctorAssistantAssignment::query()->where('assistant_user_id', $assistant->id)->update(['status' => AssignmentStatus::Revoked]);
    expect(($this->report)([], $assistant)['practice_time'])->toBe(['average_exam_minutes' => null, 'after_hours_exams' => 0]);
});

it('D-763, D-208: data pemeriksaan setelah jam praktik tidak mengubah tujuh angka, pernah terlambat, sembilan status, dan tabel kunjungan', function () {
    $completed = ($this->makeAppointment)('2036-11-10 02:00:00');
    $running = ($this->makeAppointment)('2036-11-10 02:00:00', ['status' => AppointmentStatus::InService]);
    $late = ($this->makeAppointment)('2036-11-10 02:00:00', ['status' => AppointmentStatus::Late]);
    foreach ([$completed, $running, $late] as $appointment) {
        AppointmentEvent::factory()->for($appointment)->create(['to_status' => AppointmentStatus::Late]);
    }
    $completedVisit = ($this->makeTimedVisit)($completed, '2036-11-10 02:10:00', '2036-11-10 02:40:00');
    $runningVisit = ($this->makeTimedVisit)($running, '2036-11-10 02:20:00');
    $baseline = ($this->report)();
    expect($baseline['practice_time']['after_hours_exams'])->toBe(0);
    // Sesi satu jam berakhir 03.00 UTC: kedua kunjungan dipindah ke setelah jam praktik.
    $completedVisit->update(['started_at' => '2036-11-10 03:30:00', 'finished_at' => '2036-11-10 03:50:00']);
    $runningVisit->update(['started_at' => '2036-11-10 03:30:00']);
    $moved = ($this->report)();
    expect($moved['practice_time']['after_hours_exams'])->toBe(2)->and($moved['counts'])->toBe($baseline['counts'])
        ->and($moved['counts']['ever_late'])->toBe(3)->and($moved['status_counts'])->toBe($baseline['status_counts'])
        ->and($moved['visits_by_doctor'])->toBe($baseline['visits_by_doctor'])->and($moved['visits_by_branch'])->toBe($baseline['visits_by_branch']);
});

it('D-527, D-769, D-770: contoh spesifikasi — sesi A (20→40→30), B (15 lalu dihapus), C (30, dihapus, 10), dan D tanpa tanda memberi 3 sesi dengan rata-rata 28 menit', function () {
    $sessionA = ($this->makeAppointment)('2036-11-10 02:00:00')->session;
    $sessionB = ($this->makeAppointment)('2036-11-10 05:00:00')->session;
    $sessionC = ($this->makeAppointment)('2036-11-10 08:00:00')->session;
    ($this->makeAppointment)('2036-11-11 02:00:00'); // sesi D: tidak pernah ditandai
    ($this->makeDelay)($sessionA, SessionDelayAction::Set, null, 20);
    ($this->makeDelay)($sessionA, SessionDelayAction::Changed, 20, 40);
    ($this->makeDelay)($sessionA, SessionDelayAction::Changed, 40, 30);
    ($this->makeDelay)($sessionB, SessionDelayAction::Set, null, 15);
    ($this->makeDelay)($sessionB, SessionDelayAction::Removed, 15, null);
    ($this->makeDelay)($sessionC, SessionDelayAction::Set, null, 30);
    ($this->makeDelay)($sessionC, SessionDelayAction::Removed, 30, null);
    ($this->makeDelay)($sessionC, SessionDelayAction::Set, null, 10);
    // Angka terbesar per sesi: A 40, B 15, C 30 → (40+15+30)/3 = 28,33 → "28 menit".
    expect(($this->report)()['session_delays'])->toBe(['marked_sessions' => 3, 'average_minutes' => 28]);
});

it('D-770: rata-rata jadwal mundur dibulatkan ke menit bulat dengan setengah ke atas', function (array $minutes, int $expected) {
    foreach ($minutes as $index => $value) {
        ($this->makeMarkedSession)(CarbonImmutable::parse('2036-11-10 02:00:00', 'UTC')->addHours(3 * $index)->format('Y-m-d H:i:s'), $value);
    }
    $delays = ($this->report)()['session_delays'];
    expect($delays['average_minutes'])->toBeInt()->toBe($expected)->and($delays['marked_sessions'])->toBe(count($minutes));
})->with([
    '22,5 naik ke 23' => [[20, 25], 23],
    '22,33 turun ke 22' => [[20, 20, 27], 22],
]);

it('D-527, D-770: tanpa sesi bertanda angkanya 0 dan null; riwayat sesi di luar rentang tidak ikut', function () {
    expect(($this->report)()['session_delays'])->toBe(['marked_sessions' => 0, 'average_minutes' => null]);
    ($this->makeMarkedSession)('2036-11-09 16:59:59', 45);
    ($this->makeMarkedSession)('2036-11-16 17:00:00', 45);
    ($this->makeAppointment)('2036-11-10 02:00:00'); // sesi di dalam rentang tetapi tanpa tanda
    expect(($this->report)()['session_delays'])->toBe(['marked_sessions' => 0, 'average_minutes' => null]);
});

it('D-769, D-208: rentang memakai tanggal sesi (awal inklusif, akhir eksklusif), bukan waktu tanda dibuat', function () {
    // Rentang 10–16 Nov 2036 WIB = 9 Nov 17.00 UTC (inklusif) sampai 16 Nov 17.00 UTC (eksklusif).
    foreach ([['2036-11-09 16:59:59', 50], ['2036-11-09 17:00:00', 10], ['2036-11-16 16:59:59', 20], ['2036-11-16 17:00:00', 50]] as [$startsAt, $minutes]) {
        $session = ($this->makeMarkedSession)($startsAt, $minutes);
        // Waktu tanda dicatat jauh di luar rentang untuk sesi dalam rentang, dan di dalam rentang untuk sesi di luar: tidak menentukan apa pun.
        $session->delayHistories()->update(['created_at' => in_array($minutes, [10, 20], true) ? '2036-12-25 00:00:00' : '2036-11-12 00:00:00']);
    }
    expect(($this->report)()['session_delays'])->toBe(['marked_sessions' => 2, 'average_minutes' => 15]);
});

it('D-769: satu sesi dengan lima pendaftaran dihitung sekali dan tidak membobot rata-rata', function () {
    $busy = ($this->makeMarkedSession)('2036-11-10 02:00:00', 40);
    foreach (range(1, 4) as $unused) {
        ($this->makeAppointment)('2036-11-10 02:00:00');
    }
    ($this->makeMarkedSession)('2036-11-10 05:00:00', 10);
    expect($busy->appointments()->count())->toBe(5)
        ->and(($this->report)()['session_delays'])->toBe(['marked_sessions' => 2, 'average_minutes' => 25]);
});

it('D-769: sesi yang ditandai lalu dibatalkan tetap dihitung', function () {
    $session = ($this->makeMarkedSession)('2036-11-10 02:00:00', 30, null, ['status' => AppointmentStatus::Cancelled]);
    $session->update(['state' => SessionState::Cancelled]);
    expect(($this->report)()['session_delays'])->toBe(['marked_sessions' => 1, 'average_minutes' => 30]);
});

it('D-769, REPORT-03: filter dokter, cabang, status, dan sumber berlaku; sesi bertanda yang hanya berisi pendaftaran online tidak dihitung pada filter Walk-in', function () {
    $other = DoctorBranch::factory()->create();
    $superadmin = User::factory()->create()->assignRole('superadmin');
    ($this->makeMarkedSession)('2036-11-10 02:00:00', 30, null, ['source' => 'online']);
    ($this->makeMarkedSession)('2036-11-10 02:00:00', 10, $other, ['source' => 'offline', 'status' => AppointmentStatus::Cancelled]);
    // D-769: sesi tanpa pendaftaran apa pun tidak pernah masuk angka, sebab filter dan lingkup mengikuti pendaftaran sesi itu.
    $empty = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'starts_at' => '2036-11-10 08:00:00', 'ends_at' => '2036-11-10 09:00:00']);
    ($this->makeDelay)($empty, SessionDelayAction::Set, null, 90);
    foreach ([
        'tanpa filter' => [[], 2, 20],
        'dokter pertama' => [['doctor_id' => $this->doctor->id], 1, 30],
        'dokter lain' => [['doctor_id' => $other->doctor_id], 1, 10],
        'cabang pertama' => [['branch_id' => $this->branch->id], 1, 30],
        'cabang lain' => [['branch_id' => $other->branch_id], 1, 10],
        'sumber online' => [['source' => 'online'], 1, 30],
        'sumber offline (Walk-in)' => [['source' => 'offline'], 1, 10],
        'status completed' => [['status' => 'completed'], 1, 30],
        'status cancelled' => [['status' => 'cancelled'], 1, 10],
        'status in_service' => [['status' => 'in_service'], 0, null],
    ] as $label => [$filters, $marked, $average]) {
        expect(($this->report)($filters, $superadmin)['session_delays'])->toBe(['marked_sessions' => $marked, 'average_minutes' => $average], $label);
    }
});

it('D-527, D-769: tanda yang salah dan cepat dikoreksi (60 lalu 10) tetap dihitung 60; sesi yang dipindah hari mengikuti tanggal barunya', function () {
    $session = ($this->makeMarkedSession)('2036-11-10 02:00:00', 60);
    ($this->makeDelay)($session, SessionDelayAction::Changed, 60, 10);
    expect(($this->report)()['session_delays'])->toBe(['marked_sessions' => 1, 'average_minutes' => 60]);
    // Sesi dipindah ke 20 Nov (di luar rentang laporan 10–16 Nov): laporan rentang lama tidak lagi memuatnya, rentang baru memuatnya.
    $session->update(['starts_at' => '2036-11-20 02:00:00', 'ends_at' => '2036-11-20 03:00:00']);
    $none = ['marked_sessions' => 0, 'average_minutes' => null];
    expect(($this->report)()['session_delays'])->toBe($none)
        ->and(($this->report)(['date_from' => '2036-11-17', 'date_to' => '2036-11-23'])['session_delays'])->toBe(['marked_sessions' => 1, 'average_minutes' => 60]);
});

it('D-769, REPORT-08: asisten hanya melihat tanda dari penugasan aktifnya (pencabutan langsung berlaku) dan Admin hanya cabangnya', function () {
    $foreign = DoctorBranch::factory()->create();
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->create();
    $adminOwn = User::factory()->withCurrentConsent()->adminOf($this->branch)->create();
    $adminForeign = User::factory()->withCurrentConsent()->adminOf($foreign->branch)->create();
    ($this->makeMarkedSession)('2036-11-10 02:00:00', 30);
    ($this->makeMarkedSession)('2036-11-10 02:00:00', 90, $foreign);
    $own = ['marked_sessions' => 1, 'average_minutes' => 30];
    expect(($this->report)([], $assistant)['session_delays'])->toBe($own)->and(($this->report)([], $this->staff)['session_delays'])->toBe($own)
        ->and(($this->report)([], $adminOwn)['session_delays'])->toBe($own)
        ->and(($this->report)([], $adminForeign)['session_delays'])->toBe(['marked_sessions' => 1, 'average_minutes' => 90]);
    DoctorAssistantAssignment::query()->where('assistant_user_id', $assistant->id)->update(['status' => AssignmentStatus::Revoked]);
    expect(($this->report)([], $assistant)['session_delays'])->toBe(['marked_sessions' => 0, 'average_minutes' => null]);
});

it('D-769, D-208: riwayat jadwal mundur tidak mengubah angka pendaftaran, pernah terlambat, sembilan status, waktu praktik, dan tabel kunjungan', function () {
    $completed = ($this->makeAppointment)('2036-11-10 02:00:00');
    $late = ($this->makeAppointment)('2036-11-10 05:00:00', ['status' => AppointmentStatus::Late]);
    AppointmentEvent::factory()->for($late)->create(['to_status' => AppointmentStatus::Late]);
    ($this->makeTimedVisit)($completed, '2036-11-10 02:10:00', '2036-11-10 02:30:00');
    $baseline = ($this->report)();
    expect($baseline['session_delays'])->toBe(['marked_sessions' => 0, 'average_minutes' => null]);
    ($this->makeDelay)($completed->session, SessionDelayAction::Set, null, 40);
    ($this->makeDelay)($late->session, SessionDelayAction::Set, null, 20);
    $marked = ($this->report)();
    expect($marked['session_delays'])->toBe(['marked_sessions' => 2, 'average_minutes' => 30])
        ->and($marked['counts'])->toBe($baseline['counts'])->and($marked['practice_time'])->toBe($baseline['practice_time'])
        ->and($marked['status_counts'])->toBe($baseline['status_counts'])
        ->and($marked['visits_by_doctor'])->toBe($baseline['visits_by_doctor'])->and($marked['visits_by_branch'])->toBe($baseline['visits_by_branch']);
});

it('D-770: kontrak hasil hanya bertambah satu kunci, session_delays, tepat sesudah practice_time; isinya dua bilangan dan tanpa alasan, catatan, atau pelaku', function () {
    ($this->makeMarkedSession)('2036-11-10 02:00:00', 25)->delayHistories()->update(['note' => 'Dokter terjebak macet']);
    $report = ($this->report)();
    $previous = ['filters', 'timezone', 'counts', 'practice_time', 'status_counts', 'visits_by_doctor', 'visits_by_branch', 'top_treatments', 'free_text_treatment_visits', 'can_view_treatments'];
    $keys = array_keys($report);
    expect(array_values(array_diff($keys, $previous)))->toBe(['session_delays'])
        ->and(array_search('session_delays', $keys, true))->toBe(array_search('practice_time', $keys, true) + 1)
        ->and(array_keys($report['session_delays']))->toBe(['marked_sessions', 'average_minutes'])
        ->and($report['session_delays']['marked_sessions'])->toBeInt()->and($report['session_delays']['average_minutes'])->toBeInt()
        ->and(json_encode($report))->not->toContain('Dokter terjebak macet')->not->toContain('actor_user_id')->not->toContain('"note"')->not->toContain('"reason"');
});
