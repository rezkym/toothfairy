<?php

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalEditDelegationRequest;
use App\Models\User;
use App\Support\ListPagination;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

// Sumber harapan: D-265 (urut kolom di server: whitelist per daftar, kolom di luar whitelist ditolak 422, urutan bawaan tetap
// kunci terakhir), D-255 (urutan deterministik, tanpa N+1), spec jalur E MT-T13.5-03 dan jawaban orchestrator (empat daftar,
// empat kumpulan kunci `delegations_*`, `requests_*`, `my_delegations_*`, `my_requests_*`; daftar dokter: nama asisten, cabang,
// berlaku sampai; daftar asisten: nama dokter, cabang, berlaku sampai; keempat kunci diterima tanpa memandang audiens).

beforeEach(function () {
    $this->withoutVite();
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->doctor->update(['display_name' => 'drg. Mawar']);
    $this->west = Branch::factory()->create(['name' => 'Cabang Barat']);
    $this->east = Branch::factory()->create(['name' => 'Cabang Timur']);
    foreach ([$this->west, $this->east] as $branch) {
        DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id]);
    }
    $this->assistant = User::factory()->assistantOf($this->doctor, $this->west)->withCurrentConsent()->create(['name' => 'Asisten Saya']);
    $this->namedAssistant = fn (string $name): User => User::factory()->assistantOf($this->doctor, $this->west)->withCurrentConsent()->create(['name' => $name]);
    $this->otherDoctor = function (string $name): Doctor {
        $doctor = User::factory()->doctor()->withCurrentConsent()->create()->doctor()->sole();
        $doctor->update(['display_name' => $name]);

        return $doctor;
    };
    $this->delegation = fn (User $assistant, Branch $branch, string $validUntil = '2036-12-01 08:00:00', ?Doctor $doctor = null): MedicalEditDelegation => MedicalEditDelegation::factory()->create([
        'doctor_id' => ($doctor ?? $this->doctor)->id, 'assistant_user_id' => $assistant->id, 'branch_id' => $branch->id, 'valid_until' => $validUntil,
    ]);
    $this->request = fn (User $assistant, Branch $branch, string $validUntil = '2036-12-01 08:00:00', ?Doctor $doctor = null): MedicalEditDelegationRequest => MedicalEditDelegationRequest::factory()->create([
        'doctor_id' => ($doctor ?? $this->doctor)->id, 'assistant_user_id' => $assistant->id, 'branch_id' => $branch->id, 'requested_valid_until' => $validUntil,
    ]);
    $this->ids = fn (User $viewer, string $list, array $query = []) => collect(
        $this->actingAs($viewer)->get('/staff/delegations?'.http_build_query($query))->assertOk()->inertiaProps("{$list}.data"),
    )->pluck('id')->all();
});

it('D-265: tanpa sort keempat daftar tetap terbaru dulu (urutan lama)', function () {
    $first = ($this->delegation)($this->assistant, $this->west);
    $second = ($this->delegation)($this->assistant, $this->east);
    $firstRequest = ($this->request)($this->assistant, $this->west);
    $secondRequest = ($this->request)($this->assistant, $this->east);

    expect(($this->ids)($this->owner, 'delegations'))->toBe([$second->id, $first->id])
        ->and(($this->ids)($this->owner, 'requests'))->toBe([$secondRequest->id, $firstRequest->id])
        ->and(($this->ids)($this->assistant, 'myDelegations'))->toBe([$second->id, $first->id])
        ->and(($this->ids)($this->assistant, 'myRequests'))->toBe([$secondRequest->id, $firstRequest->id]);
});

