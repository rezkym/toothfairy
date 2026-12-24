<?php

use App\Enums\AppointmentStatus;
use App\Http\Resources\QueueAppointmentResource;
use App\Http\Resources\StaffAppointmentDetailResource;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * MT-T11.1-01 (OQ-25, D-241 butir 2; D-147, D-167, D-191, DL-32): data pintasan antrean/detail pendaftaran
 * ke halaman kunjungan (`visit_url`) dan detail pendaftaran ke halaman pasien (`patient_url`).
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:10:00', 'UTC'));
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00',
    ]);
    $this->makeRow = function (AppointmentStatus $status, int $number, bool $withVisit = false): Appointment {
        $appointment = Appointment::factory()->registered()->create([
            'appointment_session_id' => $this->session->id, 'status' => $status, 'queue_number' => $number, 'sort_order' => $number,
        ]);
        if ($withVisit) {
            Visit::factory()->create(['appointment_id' => $appointment->id]);
        }

        return $appointment;
    };
    $this->resolveFor = fn (User $user, $resource): array => $resource->resolve(tap(Request::create('/'), fn (Request $request) => $request->setUserResolver(fn () => $user)));
});

function shortcutQueueRows(object $test, User $user)
{
    return $test->actingAs($user)->get(route('staff.queue.show', ['session_id' => $test->session->id]));
}

it('OQ-25, D-241: antrean dokter pemilik — visit_url hanya ada bila kunjungan sudah ada', function () {
    $before = ($this->makeRow)(AppointmentStatus::Waiting, 1);
    $started = ($this->makeRow)(AppointmentStatus::InService, 2, true);
    shortcutQueueRows($this, $this->staff)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('appointments.0.id', $before->id)->where('appointments.0.visit_url', null)
        ->where('appointments.1.id', $started->id)
        ->where('appointments.1.visit_url', route('staff.visits.show', $started->visit, absolute: false)));
});

it('OQ-25, D-167: antrean asisten ber-assignment dan Superadmin mendapat visit_url', function () {
    $started = ($this->makeRow)(AppointmentStatus::InService, 1, true);
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $superadmin = User::factory()->withCurrentConsent()->create();
    $superadmin->assignRole('superadmin');

    shortcutQueueRows($this, $assistant)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('appointments.0.visit_url', route('staff.visits.show', $started->visit, absolute: false)));
    shortcutQueueRows($this, $superadmin)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('appointments.0.id', $started->id)->where('appointments.0.visit_url', route('staff.visits.show', $started->visit, absolute: false)));
});

it('D-241 butir 2: Admin tidak pernah mendapat visit_url (tanpa akses klinis)', function () {
    $started = ($this->makeRow)(AppointmentStatus::InService, 1, true);
    $admin = User::factory()->withCurrentConsent()->create();
    $admin->assignRole('admin');

    $row = ($this->resolveFor)($admin, new QueueAppointmentResource($started->load('patient', 'visit'), true));
    $detail = ($this->resolveFor)($admin, new StaffAppointmentDetailResource($started->load('patient', 'visit', 'session.doctor', 'session.branch')));

    expect($row['visit_url'])->toBeNull()->and($detail['visit_url'])->toBeNull();
});

it('D-148, DL-32: baris antrean tetap whitelist; hanya visit_url ditambahkan, tanpa ID pasien atau patient_url', function () {
    ($this->makeRow)(AppointmentStatus::InService, 1, true);
    shortcutQueueRows($this, $this->staff)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('appointments.0', fn (Assert $row) => $row->has('visit_url')->missing('patient_url')->missing('patient_id')->etc()));
    expect(array_keys(($this->resolveFor)($this->staff, new QueueAppointmentResource(($this->makeRow)(AppointmentStatus::Waiting, 2)->load('patient'), false))))
        ->toBe(['id', 'queue_number', 'sort_order', 'patient_name', 'medical_record_number', 'status', 'status_label', 'approved_at', 'checked_in_at', 'visit_url', 'actions']);
});

it('OQ-25: semua baris berkunjungan mendapat visit_url bagi dokter pemilik', function () {
    $rows = collect(range(1, 4))->map(fn (int $number) => ($this->makeRow)(AppointmentStatus::Completed, $number, true));
    ($this->makeRow)(AppointmentStatus::Registered, 5);
    shortcutQueueRows($this, $this->staff)->assertOk()->assertInertia(function (Assert $page) use ($rows) {
        foreach ($rows as $index => $row) {
            $page->where("appointments.{$index}.visit_url", route('staff.visits.show', $row->visit, absolute: false));
        }
        $page->where('appointments.4.visit_url', null);
    });
});

