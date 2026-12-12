<?php

use App\Actions\Admin\ListConsentTexts;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ConsentText;
use App\Models\User;
use App\Support\ListPagination;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * D-255, MT-T12.7b-01: `admin/branches` dan `admin/consent-texts` berpaginasi di server (paginator Resource `{data, links, meta}`),
 * bisa dicari lewat `q` (cabang: nama dan alamat; teks persetujuan: judul, angka murni = nomor versi persis), urutan deterministik,
 * tanpa N+1; `new_version_target_id` dihitung server (versi aktif, bila tidak ada versi terbesar) agar tidak bergantung pada halaman.
 */
beforeEach(function () {
    // D-547: teks persetujuan factory berversi sesuai urutan aplikasi (1, 2, ...). Teks milik fixture pengguna diberi versi
    // eksplisit tinggi agar tidak bentrok dengan versi eksplisit rendah yang dibuat tiap test di bawah.
    ConsentText::factory()->create(['version' => 900, 'is_active' => true]);
    $this->superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->clinic = Clinic::factory()->create();
});

function listQueryCount(User $viewer, string $url): int
{
    test()->actingAs($viewer)->get($url)->assertOk(); // pemanasan cache izin
    DB::enableQueryLog();
    test()->actingAs($viewer)->get($url)->assertOk();
    $count = count(DB::getQueryLog());
    DB::flushQueryLog();
    DB::disableQueryLog();

    return $count;
}

it('D-255, D-286: admin/branches berpaginasi per ListPagination::PER_PAGE urut ID dengan links dan meta', function () {
    $branches = Branch::factory()->count(ListPagination::PER_PAGE + 5)->for($this->clinic)->create();

    $this->actingAs($this->superadmin)->get('/admin/branches')
        ->assertInertia(fn (Assert $page) => $page->has('branches.data', ListPagination::PER_PAGE)
            ->where('branches.data.0.id', $branches[0]->id)->where('branches.data.'.(ListPagination::PER_PAGE - 1).'.id', $branches[ListPagination::PER_PAGE - 1]->id)
            ->where('branches.meta.total', ListPagination::PER_PAGE + 5)->where('branches.meta.last_page', 2)->where('branches.links.prev', null)
            ->where('branches.links.next', fn (string $url) => str_contains($url, 'page=2'))->where('filters', ['q' => null]));
    $this->get('/admin/branches?page=2')->assertInertia(fn (Assert $page) => $page->has('branches.data', 5)->where('branches.data.0.id', $branches[ListPagination::PER_PAGE]->id));
});

it('D-255: admin/branches cari q mencocokkan nama dan alamat tanpa membedakan huruf besar kecil; wildcard LIKE apa adanya', function () {
    $byName = Branch::factory()->for($this->clinic)->create(['name' => 'Cabang Melati', 'address' => 'Jl. Satu']);
    $byAddress = Branch::factory()->for($this->clinic)->create(['name' => 'Cabang Kedua', 'address' => 'Jl. MELATI Raya 9']);
    Branch::factory()->for($this->clinic)->create(['name' => 'Cabang Mawar', 'address' => null]);

    $this->actingAs($this->superadmin)->get('/admin/branches?q=melati')
        ->assertInertia(fn (Assert $page) => $page->has('branches.data', 2)->where('branches.data.0.id', $byName->id)
            ->where('branches.data.1.id', $byAddress->id)->where('filters', ['q' => 'melati']));
    foreach (['%', '_', 'M_lati'] as $wildcard) {
        $this->get('/admin/branches?'.http_build_query(['q' => $wildcard]))->assertInertia(fn (Assert $page) => $page->has('branches.data', 0));
    }
});

it('D-255: admin/branches q hanya dalam lingkup Admin cabang; q tidak membuka cabang lain', function () {
    $own = Branch::factory()->for($this->clinic)->create(['name' => 'Melati Milik Admin']);
    Branch::factory()->for($this->clinic)->create(['name' => 'Melati Cabang Lain']);
    $admin = User::factory()->withCurrentConsent()->create()->assignRole('admin');
    $admin->adminBranches()->attach($own->id);

    $this->actingAs($admin)->get('/admin/branches?q=Melati')
        ->assertInertia(fn (Assert $page) => $page->has('branches.data', 1)->where('branches.data.0.id', $own->id)->where('branches.meta.total', 1));
});

