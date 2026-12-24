<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use App\Support\ListPagination;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/**
 * D-265 (urut kolom di server, whitelist per halaman, bawaan = kunci terakhir) pada `/staff/patients`; D-128/D-132
 * (identitas saja; urutan tidak boleh membocorkan data klinis pasien yang tidak boleh dibaca petugas); D-255 (tanpa N+1).
 * Hanya kolom `name` ("Pasien") yang dapat diurutkan (jawaban orchestrator jalur D).
 */
beforeEach(function () {
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $doctor = $this->staff->doctor()->sole();
    $branch = Branch::factory()->create(['timezone' => 'Asia/Makassar']);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $this->session = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
});

function sortedPatientNames($response): array
{
    return array_column($response->inertiaProps('patients.data'), 'name');
}

function patientVisit(Patient $patient, AppointmentSession $session, string $startedAt): void
{
    $appointment = Appointment::factory()->create(['patient_id' => $patient->id, 'appointment_session_id' => $session->id]);
    Visit::factory()->create(['appointment_id' => $appointment->id, 'started_at' => $startedAt]);
}

it('D-265: sort=name menaik dan menurun; nama kembar tetap urut id', function () {
    $first = Patient::factory()->create(['name' => 'Budi Uji']);
    $second = Patient::factory()->create(['name' => 'Budi Uji']);
    Patient::factory()->create(['name' => 'Andi Uji']);
    Patient::factory()->create(['name' => 'Citra Uji']);

    $asc = $this->actingAs($this->staff)->get(route('staff.patients.index', ['sort' => 'name', 'direction' => 'asc']))->assertOk();
    $desc = $this->get(route('staff.patients.index', ['sort' => 'name', 'direction' => 'desc']))->assertOk();

    expect(sortedPatientNames($asc))->toBe(['Andi Uji', 'Budi Uji', 'Budi Uji', 'Citra Uji'])
        ->and(sortedPatientNames($desc))->toBe(['Citra Uji', 'Budi Uji', 'Budi Uji', 'Andi Uji'])
        ->and(array_column($asc->inertiaProps('patients.data'), 'id')[1])->toBe($first->id)
        ->and(array_column($asc->inertiaProps('patients.data'), 'id')[2])->toBe($second->id);
});

it('D-265: tanpa sort urutan tetap nama lalu id; direction tanpa sort diabaikan', function () {
    Patient::factory()->create(['name' => 'Zainal Uji']);
    Patient::factory()->create(['name' => 'Anwar Uji']);

    $plain = $this->actingAs($this->staff)->get(route('staff.patients.index'))->assertOk();
    $directionOnly = $this->get(route('staff.patients.index', ['direction' => 'desc']))->assertOk();

    expect(sortedPatientNames($plain))->toBe(['Anwar Uji', 'Zainal Uji'])
        ->and(sortedPatientNames($directionOnly))->toBe(['Anwar Uji', 'Zainal Uji']);
});

it('D-265, D-128: kolom di luar whitelist (termasuk last_visit) ditolak sebagai galat validasi, JSON 422 dan GET biasa kembali dengan galat sesi', function (string $column) {
    Patient::factory()->create(['name' => 'Pasien Uji']);

    $this->actingAs($this->staff)->getJson(route('staff.patients.index', ['sort' => $column]))->assertUnprocessable()->assertInvalid('sort');
    $this->get(route('staff.patients.index', ['sort' => $column]))->assertSessionHasErrors('sort');
})->with(['last_visit', 'phone', 'account', 'medical_record_number', 'nik', 'password']);

it('D-265: arah urut yang tidak dikenal ditolak', function () {
    $this->actingAs($this->staff)->getJson(route('staff.patients.index', ['sort' => 'name', 'direction' => 'sideways']))
        ->assertUnprocessable()->assertInvalid('direction');
});

it('D-128, D-132: urutan tidak membocorkan tanggal kunjungan klinis; petugas tanpa hak klinis mendapat urutan nama saja', function () {
    $alpha = Patient::factory()->create(['name' => 'Alpha Uji']);
    $beta = Patient::factory()->create(['name' => 'Beta Uji']);
    $gamma = Patient::factory()->create(['name' => 'Gamma Uji']);
    // Tanggal kunjungan berlawanan dengan urutan nama: bila urutan mengikuti kunjungan, hasilnya Gamma, Beta, Alpha.
    patientVisit($alpha, $this->session, '2026-11-20 02:00:00');
    patientVisit($beta, $this->session, '2026-11-10 02:00:00');
    patientVisit($gamma, $this->session, '2026-11-01 02:00:00');
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    Role::findByName('superadmin', 'web')->revokePermissionTo('medical-records.view');

    $response = $this->actingAs($superadmin)->get(route('staff.patients.index', ['sort' => 'name', 'direction' => 'asc']))->assertOk();

    expect($response->inertiaProps('can_view_clinical'))->toBeFalse()
        ->and(sortedPatientNames($response))->toBe(['Alpha Uji', 'Beta Uji', 'Gamma Uji'])
        ->and($response->getContent())->not->toContain('2026-11-20')->not->toContain('2026-11-10');
    $this->getJson(route('staff.patients.index', ['sort' => 'last_visit']))->assertUnprocessable()->assertInvalid('sort');
});

it('D-265, D-286: tautan paginasi membawa sort, direction, dan q', function () {
    foreach (range(1, ListPagination::PER_PAGE + 1) as $number) {
        Patient::factory()->create(['name' => 'Cocok Urut '.str_pad((string) $number, 2, '0', STR_PAD_LEFT)]);
    }

    $page1 = $this->actingAs($this->staff)->get(route('staff.patients.index', ['q' => 'Cocok Urut', 'sort' => 'name', 'direction' => 'desc']))->assertOk();
    $page2 = $this->get(route('staff.patients.index', ['q' => 'Cocok Urut', 'sort' => 'name', 'direction' => 'desc', 'page' => 2]))->assertOk();

    expect($page1->inertiaProps('patients.links.next'))->toContain('sort=name')->toContain('direction=desc')->toContain('q=Cocok')
        ->and(sortedPatientNames($page1)[0])->toBe('Cocok Urut '.(ListPagination::PER_PAGE + 1))
        ->and(sortedPatientNames($page2))->toBe(['Cocok Urut 01']);
});

it('D-255, D-265: urut kolom tidak menambah query per baris (preventLazyLoading aktif)', function () {
    $this->actingAs($this->staff)->get(route('staff.patients.index', ['sort' => 'name', 'direction' => 'desc']))->assertOk(); // pemanasan
    $countQueries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->staff)->get(route('staff.patients.index', ['sort' => 'name', 'direction' => 'desc']))->assertOk();

        return count(DB::getQueryLog());
    };
    $seed = function (int $count): void {
        foreach (range(1, $count) as $number) {
            $patient = Patient::factory()->create(['account_user_id' => User::factory()->create()->id]);
            patientVisit($patient, $this->session, '2026-11-0'.(($number % 9) + 1).' 02:00:00');
        }
    };

    $seed(2);
    $few = $countQueries();
    $seed(18);
    $many = $countQueries();

    expect($many)->toBe($few);
});
