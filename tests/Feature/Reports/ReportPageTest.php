<?php

use App\Enums\AppointmentStatus;
use App\Enums\SessionDelayAction;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordTreatment;
use App\Models\Patient;
use App\Models\SessionDelayHistory;
use App\Models\Treatment;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    // 2036-11-10 adalah Senin; 01:00 UTC = 08:00 zona klinik.
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:00:00', 'UTC'));
    $this->withoutVite();
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->doctor->update(['display_name' => 'drg. Rina']);
    $this->branch = Branch::factory()->create(['name' => 'Cabang B']);
    $this->practice = DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->foreign = DoctorBranch::factory()->create();
    $this->assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create()->assignRole('assistant');
    $this->superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->visit = function (string $startsAt, ?DoctorBranch $practice = null, array $record = [], array $appointment = [], array $choices = []): Visit {
        $practice ??= $this->practice;
        $session = AppointmentSession::factory()->create(['doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id,
            'starts_at' => $startsAt, 'ends_at' => CarbonImmutable::parse($startsAt, 'UTC')->addHour()]);
        $appointment = Appointment::factory()->registered()->for($session, 'session')
            ->create(['status' => AppointmentStatus::Completed, 'queue_number' => 1, ...$appointment]);
        $visit = Visit::factory()->for($appointment)->create(['started_at' => now()->subHour(), 'finished_at' => now()]);
        $medicalRecord = MedicalRecord::factory()->for($visit)->create($record);
        // D-1031: `$choices` = nama tindakan bank yang dipilih pada rekam medis.
        foreach ($choices as $name) {
            MedicalRecordTreatment::factory()->create(['medical_record_id' => $medicalRecord->id,
                'treatment_id' => Treatment::factory()->create(['name' => $name])->id]);
        }

        return $visit;
    };
});

