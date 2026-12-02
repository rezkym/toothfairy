<?php

use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalEditDelegationRequest;
use App\Models\User;
use App\Support\ListPagination;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-11-12 12:00:00', 'UTC'));
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->branch = Branch::factory()->create(['name' => 'Cabang Utama']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create(['name' => 'Asisten Satu']);
    $this->delegations = fn (int $count, array $attributes = []) => MedicalEditDelegation::factory()->count($count)->create([
        'doctor_id' => $this->doctor->id, 'assistant_user_id' => $this->assistant->id, 'branch_id' => $this->branch->id, ...$attributes,
    ]);
    $this->requests = fn (int $count, array $attributes = []) => MedicalEditDelegationRequest::factory()->count($count)->create([
        'doctor_id' => $this->doctor->id, 'assistant_user_id' => $this->assistant->id, 'branch_id' => $this->branch->id, ...$attributes,
    ]);
});

it('D-255: dokter — delegasi dan permintaan dipaginasi sendiri-sendiri dan tidak saling menimpa page', function () {
    ($this->delegations)(ListPagination::PER_PAGE + 1);
    ($this->requests)(ListPagination::PER_PAGE + 1);
    $this->actingAs($this->owner)->get('/staff/delegations')->assertInertia(fn (Assert $page) => $page
        ->has('delegations.data', ListPagination::PER_PAGE)->where('delegations.meta.total', ListPagination::PER_PAGE + 1)
        ->has('requests.data', ListPagination::PER_PAGE)->where('requests.meta.total', ListPagination::PER_PAGE + 1)
        ->where('delegations.links.next', fn (string $url) => str_contains($url, 'delegations_page=2'))
        ->where('requests.links.next', fn (string $url) => str_contains($url, 'requests_page=2')));
    $this->get('/staff/delegations?delegations_page=2')->assertInertia(fn (Assert $page) => $page
        ->has('delegations.data', 1)->where('delegations.meta.current_page', 2)
        ->has('requests.data', ListPagination::PER_PAGE)->where('requests.meta.current_page', 1)
        ->where('requests.links.next', fn (string $url) => str_contains($url, 'delegations_page=2') && str_contains($url, 'requests_page=2')));
});

it('D-255, D-333: dokter — cari mencari nama asisten dan cabang, bukan alasan permintaan (kunci per daftar)', function () {
    $other = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create(['name' => 'Budi Santoso']);
    $otherBranch = Branch::factory()->create(['name' => 'Cabang Barat']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id]);
    ($this->delegations)(2);
    $budi = MedicalEditDelegation::factory()->create(['doctor_id' => $this->doctor->id, 'assistant_user_id' => $other->id, 'branch_id' => $this->branch->id]);
    $west = MedicalEditDelegation::factory()->create(['doctor_id' => $this->doctor->id, 'assistant_user_id' => $this->assistant->id, 'branch_id' => $otherBranch->id]);
    ($this->requests)(2, ['reason' => 'Alasan rahasia saya']);
    $budiRequest = MedicalEditDelegationRequest::factory()->create(['doctor_id' => $this->doctor->id, 'assistant_user_id' => $other->id, 'branch_id' => $this->branch->id]);
    $get = fn (string $q) => $this->actingAs($this->owner)->get('/staff/delegations?'.http_build_query(['delegations_q' => $q, 'requests_q' => $q]));

    $get('Budi')->assertInertia(fn (Assert $page) => $page->where('delegations.data', fn ($rows) => collect($rows)->pluck('id')->all() === [$budi->id])
        ->where('requests.data', fn ($rows) => collect($rows)->pluck('id')->all() === [$budiRequest->id])->where('filters.delegations_q', 'Budi')->where('filters.requests_q', 'Budi'));
    $get('Barat')->assertInertia(fn (Assert $page) => $page->where('delegations.data', fn ($rows) => collect($rows)->pluck('id')->all() === [$west->id])->has('requests.data', 0));
    $get('rahasia')->assertInertia(fn (Assert $page) => $page->has('delegations.data', 0)->has('requests.data', 0));
});

