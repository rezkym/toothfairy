<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Support\ListPagination;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:00:00', 'UTC'));
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00',
    ]);
});

it('D-255: q mencari nama pasien dan No. RM, filter lain dan tautan paginasi ikut terbawa', function () {
    $siti = Appointment::factory()->create([
        'appointment_session_id' => $this->session->id,
        'patient_id' => Patient::factory()->create(['name' => 'Siti Rahma', 'medical_record_number' => 'RM-2036-00077']),
    ]);
    foreach (['Pasien Pengisi Satu', 'Pasien Pengisi Dua'] as $index => $name) { // nama eksplisit: nama Faker acak bisa memuat 'Siti'
        Appointment::factory()->create([
            'appointment_session_id' => $this->session->id,
            'patient_id' => Patient::factory()->create(['name' => $name, 'medical_record_number' => 'RM-2036-9000'.$index]),
        ]);
    }
    $get = fn (string $q) => $this->actingAs($this->staff)->get('/staff/approvals?'.http_build_query(['q' => $q]));

    $get('Siti')->assertInertia(fn (Assert $page) => $page->where('approvals.data', fn ($rows) => collect($rows)->pluck('id')->all() === [$siti->id])
        ->where('filters.q', 'Siti'));
    $get('00077')->assertInertia(fn (Assert $page) => $page->has('approvals.data', 1)->where('approvals.data.0.id', $siti->id));
    $get('%')->assertInertia(fn (Assert $page) => $page->has('approvals.data', 0));
});

it('D-255: q lebih dari 100 karakter ditolak', function () {
    $this->actingAs($this->staff)->get('/staff/approvals?'.http_build_query(['q' => str_repeat('a', 101)]))->assertSessionHasErrors('q');
});

it('D-255: tautan paginasi membawa q dan jumlah baris memakai ListPagination::PER_PAGE', function () {
    $patient = Patient::factory()->create(['name' => 'Pasien Kembar']);
    Appointment::factory()->count(ListPagination::PER_PAGE + 1)->create(['appointment_session_id' => $this->session->id, 'patient_id' => $patient->id]);
    $this->actingAs($this->staff)->get('/staff/approvals?q=Kembar')->assertInertia(fn (Assert $page) => $page
        ->has('approvals.data', ListPagination::PER_PAGE)->where('approvals.meta.per_page', ListPagination::PER_PAGE)
        ->where('approvals.links.next', fn (string $url) => str_contains($url, 'q=Kembar') && str_contains($url, 'page=2')));
});

it('D-255: jumlah query halaman persetujuan tidak tumbuh seiring jumlah baris (tanpa N+1)', function () {
    Appointment::factory()->count(ListPagination::PER_PAGE + 1)->create(['appointment_session_id' => $this->session->id]);
    $countQueries = function (int $page): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/staff/approvals?page='.$page)->assertOk();

        return count(DB::getQueryLog());
    };
    $this->actingAs($this->staff);

    $countQueries(1); // pemanasan: cache izin dimuat sekali per proses, bukan per baris

    expect($countQueries(1))->toBe($countQueries(2));
});
