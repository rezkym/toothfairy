<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\PracticeSchedule;
use App\Models\ScheduleException;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Area kerja harian Admin cabang (MT-T10.3-01). Harapan dari D-242 butir 2 dan D-244 butir 3–4: per area halaman, Admin cabangnya
| boleh dan hanya melihat data cabangnya (data dua cabang), Admin cabang lain mendapat 404 atau kosong, Admin tanpa cabang 403
| (gerbang). Pencarian identitas pasien walk-in tetap seluruh klinik (D-128). Lingkup inti dan IDOR dasar: AdminBranchScopeTest
| dan IdorTest (MT-T10.1-03); halaman klinis tetap tertutup.
*/

beforeEach(function () {
    // Jam beku di siang hari WIB: sesi berjalan (now() ± 15 menit) dan filter hari zona klinik tidak menyeberang tengah malam (catatan G2-cabang, 16 Des 00.06 WIB).
    // Tahunnya 2030, bukan dekat 2036-11-10: batas bulan pemesanan (`booking_horizon_months`) 12, dan jadwal rutin Senin baru akan menerbitkan sesi yang beririsan dengan sesi manual 2036-11-10. Sesi manual yang dibuat lewat formulir memakai 2030-11-12 (Selasa): masih di dalam 12 bulan sejak 2030-06-12 (D-678) dan bukan hari jadwal rutin Senin.
    $this->travelTo(CarbonImmutable::parse('2030-06-12 03:00:00', 'UTC'));
    $this->branchA = Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Alpha']);
    $this->branchB = Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Beta']);
    $this->doctorA = Doctor::factory()->create(['display_name' => 'drg. Alpha']);
    $this->doctorB = Doctor::factory()->create(['display_name' => 'drg. Beta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctorA->id, 'branch_id' => $this->branchA->id]);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctorB->id, 'branch_id' => $this->branchB->id]);
    $running = ['starts_at' => now('UTC')->subMinutes(15), 'ends_at' => now('UTC')->addMinutes(15)];
    $this->sessionA = AppointmentSession::factory()->create(['doctor_id' => $this->doctorA->id, 'branch_id' => $this->branchA->id, ...$running]);
    $this->sessionB = AppointmentSession::factory()->create(['doctor_id' => $this->doctorB->id, 'branch_id' => $this->branchB->id, ...$running]);
    $this->adminA = User::factory()->withCurrentConsent()->adminOf($this->branchA)->create();
    $this->adminB = User::factory()->withCurrentConsent()->adminOf($this->branchB)->create();
    $this->adminNone = User::factory()->withCurrentConsent()->adminOf()->create();
    $this->patientNumber = 0; // nama pasien tetap dan berurutan: pasien ini masuk lingkup daftar yang dicari, jadi nama acak bisa memuat kata cari [D-548]
    $this->appointment = fn (AppointmentSession $session, string $state = 'registered', array $attributes = []): Appointment => Appointment::factory()
        ->{$state}()->for(Patient::factory()->state(['name' => 'Pasien '.++$this->patientNumber]))
        ->create(['appointment_session_id' => $session->id, ...$attributes]);
});

// ---------------------------------------------------------------- dashboard staf

it('D-242 (2), D-244: dashboard staf — Admin cabangnya hanya melihat sesi dan dokter cabangnya; tanpa cabang 403', function () {
    $this->actingAs($this->adminA)->get(route('staff.dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('todaySessions', 1)->where('todaySessions.0.id', $this->sessionA->id)->has('handledDoctors', 1));
    $this->actingAs($this->adminB)->get(route('staff.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('todaySessions.0.id', $this->sessionB->id));
    $this->actingAs($this->adminNone)->get(route('staff.dashboard'))->assertForbidden();
});

// ---------------------------------------------------------------- persetujuan

it('D-242 (2): persetujuan — daftar, pilihan dokter, dan filter hanya cabang Admin; filter cabang lain 404; tanpa cabang 403', function () {
    $inA = ($this->appointment)($this->sessionA, 'pendingApproval');
    ($this->appointment)($this->sessionB, 'pendingApproval');

    $this->actingAs($this->adminA)->get(route('staff.approvals.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('approvals.data', 1)->where('approvals.data.0.id', $inA->id)
        ->has('doctors', 1)->where('doctors.0.id', $this->doctorA->id));
    $this->get(route('staff.approvals.index', ['doctor_id' => $this->doctorA->id, 'branch_id' => $this->branchA->id]))->assertOk();
    $this->get(route('staff.approvals.index', ['doctor_id' => $this->doctorB->id]))->assertNotFound();
    $this->get(route('staff.approvals.index', ['branch_id' => $this->branchB->id]))->assertNotFound();
    $this->actingAs($this->adminNone)->get(route('staff.approvals.index'))->assertForbidden();
});

it('D-242 (2): setujui dan tolak pendaftaran cabang Admin berhasil; pendaftaran cabang lain 404', function () {
    $own = ($this->appointment)($this->sessionA, 'pendingApproval');
    $foreign = ($this->appointment)($this->sessionB, 'pendingApproval');

    $this->actingAs($this->adminA)->post(route('staff.appointments.approve', $own), ['whatsapp_send' => false])->assertSessionHasNoErrors()->assertRedirect();
    $this->post(route('staff.appointments.approve', $foreign))->assertNotFound();

    expect($own->refresh()->status)->toBe(AppointmentStatus::Registered)->and($foreign->refresh()->status)->toBe(AppointmentStatus::PendingApproval);
});

// ---------------------------------------------------------------- detail, batal, ubah jadwal

it('D-242 (2): detail, batal, dan ubah jadwal pendaftaran cabang Admin; cabang lain 404; tanpa cabang 403', function () {
    $own = ($this->appointment)($this->sessionA);
    $foreign = ($this->appointment)($this->sessionB);
    $target = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctorA->id, 'branch_id' => $this->branchA->id,
        'starts_at' => now('UTC')->addDays(3)->setTime(8, 0), 'ends_at' => now('UTC')->addDays(3)->setTime(9, 0),
    ]);

    $this->actingAs($this->adminA)->get(route('staff.appointments.show', $own))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('appointment.id', $own->id));
    $this->get(route('staff.appointments.show', $foreign))->assertNotFound();
    $this->post(route('staff.appointments.reschedule', $own), ['appointment_session_id' => $target->id, 'reason' => 'Alasan uji', 'whatsapp_send' => false])->assertSessionHasNoErrors();
    $replacement = Appointment::query()->where('rescheduled_from_appointment_id', $own->id)->first();
    expect($replacement?->appointment_session_id)->toBe($target->id);
    $this->post(route('staff.appointments.cancel', $replacement), ['cancellation_reason' => 'Pasien berhalangan', 'whatsapp_send' => false])->assertSessionHasNoErrors();
    expect($replacement->refresh()->status)->toBe(AppointmentStatus::Cancelled);
    $this->actingAs($this->adminNone)->get(route('staff.appointments.show', $own))->assertForbidden();
});

// ---------------------------------------------------------------- walk-in

it('D-128, D-242 (2): walk-in — pencarian identitas pasien tetap seluruh klinik, pilihan cabang/dokter hanya cabang Admin; tanpa cabang 403', function () {
    $patientInB = ($this->appointment)($this->sessionB)->patient;
    $patientInB->update(['name' => 'Siti Klinik Lintas']);

    $this->actingAs($this->adminA)->get(route('staff.walk-in.create'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('branches', 1)->where('branches.0.id', $this->branchA->id)->has('doctors', 1)->where('doctors.0.id', $this->doctorA->id));
    $this->getJson('/staff/walk-in/patients?q=Siti')->assertOk()->assertJsonFragment(['name' => 'Siti Klinik Lintas']);
    $this->get(route('staff.walk-in.create', ['branch_id' => $this->branchB->id]))->assertNotFound();
    $this->postJson(route('staff.walk-in.store'), [
        'patient_mode' => 'existing', 'patient_id' => $patientInB->id, 'appointment_session_id' => $this->sessionB->id, 'identity_verified' => true,
    ])->assertNotFound();
    $this->actingAs($this->adminNone)->get(route('staff.walk-in.create'))->assertForbidden();
    $this->getJson('/staff/walk-in/patients?q=Siti')->assertForbidden();
});

// ---------------------------------------------------------------- antrean

it('D-242 (2), D-148: antrean — pilihan sesi hanya cabang Admin; sesi cabang lain 404; tanpa cabang 403', function () {
    $this->actingAs($this->adminA)->get(route('staff.queue.show'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('sessions', 1)->where('sessions.0.id', $this->sessionA->id));
    $this->getJson(route('polling.staff.sessions.queue', $this->sessionA))->assertOk();
    $this->get(route('staff.queue.show', ['session_id' => $this->sessionB->id]))->assertNotFound();
    $this->getJson(route('polling.staff.sessions.queue', $this->sessionB))->assertNotFound();
    $this->actingAs($this->adminNone)->get(route('staff.queue.show'))->assertForbidden();
});

// ---------------------------------------------------------------- sesi

it('D-242 (2): sesi — daftar dan filter hanya cabang Admin; filter cabang lain 404; ubah sesi cabang lain 404; tanpa cabang 403', function () {
    $this->actingAs($this->adminA)->get(route('staff.sessions.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('sessions.data', 1)->where('sessions.data.0.id', $this->sessionA->id)->has('doctors', 1)->where('doctors.0.id', $this->doctorA->id));
    $this->get(route('staff.sessions.index', ['doctor_id' => $this->doctorB->id]))->assertNotFound();
    $this->get(route('staff.sessions.index', ['branch_id' => $this->branchB->id]))->assertNotFound();
    $this->patch(route('staff.sessions.update', $this->sessionA), ['capacity' => 8])->assertSessionHasNoErrors();
    $this->patch(route('staff.sessions.update', $this->sessionB), ['capacity' => 8])->assertNotFound();
    $this->actingAs($this->adminNone)->get(route('staff.sessions.index'))->assertForbidden();
});

// ---------------------------------------------------------------- jadwal, pengecualian, toleransi

it('D-242 (2), P5: jadwal dan pengecualian — daftar hanya cabang Admin, ubah cabang lain 404; toleransi dokter cabangnya boleh; tanpa cabang 403', function () {
    $scheduleA = PracticeSchedule::factory()->create(['doctor_id' => $this->doctorA->id, 'branch_id' => $this->branchA->id]);
    PracticeSchedule::factory()->create(['doctor_id' => $this->doctorB->id, 'branch_id' => $this->branchB->id]);
    $exceptionA = ScheduleException::factory()->create(['doctor_id' => $this->doctorA->id, 'branch_id' => $this->branchA->id]);
    ScheduleException::factory()->create(['doctor_id' => $this->doctorB->id, 'branch_id' => $this->branchB->id]);

    $this->actingAs($this->adminA)->get(route('staff.schedules.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('practiceSchedules.data', 1)->where('practiceSchedules.data.0.id', $scheduleA->id)
        ->has('scheduleExceptions.data', 1)->where('scheduleExceptions.data.0.id', $exceptionA->id)
        ->has('doctors', 1)->where('doctors.0.id', $this->doctorA->id));
    $this->patch(route('staff.doctors.late-tolerance.update', $this->doctorA), ['late_after_minutes' => 20])->assertSessionHasNoErrors();
    expect($this->doctorA->refresh()->late_after_minutes)->toBe(20);
    $this->patch(route('staff.doctors.late-tolerance.update', $this->doctorB), ['late_after_minutes' => 20])->assertNotFound();
    $this->actingAs($this->adminNone)->get(route('staff.schedules.index'))->assertForbidden();
});

// ---------------------------------------------------------------- pasien petugas

it('D-132, D-128, D-242 (2): pasien petugas — daftar menandai pasien cabang lain tidak dapat dibuka; ubah identitas cabangnya; detail tanpa data klinis; tanpa cabang 403', function () {
    $own = ($this->appointment)($this->sessionA)->patient;
    $foreign = ($this->appointment)($this->sessionB)->patient;
    $own->update(['name' => 'Lintas Alpha']);
    $foreign->update(['name' => 'Lintas Beta']);

    $this->actingAs($this->adminA)->get(route('staff.patients.index', ['q' => 'Lintas']))->assertOk()->assertInertia(function (Assert $page) use ($own, $foreign) {
        $rows = collect($page->toArray()['props']['patients']['data'])->keyBy('id');
        expect($rows[$own->id]['can_view_detail'])->toBeTrue()->and($rows[$foreign->id]['can_view_detail'])->toBeFalse();
    });
    $this->patch(route('staff.patients.update', $own), ['address' => 'Alamat baru'])->assertSessionHasNoErrors();
    expect($own->refresh()->address)->toBe('Alamat baru');
    $this->get(route('staff.patients.show', $own))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('visits', null)->where('follow_ups', null)->where('files', null)->where('can_manage_files', false));
    $this->get(route('staff.patients.show', $foreign))->assertNotFound();
    $this->actingAs($this->adminNone)->get(route('staff.patients.index'))->assertForbidden();
});

it('D-24, D-204, D-242 (2): reset password pasien cabang Admin berhasil dan 404 untuk pasien cabang lain', function () {
    $owner = User::factory()->create()->assignRole('patient');
    $own = ($this->appointment)($this->sessionA)->patient;
    $own->update(['account_user_id' => $owner->id]);
    $foreign = ($this->appointment)($this->sessionB)->patient;
    $payload = ['verification_method' => 'KTP asli', 'reason' => 'Pasien lupa password'];

    $this->actingAs($this->adminA)->postJson(route('staff.patients.password-reset.store', $own), $payload)->assertCreated();
    $this->postJson(route('staff.patients.password-reset.store', $foreign), $payload)->assertNotFound();
});

// ---------------------------------------------------------------- laporan dan ekspor

it('D-242 (2), REPORT: laporan — pilihan filter dan filter hanya cabang Admin; filter cabang lain 404; ekspor sama; tanpa cabang 403', function () {
    $query = ['date_from' => '2036-11-10', 'date_to' => '2036-11-16'];

    $this->actingAs($this->adminA)->get(route('staff.reports.index', $query))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('options.branches', 1)->where('options.branches.0.id', $this->branchA->id)
        ->has('options.doctors', 1)->where('options.doctors.0.id', $this->doctorA->id));
    $this->get(route('staff.reports.index', [...$query, 'branch_id' => $this->branchB->id]))->assertNotFound();
    $this->get(route('staff.reports.index', [...$query, 'doctor_id' => $this->doctorB->id]))->assertNotFound();
    $this->get(route('staff.reports.export', ['format' => 'csv', ...$query]))->assertOk();
    $this->get(route('staff.reports.export', ['format' => 'csv', ...$query, 'branch_id' => $this->branchB->id]))->assertNotFound();
    $this->actingAs($this->adminNone)->get(route('staff.reports.index', $query))->assertForbidden();
    $this->get(route('staff.reports.export', ['format' => 'csv', ...$query]))->assertForbidden();
});

// ---------------------------------------------------------------- halaman klinis tetap tertutup

it('D-242 (2): halaman klinis tetap tertutup bagi Admin cabang (kunjungan, daftar permintaan perubahan, delegasi)', function () {
    $this->actingAs($this->adminA)->get(route('staff.change-requests.index'))->assertForbidden();
    $this->get(route('staff.delegations.index'))->assertForbidden();
});

// ---------------------------------------------------------------- pembuatan sesi, jadwal, pengecualian

it('D-242 (2): membuat sesi, jadwal rutin, dan pengecualian hanya untuk praktik di cabang Admin; cabang lain 404; tanpa cabang 403', function () {
    $session = fn (Doctor $doctor, Branch $branch): array => ['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'date' => '2030-11-12', 'start_time' => '08:00', 'end_time' => '08:30', 'capacity' => 5];
    $schedule = fn (Doctor $doctor, Branch $branch): array => ['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '10:00', 'session_duration_minutes' => 30, 'default_capacity' => 5, 'is_active' => true];
    $exception = fn (Doctor $doctor, Branch $branch): array => ['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'date' => '2036-11-10', 'reason' => null];
    $this->doctorA->update(['late_after_minutes' => 15]); // PK-24, D-648: toleransi terisi agar form Tambah jadwal dan Buat sesi manual tidak memintanya

    $this->actingAs($this->adminA);
    $this->post(route('staff.sessions.store'), $session($this->doctorA, $this->branchA))->assertSessionHasNoErrors()->assertRedirect();
    $this->post(route('staff.schedules.store'), $schedule($this->doctorA, $this->branchA))->assertSessionHasNoErrors()->assertRedirect();
    $this->post(route('staff.schedule-exceptions.store'), $exception($this->doctorA, $this->branchA))->assertSessionHasNoErrors()->assertRedirect();
    $this->post(route('staff.sessions.store'), $session($this->doctorB, $this->branchB))->assertNotFound();
    $this->post(route('staff.schedules.store'), $schedule($this->doctorB, $this->branchB))->assertNotFound();
    $this->post(route('staff.schedule-exceptions.store'), $exception($this->doctorB, $this->branchB))->assertNotFound();
    $this->actingAs($this->adminNone)->post(route('staff.sessions.store'), $session($this->doctorA, $this->branchA))->assertForbidden();
    $this->post(route('staff.schedules.store'), $schedule($this->doctorA, $this->branchA))->assertForbidden();
});

// ---------------------------------------------------------------- patients/show: bendera klinis dan toleransi

it('D-242 (2): staff/patients/show mengirim can_view_clinical false untuk Admin dan Superadmin, true untuk dokter dan asisten ber-scope', function () {
    $patient = ($this->appointment)($this->sessionA)->patient;
    $doctor = User::factory()->withCurrentConsent()->create()->assignRole('doctor');
    $this->doctorA->update(['user_id' => $doctor->id]);
    $assistant = User::factory()->withCurrentConsent()->assistantOf($this->doctorA, $this->branchA)->create()->assignRole('assistant');
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');

    foreach ([['admin', $this->adminA, false], ['superadmin', $superadmin, false], ['doctor', $doctor, true], ['assistant', $assistant, true]] as [$label, $actor, $expected]) {
        $this->actingAs($actor)->get(route('staff.patients.show', $patient))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('can_view_clinical', $expected), "peran {$label}");
    }
});

it('D-244 P5: jadwal mengirim penanda toleransi berlaku di cabang lain, tanpa menyebut cabang lain itu (P6)', function () {
    DoctorBranch::factory()->create(['doctor_id' => $this->doctorA->id, 'branch_id' => $this->branchB->id]);

    $this->actingAs($this->adminA)->get(route('staff.schedules.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('doctors.0.branches', fn ($branches) => collect($branches)->pluck('id')->all() === [$this->branchA->id])
        ->where('doctors.0.late_tolerance_applies_to_other_branches', true));
    $this->actingAs($this->adminB)->get(route('staff.schedules.index'))->assertInertia(fn (Assert $page) => $page
        ->where('doctors.1.late_tolerance_applies_to_other_branches', false));
});

it('D-244 P5: penanda toleransi tanpa query per dokter (jumlah query jadwal tetap saat dokter bertambah)', function () {
    $count = function (): int {
        $this->actingAs($this->adminA)->get(route('staff.schedules.index'))->assertOk();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('staff.schedules.index'))->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };
    $before = $count();
    foreach (range(1, 3) as $_) {
        $doctor = Doctor::factory()->create();
        DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $this->branchA->id]);
        DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => Branch::factory()->withOpeningHours()->create()->id]);
    }

    expect($count())->toBe($before);
});
