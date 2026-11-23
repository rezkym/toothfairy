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

/**
 * D-265 (urut kolom di server, whitelist, bawaan = kunci terakhir) pada `/staff/change-requests`: kolom `patient`,
 * `requester`, `created` (jawaban orchestrator jalur D); D-176 (visibilitas baris tidak berubah karena urutan); D-255 (tanpa N+1).
 */
beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(now('UTC')->startOfSecond());
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->session = AppointmentSession::factory()->create(['doctor_id' => $this->owner->doctor()->sole()->id]);
    DoctorBranch::factory()->create(['doctor_id' => $this->session->doctor_id, 'branch_id' => $this->session->branch_id]);
    $this->makeRequest = function (string $patientName, string $requesterName, string $createdAt, ?AppointmentSession $session = null, array $extra = []) {
        $visit = Visit::factory()->for(Appointment::factory()->for($session ?? $this->session, 'session')
            ->state(['patient_id' => Patient::factory()->create(['name' => $patientName])->id]))->create();
        $requester = User::factory()->assistantOf($visit->doctor, $visit->branch)->withCurrentConsent()->create(['name' => $requesterName]);

        return MedicalChangeRequest::factory()->create([
            'medical_record_id' => MedicalRecord::factory()->for($visit)->create()->id, 'requested_by_user_id' => $requester->id,
            'created_at' => $createdAt, ...$extra,
        ]);
    };
});

/** @return list<int> */
function listedRequestIds($response): array
{
    return array_column($response->inertiaProps('changeRequests.data'), 'id');
}

it('D-265: sort=patient, requester, dan created menaik dan menurun', function (string $column, string $direction, array $expectedOrder) {
    $one = ($this->makeRequest)('Citra Pasien', 'Andi Pengaju', '2036-11-02 03:00:00');
    $two = ($this->makeRequest)('Andi Pasien', 'Citra Pengaju', '2036-11-03 03:00:00');
    $three = ($this->makeRequest)('Budi Pasien', 'Budi Pengaju', '2036-11-01 03:00:00');
    $ids = [1 => $one->id, 2 => $two->id, 3 => $three->id];

    $response = $this->actingAs($this->owner)->get(route('staff.change-requests.index', ['sort' => $column, 'direction' => $direction]))->assertOk();

    expect(listedRequestIds($response))->toBe(array_map(fn (int $position): int => $ids[$position], $expectedOrder));
})->with([
    'patient asc' => ['patient', 'asc', [2, 3, 1]],
    'patient desc' => ['patient', 'desc', [1, 3, 2]],
    'requester asc' => ['requester', 'asc', [1, 3, 2]],
    'requester desc' => ['requester', 'desc', [2, 3, 1]],
    'created asc' => ['created', 'asc', [3, 1, 2]],
    'created desc' => ['created', 'desc', [2, 1, 3]],
]);

it('D-265: tanpa sort urutan tetap terbaru dulu lalu id turun; nilai urut kembar jatuh ke urutan bawaan', function () {
    $older = ($this->makeRequest)('Pasien Kembar', 'Pengaju A', '2036-11-01 03:00:00');
    $newerSameSecond = ($this->makeRequest)('Pasien Kembar', 'Pengaju B', '2036-11-02 03:00:00');
    $newestSameSecond = ($this->makeRequest)('Pasien Kembar', 'Pengaju C', '2036-11-02 03:00:00');

    $plain = $this->actingAs($this->owner)->get(route('staff.change-requests.index'))->assertOk();
    $byPatient = $this->get(route('staff.change-requests.index', ['sort' => 'patient', 'direction' => 'asc']))->assertOk();

    expect(listedRequestIds($plain))->toBe([$newestSameSecond->id, $newerSameSecond->id, $older->id])
        ->and(listedRequestIds($byPatient))->toBe([$newestSameSecond->id, $newerSameSecond->id, $older->id]);
});

it('D-265: kolom di luar whitelist ditolak sebagai galat validasi, JSON 422 dan GET biasa kembali dengan galat sesi', function (string $column) {
    $this->actingAs($this->owner)->getJson(route('staff.change-requests.index', ['sort' => $column]))->assertUnprocessable()->assertInvalid('sort');
    $this->get(route('staff.change-requests.index', ['sort' => $column]))->assertSessionHasErrors('sort');
})->with(['status', 'fields', 'reason', 'review_note', 'password']);

it('D-265, D-176: urutan tidak mengubah baris yang boleh dilihat; asisten hanya pengajuannya sendiri', function () {
    $mine = ($this->makeRequest)('Pasien Saya', 'Asisten Saya', '2036-11-01 03:00:00');
    $other = ($this->makeRequest)('Pasien Orang Lain', 'Asisten Lain', '2036-11-02 03:00:00');
    $assistant = $mine->requestedByUser;

    $response = $this->actingAs($assistant)->get(route('staff.change-requests.index', ['sort' => 'patient', 'direction' => 'desc']))->assertOk();

    expect(listedRequestIds($response))->toBe([$mine->id])->not->toContain($other->id);
});

it('D-265, D-176: status, q, sort, dan direction terbawa di tautan paginasi', function () {
    collect(range(1, ListPagination::PER_PAGE + 1))->each(fn (int $number) => ($this->makeRequest)('Pasien Kembar', sprintf('Pengaju %02d', ListPagination::PER_PAGE + 2 - $number), '2036-11-01 03:00:00'));

    $page1 = $this->actingAs($this->owner)->get(route('staff.change-requests.index', ['status' => 'pending', 'q' => 'Kembar', 'sort' => 'requester', 'direction' => 'desc']))->assertOk();

    expect($page1->inertiaProps('changeRequests.links.next'))->toContain('status=pending')->toContain('q=Kembar')
        ->toContain('sort=requester')->toContain('direction=desc')->toContain('page=2')
        ->and($page1->inertiaProps('changeRequests.data.0.requested_by_name'))->toBe(sprintf('Pengaju %02d', ListPagination::PER_PAGE + 1)); // bawaan (id turun) akan memberi 'Pengaju 01'
});

it('D-255, D-265: urut kolom atas relasi tidak menambah query per baris (preventLazyLoading aktif)', function (string $column) {
    collect(range(1, ListPagination::PER_PAGE + 1))->each(fn (int $number) => ($this->makeRequest)("Pasien {$number}", "Pengaju {$number}", '2036-11-01 03:00:00'));
    $countQueries = function (int $page) use ($column): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('staff.change-requests.index', ['sort' => $column, 'direction' => 'desc', 'page' => $page]))->assertOk();

        return count(DB::getQueryLog());
    };
    $this->actingAs($this->owner);

    $countQueries(1); // pemanasan: cache izin dimuat sekali per proses, bukan per baris

    expect($countQueries(1))->toBe($countQueries(2));
})->with(['patient', 'requester', 'created']);