// D-391 (temuan V1 W2): Laravel hanya menandai lazy loading terlarang bila hasil query memuat lebih dari satu model, jadi baris
// berkunjungan harus lebih dari satu; dengan satu kunjungan, `VisitPolicy::view` untuk asisten tidak pernah memicu galat di test.
it('D-391, OQ-25, D-167: antrean berisi beberapa kunjungan — asisten dan dokter pemilik sama-sama 200 dengan visit_url sesuai VisitPolicy::view', function (string $actor) {
    $rows = collect(range(1, 3))->map(fn (int $number) => ($this->makeRow)(AppointmentStatus::Completed, $number, true));
    $notStarted = ($this->makeRow)(AppointmentStatus::Registered, 4);
    $user = $actor === 'asisten' ? User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create() : $this->staff;
    $expectedUrls = $rows->map(fn (Appointment $row): string => route('staff.visits.show', $row->visit, absolute: false))->push(null)->all();

    shortcutQueueRows($this, $user)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('appointments.3.id', $notStarted->id)
        ->where('appointments', fn ($appointments) => $appointments->pluck('visit_url')->all() === $expectedUrls));
    // Polling berbagi `StaffQueueData::buildProps` dengan halaman: jalur yang sama tidak boleh memicu lazy loading.
    $this->getJson(route('polling.staff.sessions.queue', $this->session, false))->assertOk()
        ->assertJsonPath('appointments.0.visit_url', $expectedUrls[0])->assertJsonPath('appointments.3.visit_url', null);
})->with(['asisten', 'dokter']);

it('OQ-25: jumlah query antrean sama untuk satu baris dan banyak baris berkunjungan', function () {
    ($this->makeRow)(AppointmentStatus::Completed, 1, true);
    shortcutQueueRows($this, $this->staff)->assertOk(); // pemanasan: cache izin/peran dimuat sekali
    DB::enableQueryLog();
    shortcutQueueRows($this, $this->staff)->assertOk();
    $single = count(DB::getQueryLog());
    DB::flushQueryLog();

    foreach (range(2, 7) as $number) {
        ($this->makeRow)(AppointmentStatus::Completed, $number, true);
    }
    DB::flushQueryLog();
    shortcutQueueRows($this, $this->staff)->assertOk();
    $many = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($many)->toBe($single);
});

it('OQ-25, D-141: detail pendaftaran — visit_url dan patient_url untuk dokter pemilik', function () {
    $patient = Patient::factory()->create();
    $appointment = ($this->makeRow)(AppointmentStatus::Registered, 1);
    $appointment->update(['patient_id' => $patient->id]);
    $this->actingAs($this->staff)->get(route('staff.appointments.show', $appointment))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('appointment.visit_url', null)
        ->where('appointment.patient_url', route('staff.patients.show', $patient, absolute: false)));

    $started = ($this->makeRow)(AppointmentStatus::InService, 2, true);
    $this->actingAs($this->staff)->get(route('staff.appointments.show', $started))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('appointment.visit_url', route('staff.visits.show', $started->visit, absolute: false)));
});

it('OQ-25, D-167: detail untuk Superadmin — visit_url ada; patient_url mengikuti PatientPolicy::viewForStaff', function () {
    $started = ($this->makeRow)(AppointmentStatus::InService, 1, true);
    $superadmin = User::factory()->withCurrentConsent()->create();
    $superadmin->assignRole('superadmin');
    $this->actingAs($superadmin)->get(route('staff.appointments.show', $started))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('appointment.visit_url', route('staff.visits.show', $started->visit, absolute: false))
        ->where('appointment.patient_url', route('staff.patients.show', $started->patient_id, absolute: false)));
});

it('OQ-25: patient_url null bila PatientPolicy::viewForStaff menolak', function () {
    $appointment = ($this->makeRow)(AppointmentStatus::Registered, 1)->load('patient', 'session.doctor', 'session.branch');
    $noAccess = User::factory()->withCurrentConsent()->create();

    expect(($this->resolveFor)($noAccess, new StaffAppointmentDetailResource($appointment))['patient_url'])->toBeNull();
});

it('DL-32: detail pendaftaran hanya menambah visit_url dan patient_url (tanpa ID pasien atau kunjungan mentah)', function () {
    $appointment = ($this->makeRow)(AppointmentStatus::InService, 1, true)->load('patient', 'visit', 'session.doctor', 'session.branch');
    $data = ($this->resolveFor)($this->staff, new StaffAppointmentDetailResource($appointment));

    expect($data)->toHaveKeys(['visit_url', 'patient_url'])->not->toHaveKeys(['patient_id', 'visit_id', 'visit']);
});