it('D-265: dokter — daftar delegasi dan permintaan: sort=assistant, branch, valid_until naik dan turun; seri jatuh ke id turun', function (string $list, string $prefix, string $make) {
    $budi = ($this->namedAssistant)('Budi');
    $andi = ($this->namedAssistant)('Andi');
    $citra = ($this->namedAssistant)('Citra');
    $budiRow = ($this->$make)($budi, $this->west, '2036-12-03 08:00:00');
    $andiRow = ($this->$make)($andi, $this->east, '2036-12-02 08:00:00');
    $citraRow = ($this->$make)($citra, $this->west, '2036-12-01 08:00:00');
    $sort = fn (string $column, string $direction) => ($this->ids)($this->owner, $list, ["{$prefix}_sort" => $column, "{$prefix}_direction" => $direction]);

    expect($sort('assistant', 'asc'))->toBe([$andiRow->id, $budiRow->id, $citraRow->id])
        ->and($sort('assistant', 'desc'))->toBe([$citraRow->id, $budiRow->id, $andiRow->id])
        ->and($sort('branch', 'asc'))->toBe([$citraRow->id, $budiRow->id, $andiRow->id])
        ->and($sort('branch', 'desc'))->toBe([$andiRow->id, $citraRow->id, $budiRow->id])
        ->and($sort('valid_until', 'asc'))->toBe([$citraRow->id, $andiRow->id, $budiRow->id])
        ->and($sort('valid_until', 'desc'))->toBe([$budiRow->id, $andiRow->id, $citraRow->id])
        ->and(($this->ids)($this->owner, $list, ["{$prefix}_sort" => 'valid_until']))->toBe([$citraRow->id, $andiRow->id, $budiRow->id]);
})->with([
    'delegasi' => ['delegations', 'delegations', 'delegation'],
    'permintaan' => ['requests', 'requests', 'request'],
]);

it('D-265: asisten — delegasi saya dan permintaan saya: sort=doctor, branch, valid_until naik dan turun; seri jatuh ke id turun', function (string $list, string $prefix, string $make) {
    $zahra = ($this->otherDoctor)('drg. Zahra');
    $lili = ($this->otherDoctor)('drg. Lili');
    $zahraRow = ($this->$make)($this->assistant, $this->east, '2036-12-01 08:00:00', $zahra);
    $liliRow = ($this->$make)($this->assistant, $this->west, '2036-12-03 08:00:00', $lili);
    $mawarRow = ($this->$make)($this->assistant, $this->west, '2036-12-02 08:00:00');
    $sort = fn (string $column, string $direction) => ($this->ids)($this->assistant, $list, ["{$prefix}_sort" => $column, "{$prefix}_direction" => $direction]);

    expect($sort('doctor', 'asc'))->toBe([$liliRow->id, $mawarRow->id, $zahraRow->id])
        ->and($sort('doctor', 'desc'))->toBe([$zahraRow->id, $mawarRow->id, $liliRow->id])
        ->and($sort('branch', 'asc'))->toBe([$mawarRow->id, $liliRow->id, $zahraRow->id])
        ->and($sort('branch', 'desc'))->toBe([$zahraRow->id, $mawarRow->id, $liliRow->id])
        ->and($sort('valid_until', 'asc'))->toBe([$zahraRow->id, $mawarRow->id, $liliRow->id])
        ->and($sort('valid_until', 'desc'))->toBe([$liliRow->id, $mawarRow->id, $zahraRow->id])
        ->and(($this->ids)($this->assistant, $list, ["{$prefix}_sort" => 'doctor']))->toBe([$liliRow->id, $mawarRow->id, $zahraRow->id]);
})->with([
    'delegasiku' => ['myDelegations', 'my_delegations', 'delegation'],
    'permintaanku' => ['myRequests', 'my_requests', 'request'],
]);