it('REPORT-08, TC-36: tamu ke login, pasien dan izin reports.view dicabut 403, petugas berizin 200', function () {
    $this->get(route('staff.reports.index'))->assertRedirect(route('login'));
    $patient = User::factory()->withCurrentConsent()->create()->assignRole('patient');
    $this->actingAs($patient)->get(route('staff.reports.index'))->assertForbidden();
    foreach ([$this->staff, $this->assistant, $this->superadmin] as $actor) {
        $this->actingAs($actor)->get(route('staff.reports.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('staff/reports/index', false));
    }
});

it('REPORT-10, D-211, D-212: menu Ekspor mengikuti izin — reports.export tercantum di auth.user.permissions bila dimiliki dan tidak bila dicabut, halaman tetap 200', function () {
    $with = $this->actingAs($this->staff)->get(route('staff.reports.index'))->assertOk()->inertiaProps();
    expect($with['auth']['user']['permissions'])->toContain('reports.view', 'reports.export');

    Role::findByName('doctor')->revokePermissionTo('reports.export');
    $without = $this->actingAs($this->staff->fresh())->get(route('staff.reports.index'))->assertOk()->inertiaProps();
    expect($without['auth']['user']['permissions'])->toContain('reports.view')->not->toContain('reports.export');
});

it('REPORT-08, D-208: izin reports.view wajib termasuk Superadmin dan role tanpa izin lain tidak menggantikannya', function (string $role) {
    $actor = ['doctor' => $this->staff, 'assistant' => $this->assistant, 'superadmin' => $this->superadmin][$role];
    Role::findByName($role)->revokePermissionTo('reports.view');
    $this->actingAs($actor)->get(route('staff.reports.index'))->assertForbidden();
    $this->getJson(route('staff.reports.index', ['status' => 'bukan-status']))->assertForbidden();
})->with(['doctor', 'assistant', 'superadmin']);

it('REPORT-02, D-208: tanpa query periode bawaan Minggu ini Senin sampai Minggu menurut tanggal zona klinik', function () {
    $this->actingAs($this->staff)->get(route('staff.reports.index'))->assertInertia(fn (Assert $page) => $page
        ->where('filters', ['period' => 'week', 'date_from' => '2036-11-10', 'date_to' => '2036-11-16',
            'branch_id' => null, 'doctor_id' => null, 'status' => null, 'source' => null]));
    // Minggu 16 Nov 17:30 UTC = Senin 17 Nov 00:30 zona klinik, bukan UTC.
    $this->travelTo(CarbonImmutable::parse('2036-11-16 17:30:00', 'UTC'));
    $this->get(route('staff.reports.index'))->assertInertia(fn (Assert $page) => $page
        ->where('filters.date_from', '2036-11-17')->where('filters.date_to', '2036-11-23'));
});

it('REPORT-02, D-208: period saja memberi hari ini, minggu ini atau bulan ini dan rentang manual dipakai persis', function () {
    $expected = ['day' => ['2036-11-10', '2036-11-10'], 'week' => ['2036-11-10', '2036-11-16'], 'month' => ['2036-11-01', '2036-11-30']];
    foreach ($expected as $period => [$from, $to]) {
        $this->actingAs($this->staff)->get(route('staff.reports.index', ['period' => $period]))->assertInertia(fn (Assert $page) => $page
            ->where('filters.period', $period)->where('filters.date_from', $from)->where('filters.date_to', $to));
    }
    // Rentang manual tidak diperluas oleh period; period hanya di-echo.
    $this->get(route('staff.reports.index', ['period' => 'month', 'date_from' => '2036-11-12', 'date_to' => '2036-11-14']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.period', 'month')->where('filters.date_from', '2036-11-12')->where('filters.date_to', '2036-11-14'));
    $this->get(route('staff.reports.index', ['date_from' => '2036-11-12', 'date_to' => '2036-11-14']))
        ->assertInertia(fn (Assert $page) => $page->where('filters.period', 'week')->where('filters.date_from', '2036-11-12'));
});

it('REPORT-03, D-208: rentang 366 hari kalender inklusif diterima', function () {
    $this->actingAs($this->staff)->get(route('staff.reports.index', ['date_from' => '2036-01-01', 'date_to' => '2036-12-31']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('filters.date_to', '2036-12-31'));
    $this->get(route('staff.reports.index', ['date_from' => '2036-11-10', 'date_to' => '2036-11-10']))->assertOk();
});

it('REPORT-03, D-208: validasi tanggal, period, enum, ID dan batas 366 hari memberi 422 pada key query', function (array $query, string $key) {
    $this->actingAs($this->staff)->getJson(route('staff.reports.index', $query))->assertUnprocessable()->assertJsonValidationErrors($key);
})->with([
    'tanggal tidak ada' => [['date_from' => '2036-02-30', 'date_to' => '2036-03-01'], 'date_from'],
    'format tanggal akhir' => [['date_from' => '2036-11-01', 'date_to' => '10-11-2036'], 'date_to'],
    'tanggal mulai tanpa akhir' => [['date_from' => '2036-11-01'], 'date_to'],
    'tanggal akhir tanpa mulai' => [['date_to' => '2036-11-01'], 'date_from'],
    'akhir sebelum mulai' => [['date_from' => '2036-11-10', 'date_to' => '2036-11-09'], 'date_to'],
    '367 hari' => [['date_from' => '2036-01-01', 'date_to' => '2037-01-01'], 'date_to'],
    'period asing' => [['period' => 'year'], 'period'],
    'status asing' => [['status' => 'bukan-status'], 'status'],
    'source asing' => [['source' => 'telepon'], 'source'],
    'dokter bukan angka' => [['doctor_id' => 'abc'], 'doctor_id'],
    'cabang bukan angka' => [['branch_id' => 'abc'], 'branch_id'],
]);

it('REPORT-03, D-209, D-295: rentang 367 hari memberi pesan Indonesia pada date_to dengan batas tanggal mulai + 365 hari', function () {
    $this->actingAs($this->staff)->getJson(route('staff.reports.index', ['date_from' => '2036-01-01', 'date_to' => '2037-01-02']))
        ->assertUnprocessable()
        ->assertJsonPath('errors.date_to.0', 'Tanggal akhir harus berupa tanggal sebelum atau sama dengan 2036-12-31.');
});

it('REPORT-08, D-208: filter dokter atau cabang di luar scope, hilang atau silang memberi 404 tanpa mengungkap data', function (string $actorKey) {
    $actor = ['doctor' => $this->staff, 'assistant' => $this->assistant][$actorKey];
    $this->actingAs($actor);
    foreach ([['doctor_id' => $this->foreign->doctor_id], ['branch_id' => $this->foreign->branch_id], ['doctor_id' => 999999], ['branch_id' => 999999],
        ['doctor_id' => $this->doctor->id, 'branch_id' => $this->foreign->branch_id]] as $query) {
        $this->getJson(route('staff.reports.index', $query))->assertNotFound();
    }
    // Validasi format (422) lebih dulu daripada pemeriksaan scope (404).
    $this->getJson(route('staff.reports.index', ['doctor_id' => $this->foreign->doctor_id, 'status' => 'bukan-status']))->assertUnprocessable();
    $this->get(route('staff.reports.index', ['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('filters.doctor_id', $this->doctor->id)->where('filters.branch_id', $this->branch->id));
})->with(['doctor', 'assistant']);

it('REPORT-08, D-208: Superadmin hanya 404 untuk ID yang tidak ada dan boleh memfilter praktik nonaktif', function () {
    $this->foreign->update(['is_active' => false]);
    $this->actingAs($this->superadmin)->getJson(route('staff.reports.index', ['doctor_id' => 999999]))->assertNotFound();
    $this->getJson(route('staff.reports.index', ['branch_id' => 999999]))->assertNotFound();
    $this->get(route('staff.reports.index', ['doctor_id' => $this->foreign->doctor_id, 'branch_id' => $this->foreign->branch_id]))->assertOk();
});

it('REPORT-01..03, DL-32, D-208: kontrak props persis filters, report dan options tanpa prop can', function () {
    $props = $this->actingAs($this->staff)->get(route('staff.reports.index'))->assertInertia(fn (Assert $page) => $page
        ->component('staff/reports/index', false)
        ->where('report.timezone', 'Asia/Jakarta')
        ->where('report.counts', ['registered' => 0, 'completed' => 0, 'cancelled' => 0, 'ever_late' => 0,
            'no_show' => 0, 'new_patients' => 0, 'returning_patients' => 0])
        ->where('report.practice_time', ['average_exam_minutes' => null, 'after_hours_exams' => 0])
        ->where('report.session_delays', ['marked_sessions' => 0, 'average_minutes' => null])
        ->where('report.visits_by_doctor', [])->where('report.visits_by_branch', [])
        ->where('report.top_treatments', [])->where('report.free_text_treatment_visits', 0)->where('report.can_view_treatments', true)
        ->missing('can')->missing('report.filters'))->inertiaProps();
    expect(array_keys($props['filters']))->toBe(['period', 'date_from', 'date_to', 'branch_id', 'doctor_id', 'status', 'source'])
        ->and(array_keys($props['report']))->toBe(['timezone', 'counts', 'practice_time', 'session_delays', 'status_counts', 'visits_by_doctor', 'visits_by_branch', 'top_treatments', 'free_text_treatment_visits', 'can_view_treatments'])
        ->and(array_keys($props['options']))->toBe(['branches', 'doctors', 'statuses', 'sources'])
        ->and(array_keys($props['report']['status_counts']))->toBe(array_column(AppointmentStatus::cases(), 'value'))
        ->and($props['report']['status_counts']['no_show'])->toBe(['label' => 'Tidak Hadir', 'count' => 0])
        ->and($props['options']['statuses'])->toHaveCount(9)
        ->and($props['options']['statuses'][0])->toBe(['value' => 'pending_approval', 'label' => 'Menunggu Persetujuan'])
        ->and($props['options']['sources'])->toBe([['value' => 'online', 'label' => 'Online'], ['value' => 'offline', 'label' => 'Langsung (petugas)']]);
});

it('REPORT-04/05/07, DL-32: angka dan tindakan dari Action lewat Resource whitelist tanpa identitas atau catatan klinis', function () {
    $patient = Patient::factory()->create(['name' => 'Pasien Rahasia Satu']);
    ($this->visit)('2036-11-10 02:00:00', null, ['treatment' => 'Tulisan Tindakan Rahasia', 'diagnosis' => 'Diagnosis Rahasia', 'internal_note' => 'Catatan Internal Rahasia'],
        ['patient_id' => $patient->id, 'source' => 'offline'], ['Tambal']);
    $response = $this->actingAs($this->staff)->get(route('staff.reports.index'));
    $response->assertInertia(fn (Assert $page) => $page
        ->where('report.counts.completed', 1)->where('report.counts.registered', 1)->where('report.counts.new_patients', 1)
        ->where('report.practice_time', ['average_exam_minutes' => 60, 'after_hours_exams' => 0])
        ->where('report.session_delays', ['marked_sessions' => 0, 'average_minutes' => null])
        ->where('report.visits_by_doctor', [['doctor_id' => $this->doctor->id, 'doctor_name' => 'drg. Rina', 'visit_count' => 1]])
        ->where('report.visits_by_branch', [['branch_id' => $this->branch->id, 'branch_name' => 'Cabang B', 'visit_count' => 1]])
        ->where('report.top_treatments', [['treatment' => 'Tambal', 'visit_count' => 1]]));
    $json = json_encode($response->inertiaProps());
    foreach (['Pasien Rahasia Satu', $patient->phone, 'Tulisan Tindakan Rahasia', 'Diagnosis Rahasia', 'Catatan Internal Rahasia', 'internal_note'] as $secret) {
        expect($json)->not->toContain($secret);
    }
    // Filter query diteruskan ke Action: sumber lain tidak menemukan apa pun.
    $this->get(route('staff.reports.index', ['source' => 'online', 'status' => 'completed']))->assertInertia(fn (Assert $page) => $page
        ->where('filters.source', 'online')->where('filters.status', 'completed')->where('report.counts.completed', 0));
    $this->get(route('staff.reports.index', ['source' => 'offline', 'status' => 'completed']))
        ->assertInertia(fn (Assert $page) => $page->where('report.counts.completed', 1));
});

it('REPORT-07/08, D-208 USER: Superadmin menerima angka operasional beserta tindakan; tanpa medical-records.view tanpa tindakan', function () {
    ($this->visit)('2036-11-10 02:00:00', null, [], [], ['Tambal']);
    $this->actingAs($this->superadmin)->get(route('staff.reports.index'))->assertInertia(fn (Assert $page) => $page
        ->where('report.counts.completed', 1)->where('report.can_view_treatments', true)
        ->where('report.top_treatments', [['treatment' => 'Tambal', 'visit_count' => 1]]));

    Role::findByName('superadmin', 'web')->revokePermissionTo('medical-records.view');
    $this->actingAs($this->superadmin->fresh())->get(route('staff.reports.index'))->assertInertia(fn (Assert $page) => $page
        ->where('report.counts.completed', 1)->where('report.can_view_treatments', false)->where('report.top_treatments', []));
});

it('REPORT-07, D-1031: kunjungan yang hanya berisi teks bebas dikirim sebagai satu angka tanpa isinya', function () {
    ($this->visit)('2036-11-10 02:00:00', null, ['treatment' => 'Cabut gigi susu rahasia']);
    ($this->visit)('2036-11-10 03:00:00', null, ['treatment' => 'Komposit rahasia'], [], ['Tambal gigi']);
    ($this->visit)('2036-11-10 04:00:00');
    $response = $this->actingAs($this->staff)->get(route('staff.reports.index'))->assertInertia(fn (Assert $page) => $page
        ->where('report.counts.completed', 3)
        ->where('report.top_treatments', [['treatment' => 'Tambal gigi', 'visit_count' => 1]])
        ->where('report.free_text_treatment_visits', 1));
    $json = json_encode($response->inertiaProps());
    foreach (['Cabut gigi susu rahasia', 'Komposit rahasia'] as $note) {
        expect($json)->not->toContain($note);
    }
});

it('REPORT-08, D-208: pilihan dokter dan cabang hanya dalam scope, Superadmin melihat semuanya', function () {
    $second = DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => Branch::factory()->create(['name' => 'Cabang A'])->id]);
    foreach ([$this->staff, $this->assistant] as $actor) {
        $this->actingAs($actor)->get(route('staff.reports.index'))->assertInertia(fn (Assert $page) => $page
            ->where('options.doctors', [['id' => $this->doctor->id, 'display_name' => 'drg. Rina']])
            ->where('options.branches', $actor->is($this->staff)
                ? [['id' => $second->branch_id, 'name' => 'Cabang A'], ['id' => $this->branch->id, 'name' => 'Cabang B']]
                : [['id' => $this->branch->id, 'name' => 'Cabang B']]));
    }
    $this->actingAs($this->superadmin)->get(route('staff.reports.index'))->assertInertia(fn (Assert $page) => $page
        ->where('options.doctors', Doctor::query()->orderBy('display_name')->orderBy('id')->get()
            ->map(fn (Doctor $doctor): array => ['id' => $doctor->id, 'display_name' => $doctor->display_name])->all())
        ->has('options.branches', Branch::query()->count()));
});

it('D-763, D-764: waktu praktik sampai ke props sebagai bilangan bulat — rata-rata menit dan jumlah pemeriksaan setelah jam praktik', function () {
    // Sesi 02.00–03.00 UTC; pemeriksaan 24 menit dimulai 03.30 UTC, yakni setelah jam praktik.
    ($this->visit)('2036-11-10 02:00:00')->update(['started_at' => '2036-11-10 03:30:00', 'finished_at' => '2036-11-10 03:54:00']);
    $this->actingAs($this->staff)->get(route('staff.reports.index'))->assertInertia(fn (Assert $page) => $page
        ->where('report.practice_time', ['average_exam_minutes' => 24, 'after_hours_exams' => 1]));
    $this->actingAs($this->assistant)->get(route('staff.reports.index', ['status' => 'cancelled']))->assertInertia(fn (Assert $page) => $page
        ->where('report.practice_time', ['average_exam_minutes' => null, 'after_hours_exams' => 0]));
});

it('D-527, D-770: sesi jadwal mundur sampai ke props sebagai dua bilangan bulat; alasan, catatan, dan pelaku tanda tidak ikut', function () {
    $visit = ($this->visit)('2036-11-10 02:00:00');
    $second = ($this->visit)('2036-11-10 05:00:00');
    SessionDelayHistory::factory()->create(['appointment_session_id' => $visit->appointment->appointment_session_id, 'action' => SessionDelayAction::Set,
        'new_minutes' => 40, 'note' => 'Catatan Tanda Rahasia', 'actor_user_id' => $this->assistant->id]);
    SessionDelayHistory::factory()->create(['appointment_session_id' => $second->appointment->appointment_session_id, 'action' => SessionDelayAction::Set,
        'new_minutes' => 15, 'note' => 'Catatan Tanda Dua']);
    $response = $this->actingAs($this->staff)->get(route('staff.reports.index'));
    $response->assertInertia(fn (Assert $page) => $page
        ->where('report.session_delays', ['marked_sessions' => 2, 'average_minutes' => 28]));
    $json = json_encode($response->inertiaProps());
    foreach (['Catatan Tanda Rahasia', 'Catatan Tanda Dua', 'doctor_late', 'actor_user_id', 'applied_to_following_sessions'] as $secret) {
        expect($json)->not->toContain($secret);
    }
    $this->actingAs($this->assistant)->get(route('staff.reports.index', ['status' => 'cancelled']))->assertInertia(fn (Assert $page) => $page
        ->where('report.session_delays', ['marked_sessions' => 0, 'average_minutes' => null]));
});