it('D-255, D-333: dokter — kata cari lebih dari 100 karakter ditolak', function () {
    $this->actingAs($this->owner)->get('/staff/delegations?'.http_build_query(['delegations_q' => str_repeat('a', 101)]))->assertSessionHasErrors('delegations_q');
});

it('D-255, D-333: asisten — delegasi saya dan permintaan saya dipaginasi sendiri, cari mencari nama dokter dan cabang (kunci per daftar)', function () {
    ($this->delegations)(ListPagination::PER_PAGE + 1);
    ($this->requests)(ListPagination::PER_PAGE + 1);
    $this->actingAs($this->assistant)->get('/staff/delegations?my_delegations_page=2')->assertInertia(fn (Assert $page) => $page
        ->has('myDelegations.data', 1)->where('myDelegations.meta.current_page', 2)
        ->has('myRequests.data', ListPagination::PER_PAGE)->where('myRequests.meta.current_page', 1)
        ->where('myRequests.links.next', fn (string $url) => str_contains($url, 'my_requests_page=2') && str_contains($url, 'my_delegations_page=2')));
    $this->get('/staff/delegations?'.http_build_query(['my_delegations_q' => $this->doctor->display_name, 'my_requests_q' => $this->doctor->display_name]))->assertInertia(fn (Assert $page) => $page
        ->where('myDelegations.meta.total', ListPagination::PER_PAGE + 1)->where('myRequests.meta.total', ListPagination::PER_PAGE + 1));
    $this->get('/staff/delegations?my_delegations_q=Cabang+Utama')->assertInertia(fn (Assert $page) => $page->where('myDelegations.meta.total', ListPagination::PER_PAGE + 1));
    $this->get('/staff/delegations?my_delegations_q=tidak-ada&my_requests_q=tidak-ada')->assertInertia(fn (Assert $page) => $page->has('myDelegations.data', 0)->has('myRequests.data', 0));
});

it('D-255: audiens lain menerima daftar kosong berbentuk paginator', function () {
    $this->actingAs($this->owner)->get('/staff/delegations')->assertInertia(fn (Assert $page) => $page
        ->has('myDelegations.data', 0)->where('myDelegations.meta.total', 0)->has('myRequests.data', 0));
    $this->actingAs($this->assistant)->get('/staff/delegations')->assertInertia(fn (Assert $page) => $page
        ->has('delegations.data', 0)->where('delegations.meta.total', 0)->has('requests.data', 0));
});

it('D-255: jumlah query halaman delegasi tidak tumbuh seiring jumlah baris (dokter dan asisten)', function () {
    ($this->delegations)(ListPagination::PER_PAGE + 1);
    ($this->requests)(ListPagination::PER_PAGE + 1);
    $countQueries = function (User $actor, string $query): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($actor)->get('/staff/delegations?'.$query)->assertOk();

        return count(DB::getQueryLog());
    };

    $countQueries($this->owner, 'delegations_page=1&requests_page=1'); // pemanasan: cache izin dimuat sekali per proses
    $countQueries($this->assistant, 'my_delegations_page=1&my_requests_page=1');

    expect($countQueries($this->owner, 'delegations_page=1&requests_page=1'))->toBe($countQueries($this->owner, 'delegations_page=2&requests_page=2'))
        ->and($countQueries($this->assistant, 'my_delegations_page=1&my_requests_page=1'))->toBe($countQueries($this->assistant, 'my_delegations_page=2&my_requests_page=2'));
});

