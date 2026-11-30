<?php

use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorAssistantInvite;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Support\ListPagination;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->branch = Branch::factory()->create(['name' => 'Cabang Utama']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->assignments = fn (int $count) => collect(range(1, $count))->shuffle()->map(fn (int $number) => DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'assistant_user_id' => User::factory()->create(['name' => sprintf('Asisten %02d', $number)])->id,
    ]));
    $this->invites = fn (int $count, ?Branch $branch = null) => DoctorAssistantInvite::factory()->count($count)->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => ($branch ?? $this->branch)->id,
    ]);
});

it('D-255, D-286: asisten dan undangan dipaginasi sendiri; asisten urut nama A-Z lalu id, undangan terbaru dulu', function () {
    ($this->assignments)(ListPagination::PER_PAGE + 1);
    $invites = ($this->invites)(ListPagination::PER_PAGE + 1);
    $this->actingAs($this->owner)->get('/staff/assistants')->assertInertia(fn (Assert $page) => $page
        ->has('assistants.data', ListPagination::PER_PAGE)->where('assistants.meta.total', ListPagination::PER_PAGE + 1)
        ->where('assistants.data.0.name', 'Asisten 01')->where('assistants.data.'.(ListPagination::PER_PAGE - 1).'.name', sprintf('Asisten %02d', ListPagination::PER_PAGE))
        ->has('invites.data', ListPagination::PER_PAGE)->where('invites.data.0.id', $invites->last()->id)
        ->where('assistants.links.next', fn (string $url) => str_contains($url, 'assistants_page=2'))
        ->where('invites.links.next', fn (string $url) => str_contains($url, 'invites_page=2')));
    $this->get('/staff/assistants?invites_page=2')->assertInertia(fn (Assert $page) => $page
        ->has('invites.data', 1)->where('invites.data.0.id', $invites->first()->id)->where('invites.meta.current_page', 2)
        ->where('assistants.meta.current_page', 1)->has('assistants.data', ListPagination::PER_PAGE));
});

it('D-286: asisten dan undangan punya kunci jumlah baris sendiri (assistants_per_page, invites_per_page) yang tidak saling memengaruhi', function () {
    ($this->assignments)(25);
    ($this->invites)(25);

    $this->actingAs($this->owner)->get('/staff/assistants?assistants_per_page=20')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('assistants.data', 20)->where('assistants.meta.per_page', 20)->where('assistants.meta.total', 25)
        ->has('invites.data', ListPagination::PER_PAGE)->where('invites.meta.per_page', ListPagination::PER_PAGE)->where('invites.meta.total', 25));
    $this->get('/staff/assistants?invites_per_page=25')->assertInertia(fn (Assert $page) => $page
        ->has('invites.data', 25)->where('invites.meta.per_page', 25)->where('invites.meta.last_page', 1)
        ->has('assistants.data', ListPagination::PER_PAGE)->where('assistants.meta.per_page', ListPagination::PER_PAGE));
    $this->get('/staff/assistants?assistants_per_page=20&invites_per_page=40')->assertInertia(fn (Assert $page) => $page
        ->where('assistants.meta.per_page', 20)->where('invites.meta.per_page', 40)
        ->where('assistants.links.next', fn (string $url) => str_contains($url, 'assistants_per_page=20') && str_contains($url, 'invites_per_page=40')));
    // `per_page` polos bukan kunci halaman ini: tidak memengaruhi satu pun daftar.
    $this->get('/staff/assistants?per_page=50')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('assistants.meta.per_page', ListPagination::PER_PAGE)->where('invites.meta.per_page', ListPagination::PER_PAGE));
});

it('D-286: assistants_per_page di luar pilihan jatuh ke bawaan tanpa galat; bukan bilangan bulat ditolak validasi', function (string $key) {
    ($this->assignments)(ListPagination::PER_PAGE + 1);
    ($this->invites)(ListPagination::PER_PAGE + 1);
    $listKey = str_replace('_per_page', '', $key);

    foreach ([3, 51, 0] as $outside) {
        $this->actingAs($this->owner)->get("/staff/assistants?{$key}={$outside}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where("{$listKey}.meta.per_page", ListPagination::PER_PAGE)->has("{$listKey}.data", ListPagination::PER_PAGE), "{$key}={$outside}");
    }
    $this->from('/staff/assistants')->get("/staff/assistants?{$key}=abc")->assertRedirect('/staff/assistants')->assertSessionHasErrors($key);
})->with(['assistants_per_page', 'invites_per_page']);

it('D-255: q mencari nama asisten dan cabang pada asisten, cabang saja pada undangan (kode tersamar tidak dicari)', function () {
    ($this->assignments)(2);
    $west = Branch::factory()->create(['name' => 'Cabang Barat']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $west->id]);
    $westAssignment = DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $west->id, 'assistant_user_id' => User::factory()->create(['name' => 'Rina Wijaya'])->id,
    ]);
    ($this->invites)(2);
    $westInvite = ($this->invites)(1, $west)->first();
    $get = fn (string $q) => $this->actingAs($this->owner)->get('/staff/assistants?'.http_build_query(['q' => $q]));

    $get('Rina')->assertInertia(fn (Assert $page) => $page->where('assistants.data', fn ($rows) => collect($rows)->pluck('id')->all() === [$westAssignment->id])
        ->has('invites.data', 0)->where('filters.q', 'Rina'));
    $get('Barat')->assertInertia(fn (Assert $page) => $page->has('assistants.data', 1)->where('invites.data', fn ($rows) => collect($rows)->pluck('id')->all() === [$westInvite->id]));
    $get('********')->assertInertia(fn (Assert $page) => $page->has('assistants.data', 0)->has('invites.data', 0));
});

it('D-255: q lebih dari 100 karakter ditolak', function () {
    $this->actingAs($this->owner)->get('/staff/assistants?'.http_build_query(['q' => str_repeat('a', 101)]))->assertSessionHasErrors('q');
});

it('D-255: jumlah query halaman asisten tidak tumbuh seiring jumlah baris (tanpa N+1)', function () {
    ($this->assignments)(ListPagination::PER_PAGE + 1);
    ($this->invites)(ListPagination::PER_PAGE + 1);
    $countQueries = function (int $page): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/staff/assistants?assistants_page='.$page.'&invites_page='.$page)->assertOk();

        return count(DB::getQueryLog());
    };
    $this->actingAs($this->owner);

    $countQueries(1); // pemanasan: cache izin dimuat sekali per proses, bukan per baris

    expect($countQueries(1))->toBe($countQueries(2));
});