it('D-265: kunci empat daftar berdiri sendiri; urut satu daftar tidak mengubah daftar lain', function () {
    $budi = ($this->namedAssistant)('Budi');
    $andi = ($this->namedAssistant)('Andi');
    $budiDelegation = ($this->delegation)($budi, $this->west);
    $andiDelegation = ($this->delegation)($andi, $this->east);
    $budiRequest = ($this->request)($budi, $this->west);
    $andiRequest = ($this->request)($andi, $this->east);

    $query = ['delegations_sort' => 'assistant', 'delegations_direction' => 'asc'];
    expect(($this->ids)($this->owner, 'delegations', $query))->toBe([$andiDelegation->id, $budiDelegation->id])
        ->and(($this->ids)($this->owner, 'requests', $query))->toBe([$andiRequest->id, $budiRequest->id]);

    $query = ['requests_sort' => 'assistant', 'requests_direction' => 'asc'];
    expect(($this->ids)($this->owner, 'requests', $query))->toBe([$andiRequest->id, $budiRequest->id])
        ->and(($this->ids)($this->owner, 'delegations', $query))->toBe([$andiDelegation->id, $budiDelegation->id]);
});

it('D-265: kolom di luar whitelist dan arah tidak dikenal ditolak 422 per daftar, apa pun audiensnya', function (array $query, string $field) {
    $this->actingAs($this->owner)->get('/staff/delegations?'.http_build_query($query))->assertSessionHasErrors($field);
    $this->actingAs($this->assistant)->get('/staff/delegations?'.http_build_query($query))->assertSessionHasErrors($field);
})->with([
    'delegasi status' => [['delegations_sort' => 'status'], 'delegations_sort'],
    'delegasi dokter' => [['delegations_sort' => 'doctor'], 'delegations_sort'],
    'delegasi arah' => [['delegations_sort' => 'assistant', 'delegations_direction' => 'sideways'], 'delegations_direction'],
    'permintaan alasan' => [['requests_sort' => 'reason'], 'requests_sort'],
    'permintaan field' => [['requests_sort' => 'fields'], 'requests_sort'],
    'permintaan arah' => [['requests_sort' => 'branch', 'requests_direction' => 'sideways'], 'requests_direction'],
    'delegasiku asisten' => [['my_delegations_sort' => 'assistant'], 'my_delegations_sort'],
    'delegasiku arah' => [['my_delegations_sort' => 'doctor', 'my_delegations_direction' => 'sideways'], 'my_delegations_direction'],
    'permintaanku status' => [['my_requests_sort' => 'status'], 'my_requests_sort'],
    'permintaanku arah' => [['my_requests_sort' => 'branch', 'my_requests_direction' => 'sideways'], 'my_requests_direction'],
]);

it('D-265: keempat kunci urut diterima tanpa memandang audiens', function () {
    $query = [
        'delegations_sort' => 'assistant', 'requests_sort' => 'branch', 'my_delegations_sort' => 'doctor', 'my_requests_sort' => 'valid_until',
    ];

    $this->actingAs($this->owner)->get('/staff/delegations?'.http_build_query($query))->assertOk();
    $this->actingAs($this->assistant)->get('/staff/delegations?'.http_build_query($query))->assertOk();
});

it('D-265, D-333: tautan paginasi tiap daftar membawa urutan semua daftar dan kata cari kedua daftar', function () {
    ($this->delegation)($this->assistant, $this->west);
    foreach (range(1, ListPagination::PER_PAGE + 1) as $unused) {
        ($this->delegation)($this->assistant, $this->west);
        ($this->request)($this->assistant, $this->west);
    }
    $query = [
        'delegations_sort' => 'assistant', 'delegations_direction' => 'desc', 'requests_sort' => 'valid_until', 'requests_direction' => 'asc', 'delegations_q' => 'Cabang', 'requests_q' => 'Cabang',
    ];

    $this->actingAs($this->owner)->get('/staff/delegations?'.http_build_query($query))->assertInertia(fn (Assert $page) => $page
        ->where('delegations.links.next', fn (string $url) => collect(['delegations_page=2', 'delegations_sort=assistant', 'delegations_direction=desc', 'requests_sort=valid_until', 'delegations_q=Cabang', 'requests_q=Cabang'])
            ->every(fn (string $part) => str_contains($url, $part)))
        ->where('requests.links.next', fn (string $url) => collect(['requests_page=2', 'requests_sort=valid_until', 'requests_direction=asc', 'delegations_sort=assistant', 'delegations_q=Cabang', 'requests_q=Cabang'])
            ->every(fn (string $part) => str_contains($url, $part))));

    $query = ['my_delegations_sort' => 'doctor', 'my_delegations_direction' => 'desc', 'my_requests_sort' => 'branch', 'my_requests_direction' => 'asc', 'my_delegations_q' => 'Cabang', 'my_requests_q' => 'Cabang'];
    $this->actingAs($this->assistant)->get('/staff/delegations?'.http_build_query($query))->assertInertia(fn (Assert $page) => $page
        ->where('myDelegations.links.next', fn (string $url) => collect(['my_delegations_page=2', 'my_delegations_sort=doctor', 'my_requests_sort=branch', 'my_delegations_q=Cabang', 'my_requests_q=Cabang'])
            ->every(fn (string $part) => str_contains($url, $part)))
        ->where('myRequests.links.next', fn (string $url) => collect(['my_requests_page=2', 'my_requests_sort=branch', 'my_requests_direction=asc', 'my_delegations_sort=doctor', 'my_delegations_q=Cabang', 'my_requests_q=Cabang'])
            ->every(fn (string $part) => str_contains($url, $part))));
});