it('D-286, D-303: dokter — delegations_per_page dan requests_per_page memengaruhi daftarnya sendiri saja dan terbawa di tautan', function () {
    ($this->delegations)(25);
    ($this->requests)(25);

    $this->actingAs($this->owner)->get('/staff/delegations?delegations_per_page=20')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('delegations.data', 20)->where('delegations.meta.per_page', 20)->where('delegations.meta.total', 25)
        ->has('requests.data', ListPagination::PER_PAGE)->where('requests.meta.per_page', ListPagination::PER_PAGE)->where('requests.meta.total', 25));
    $this->get('/staff/delegations?requests_per_page=25')->assertInertia(fn (Assert $page) => $page
        ->has('requests.data', 25)->where('requests.meta.per_page', 25)->where('requests.meta.last_page', 1)
        ->has('delegations.data', ListPagination::PER_PAGE)->where('delegations.meta.per_page', ListPagination::PER_PAGE));
    $this->get('/staff/delegations?delegations_per_page=20&requests_per_page=40')->assertInertia(fn (Assert $page) => $page
        ->where('delegations.meta.per_page', 20)->where('requests.meta.per_page', 40)
        ->where('delegations.links.next', fn (string $url) => str_contains($url, 'delegations_per_page=20') && str_contains($url, 'requests_per_page=40')));
    // `per_page` polos bukan kunci halaman ini: tidak memengaruhi satu pun daftar.
    $this->get('/staff/delegations?per_page=50')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('delegations.meta.per_page', ListPagination::PER_PAGE)->where('requests.meta.per_page', ListPagination::PER_PAGE));
});

it('D-286, D-303: asisten — my_delegations_per_page dan my_requests_per_page memengaruhi daftarnya sendiri saja dan terbawa di tautan', function () {
    ($this->delegations)(25);
    ($this->requests)(25);

    $this->actingAs($this->assistant)->get('/staff/delegations?my_delegations_per_page=20')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('myDelegations.data', 20)->where('myDelegations.meta.per_page', 20)->where('myDelegations.meta.total', 25)
        ->has('myRequests.data', ListPagination::PER_PAGE)->where('myRequests.meta.per_page', ListPagination::PER_PAGE)->where('myRequests.meta.total', 25));
    $this->get('/staff/delegations?my_requests_per_page=25')->assertInertia(fn (Assert $page) => $page
        ->has('myRequests.data', 25)->where('myRequests.meta.per_page', 25)->where('myRequests.meta.last_page', 1)
        ->has('myDelegations.data', ListPagination::PER_PAGE)->where('myDelegations.meta.per_page', ListPagination::PER_PAGE));
    $this->get('/staff/delegations?my_delegations_per_page=20&my_requests_per_page=40')->assertInertia(fn (Assert $page) => $page
        ->where('myDelegations.meta.per_page', 20)->where('myRequests.meta.per_page', 40)
        ->where('myDelegations.links.next', fn (string $url) => str_contains($url, 'my_delegations_per_page=20') && str_contains($url, 'my_requests_per_page=40')));
    $this->get('/staff/delegations?per_page=50')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('myDelegations.meta.per_page', ListPagination::PER_PAGE)->where('myRequests.meta.per_page', ListPagination::PER_PAGE));
});

it('D-286, D-303: kunci jumlah baris di luar pilihan jatuh ke bawaan tanpa galat; bukan bilangan bulat ditolak validasi', function (string $key, string $prop, string $actor) {
    ($this->delegations)(ListPagination::PER_PAGE + 1);
    ($this->requests)(ListPagination::PER_PAGE + 1);

    foreach ([3, 51, 0] as $outside) {
        $this->actingAs($this->{$actor})->get("/staff/delegations?{$key}={$outside}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where("{$prop}.meta.per_page", ListPagination::PER_PAGE)->has("{$prop}.data", ListPagination::PER_PAGE), "{$key}={$outside}");
    }
    $this->from('/staff/delegations')->get("/staff/delegations?{$key}=abc")->assertRedirect('/staff/delegations')->assertSessionHasErrors($key);
})->with([
    ['delegations_per_page', 'delegations', 'owner'],
    ['requests_per_page', 'requests', 'owner'],
    ['my_delegations_per_page', 'myDelegations', 'assistant'],
    ['my_requests_per_page', 'myRequests', 'assistant'],
]);
