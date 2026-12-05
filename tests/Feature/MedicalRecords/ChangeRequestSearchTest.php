<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\DoctorBranch;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalRecord;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use App\Support\ListPagination;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(now('UTC')->startOfSecond());
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $session = AppointmentSession::factory()->create(['doctor_id' => $this->owner->doctor()->sole()->id]);
    DoctorBranch::factory()->create(['doctor_id' => $session->doctor_id, 'branch_id' => $session->branch_id]);
    // Nama dan No. RM pengisi eksplisit: nama Faker acak bisa memuat kata yang dicari ('Karina' memuat 'Rina', 'Siti ...').
    $sequence = 0;
    $this->makeRequest = function (array $patient = [], ?User $requester = null, array $extra = []) use ($session, &$sequence) {
        $sequence++;
        $patient += ['name' => "Pasien Pengisi {$sequence}", 'medical_record_number' => sprintf('RM-2036-%05d', 90000 + $sequence)];
        $visit = Visit::factory()->for(Appointment::factory()->for($session, 'session')->state(['patient_id' => Patient::factory()->create($patient)->id]))->create();
        $assistant = $requester ?? User::factory()->assistantOf($visit->doctor, $visit->branch)->withCurrentConsent()->create(['name' => "Asisten Pengisi {$sequence}"]);

        return MedicalChangeRequest::factory()->create([
            'medical_record_id' => MedicalRecord::factory()->for($visit)->create()->id, 'requested_by_user_id' => $assistant->id,
            'proposed_values' => ['diagnosis' => 'Diagnosis baru privat'], 'before_values' => ['diagnosis' => 'Diagnosis lama privat'], ...$extra,
        ]);
    };
});

it('D-255: q mencari nama pasien, No. RM, dan nama pengaju — bukan alasan atau nilai klinis', function () {
    $siti = ($this->makeRequest)(['name' => 'Siti Rahma', 'medical_record_number' => 'RM-2036-00077']);
    $byRina = ($this->makeRequest)([], User::factory()->create(['name' => 'Rina Pengaju']), ['reason' => 'Alasan unik rahasia']);
    ($this->makeRequest)();
    $get = fn (string $q) => $this->actingAs($this->owner)->get('/staff/change-requests?'.http_build_query(['q' => $q]));

    $get('Siti')->assertInertia(fn (Assert $page) => $page->where('changeRequests.data', fn ($rows) => collect($rows)->pluck('id')->all() === [$siti->id])
        ->where('filters', ['status' => 'pending', 'q' => 'Siti']));
    $get('00077')->assertInertia(fn (Assert $page) => $page->has('changeRequests.data', 1)->where('changeRequests.data.0.id', $siti->id));
    $get('Rina')->assertInertia(fn (Assert $page) => $page->has('changeRequests.data', 1)->where('changeRequests.data.0.id', $byRina->id));
    $get('rahasia')->assertInertia(fn (Assert $page) => $page->has('changeRequests.data', 0));
    $get('Diagnosis')->assertInertia(fn (Assert $page) => $page->has('changeRequests.data', 0));
});

it('D-255: q lebih dari 100 karakter ditolak, tautan paginasi membawa q dan status', function () {
    $patient = ['name' => 'Pasien Kembar'];
    collect(range(1, ListPagination::PER_PAGE + 1))->each(fn () => ($this->makeRequest)($patient));
    $this->actingAs($this->owner)->get('/staff/change-requests?'.http_build_query(['q' => str_repeat('a', 101)]))->assertSessionHasErrors('q');
    $this->get('/staff/change-requests?q=Kembar')->assertInertia(fn (Assert $page) => $page
        ->where('changeRequests.meta.per_page', ListPagination::PER_PAGE)->has('changeRequests.data', ListPagination::PER_PAGE)
        ->where('changeRequests.links.next', fn (string $url) => str_contains($url, 'q=Kembar') && str_contains($url, 'page=2')));
});

it('D-255, D-178: jumlah query halaman permintaan perubahan tidak tumbuh seiring jumlah baris (tanpa N+1)', function () {
    collect(range(1, ListPagination::PER_PAGE + 1))->each(fn () => ($this->makeRequest)());
    $countQueries = function (int $page): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/staff/change-requests?page='.$page)->assertOk();

        return count(DB::getQueryLog());
    };
    $this->actingAs($this->owner);

    $countQueries(1); // pemanasan: cache izin dimuat sekali per proses, bukan per baris

    expect($countQueries(1))->toBe($countQueries(2));
});