it('D-255: admin/branches q lebih dari 100 karakter atau berupa larik ditolak 422', function (mixed $value) {
    $this->actingAs($this->superadmin)->getJson('/admin/branches?'.http_build_query(['q' => $value]))
        ->assertUnprocessable()->assertJsonValidationErrors('q');
})->with(['terlalu panjang' => [str_repeat('a', 101)], 'larik' => [['a']]]);

it('D-255: admin/branches tanpa N+1 (BranchResource hanya kolom sendiri): jumlah query tetap', function () {
    Branch::factory()->count(2)->for($this->clinic)->create();
    $few = listQueryCount($this->superadmin, '/admin/branches');
    Branch::factory()->count(25)->for($this->clinic)->create();

    expect(listQueryCount($this->superadmin, '/admin/branches'))->toBe($few);
});

it('D-255, D-286: admin/consent-texts berpaginasi urut jenis lalu versi terbesar, tanpa body, dengan links dan meta', function () {
    foreach (range(1, ListPagination::PER_PAGE + 5) as $version) {
        ConsentText::factory()->create(['version' => $version, 'title' => "Versi {$version}"]);
    }
    $versions = ConsentText::query()->orderByDesc('version')->pluck('version'); // termasuk teks persetujuan milik fixture pengguna

    $this->actingAs($this->superadmin)->get('/admin/consent-texts')
        ->assertInertia(fn (Assert $page) => $page->has('consentTexts.data', ListPagination::PER_PAGE)
            ->where('consentTexts.data.0.version', $versions[0])->where('consentTexts.data.'.(ListPagination::PER_PAGE - 1).'.version', $versions[ListPagination::PER_PAGE - 1])->missing('consentTexts.data.0.body')
            ->where('consentTexts.meta.total', $versions->count())->where('consentTexts.links.next', fn (string $url) => str_contains($url, 'page=2'))
            ->where('filters', ['q' => null]));
});

it('D-255: admin/consent-texts cari q: judul; angka murni juga cocok nomor versi persis', function () {
    $byTitle = ConsentText::factory()->create(['version' => 1, 'title' => 'Kebijakan Privasi Klinik']);
    $byVersion = ConsentText::factory()->create(['version' => 12, 'title' => 'Judul Lain']);
    ConsentText::factory()->create(['version' => 2, 'title' => 'Judul Ketiga 12 bulan']);

    $this->actingAs($this->superadmin)->get('/admin/consent-texts?q=privasi')
        ->assertInertia(fn (Assert $page) => $page->has('consentTexts.data', 1)->where('consentTexts.data.0.id', $byTitle->id));
    $this->get('/admin/consent-texts?q=12')
        ->assertInertia(fn (Assert $page) => $page->has('consentTexts.data', 2)->where('consentTexts.data.0.id', $byVersion->id)->where('filters', ['q' => '12']));
    $this->get('/admin/consent-texts?q=1')
        ->assertInertia(fn (Assert $page) => $page->where('consentTexts.data', fn ($rows) => collect($rows)->pluck('id')->contains($byTitle->id)));
});

it('D-216 a, D-255: new_version_target_id = versi aktif walau ada di halaman 2', function () {
    $active = ConsentText::query()->where('is_active', true)->firstOrFail(); // teks persetujuan fixture pengguna (harus tetap aktif)
    $active->update(['version' => 1]);
    foreach (range(2, 25) as $version) {
        ConsentText::factory()->create(['version' => $version]);
    }

    $this->actingAs($this->superadmin)->get('/admin/consent-texts')
        ->assertInertia(fn (Assert $page) => $page->where('consentTexts.data', fn ($rows) => ! collect($rows)->pluck('id')->contains($active->id))
            ->where('new_version_target_id', $active->id));
});

it('D-216 a: ListConsentTexts::newVersionTargetId tanpa versi aktif = versi terbesar; tanpa versi = null', function () {
    ConsentText::factory()->create(['version' => 3]);
    ConsentText::factory()->create(['version' => 9]);
    ConsentText::query()->update(['is_active' => false]);
    $latest = ConsentText::query()->orderByDesc('version')->firstOrFail();

    expect(app(ListConsentTexts::class)->newVersionTargetId())->toBe($latest->id);

    DB::table('consents')->delete();
    ConsentText::query()->delete();
    expect(app(ListConsentTexts::class)->newVersionTargetId())->toBeNull();
});

it('D-255: admin/consent-texts tanpa N+1: jumlah query tetap', function () {
    ConsentText::factory()->count(2)->create();
    $few = listQueryCount($this->superadmin, '/admin/consent-texts');
    ConsentText::factory()->count(25)->create();

    expect(listQueryCount($this->superadmin, '/admin/consent-texts'))->toBe($few);
});