it('D-265: sort tidak memperluas cakupan; data dokter dan asisten lain tidak muncul', function () {
    $mine = ($this->delegation)($this->assistant, $this->west);
    $myRequest = ($this->request)($this->assistant, $this->west);
    $other = ($this->otherDoctor)('drg. Lain');
    $othersAssistant = User::factory()->assistantOf($other, $this->west)->withCurrentConsent()->create();
    ($this->delegation)($othersAssistant, $this->west, '2036-12-01 08:00:00', $other);
    ($this->request)($othersAssistant, $this->west, '2036-12-01 08:00:00', $other);

    expect(($this->ids)($this->owner, 'delegations', ['delegations_sort' => 'assistant']))->toBe([$mine->id])
        ->and(($this->ids)($this->owner, 'requests', ['requests_sort' => 'branch']))->toBe([$myRequest->id])
        ->and(($this->ids)($this->assistant, 'myDelegations', ['my_delegations_sort' => 'doctor']))->toBe([$mine->id])
        ->and(($this->ids)($this->assistant, 'myRequests', ['my_requests_sort' => 'branch']))->toBe([$myRequest->id]);
});

it('D-265, D-255: jumlah query dengan urutan aktif tidak tumbuh seiring jumlah baris (tanpa N+1)', function (string $viewer, array $sorts) {
    $user = $viewer === 'dokter' ? $this->owner : $this->assistant;
    foreach (range(1, ListPagination::PER_PAGE + 1) as $number) {
        $branch = $number % 2 === 0 ? $this->west : $this->east;
        ($this->delegation)($this->assistant, $branch);
        ($this->request)($this->assistant, $branch);
    }
    $countQueries = function (int $page) use ($user, $sorts): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($user)->get('/staff/delegations?'.http_build_query([
            ...$sorts, 'delegations_page' => $page, 'requests_page' => $page, 'my_delegations_page' => $page, 'my_requests_page' => $page,
        ]))->assertOk();

        return count(DB::getQueryLog());
    };

    $countQueries(1); // pemanasan: cache izin dimuat sekali per proses, bukan per baris

    expect($countQueries(1))->toBe($countQueries(2));
})->with([
    'dokter nama dan cabang' => ['dokter', ['delegations_sort' => 'assistant', 'requests_sort' => 'branch', 'delegations_direction' => 'desc', 'requests_direction' => 'desc']],
    'dokter berlaku sampai' => ['dokter', ['delegations_sort' => 'valid_until', 'requests_sort' => 'valid_until']],
    'asisten nama dan cabang' => ['asisten', ['my_delegations_sort' => 'doctor', 'my_requests_sort' => 'branch', 'my_delegations_direction' => 'desc']],
    'asisten berlaku sampai' => ['asisten', ['my_delegations_sort' => 'valid_until', 'my_requests_sort' => 'valid_until']],
]);
