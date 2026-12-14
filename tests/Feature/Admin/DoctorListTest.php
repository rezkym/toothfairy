<?php

use App\Enums\AssignmentStatus;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Support\ListPagination;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * D-255, MT-T12.7b-01: `admin/doctors` (Superadmin dan Admin cabang) berpaginasi di server (`{data, links, meta}`), bisa dicari
 * lewat `q` (nama tampil dan nama akun; cabang tidak dicari), urut ID, tanpa N+1 (termasuk `branchAdminIndex`), dan lingkup data
 * Admin cabang tidak berubah (hanya cabangnya; `q` tidak membuka dokter atau cabang lain, D-244 P6).
 */
beforeEach(function () {
    $this->clinic = Clinic::factory()->create();
    $this->own = Branch::factory()->for($this->clinic)->create(['name' => 'Cabang Milik Admin']);
    $this->other = Branch::factory()->for($this->clinic)->create(['name' => 'Cabang Lain']);
    $this->superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->admin = User::factory()->withCurrentConsent()->create()->assignRole('admin');
    $this->admin->adminBranches()->attach($this->own->id);
});

function doctorWithPairs(array $branches, array $attributes = []): Doctor
{
    $doctor = Doctor::factory()->create($attributes);
    foreach ($branches as $branch) {
        DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    }

    return $doctor;
}

function doctorListQueryCount(User $viewer, string $url = '/admin/doctors'): int
{
    test()->actingAs($viewer)->get($url)->assertOk(); // pemanasan cache izin
    DB::enableQueryLog();
    test()->actingAs($viewer)->get($url)->assertOk();
    $count = count(DB::getQueryLog());
    DB::flushQueryLog();
    DB::disableQueryLog();

    return $count;
}

it('D-255, D-286: Superadmin: dokter berpaginasi per ListPagination::PER_PAGE urut ID dengan links, meta, dan filters', function () {
    $doctors = collect(range(1, ListPagination::PER_PAGE + 5))->map(fn () => doctorWithPairs([$this->own]));

    $this->actingAs($this->superadmin)->get('/admin/doctors')
        ->assertInertia(fn (Assert $page) => $page->has('doctors.data', ListPagination::PER_PAGE)
            ->where('doctors.data.0.id', $doctors[0]->id)->where('doctors.data.'.(ListPagination::PER_PAGE - 1).'.id', $doctors[ListPagination::PER_PAGE - 1]->id)
            ->where('doctors.meta.total', ListPagination::PER_PAGE + 5)->where('doctors.links.prev', null)
            ->where('doctors.links.next', fn (string $url) => str_contains($url, 'page=2'))
            ->where('filters', ['q' => null])->where('can_manage_all', true)->has('branches', 2));
    $this->get('/admin/doctors?page=2')->assertInertia(fn (Assert $page) => $page->has('doctors.data', 5)->where('doctors.data.0.id', $doctors[ListPagination::PER_PAGE]->id));
});

it('D-255: Superadmin: q mencocokkan nama tampil dan nama akun tanpa membedakan huruf besar kecil; wildcard LIKE apa adanya', function () {
    $byDisplay = doctorWithPairs([$this->own], ['display_name' => 'drg. Melati Sari']);
    $byAccount = Doctor::factory()->for(User::factory()->create(['name' => 'Budi Melati']), 'user')->create(['display_name' => 'drg. Budi']);
    doctorWithPairs([$this->own], ['display_name' => 'drg. Mawar']);

    $this->actingAs($this->superadmin)->get('/admin/doctors?q=melati')
        ->assertInertia(fn (Assert $page) => $page->has('doctors.data', 2)->where('doctors.data.0.id', $byDisplay->id)
            ->where('doctors.data.1.id', $byAccount->id)->where('filters', ['q' => 'melati']));
    foreach (['%', '_', 'M_lati'] as $wildcard) {
        $this->get('/admin/doctors?'.http_build_query(['q' => $wildcard]))->assertInertia(fn (Assert $page) => $page->has('doctors.data', 0));
    }
});

it('D-255: q tidak mencari nama cabang', function () {
    doctorWithPairs([$this->own], ['display_name' => 'drg. Anggrek']);

    $this->actingAs($this->superadmin)->get('/admin/doctors?q=Milik')->assertInertia(fn (Assert $page) => $page->has('doctors.data', 0));
});

it('D-255: q lebih dari 100 karakter atau larik ditolak 422', function (mixed $value) {
    $this->actingAs($this->superadmin)->getJson('/admin/doctors?'.http_build_query(['q' => $value]))
        ->assertUnprocessable()->assertJsonValidationErrors('q');
})->with(['terlalu panjang' => [str_repeat('a', 101)], 'larik' => [['a']]]);

it('D-255: Superadmin tanpa N+1: cabang aktif per dokter dan jumlah asisten tidak menambah query', function () {
    $build = function (int $count): void {
        foreach (range(1, $count) as $ignored) {
            $doctor = doctorWithPairs([$this->own, $this->other]);
            DoctorAssistantAssignment::factory()->for($doctor)->for($this->own)->create(['status' => AssignmentStatus::Active, 'configured_at' => now()]);
        }
    };
    $build(2);
    $few = doctorListQueryCount($this->superadmin);
    $build(20);

    expect(doctorListQueryCount($this->superadmin))->toBe($few);
});

it('D-255, D-244 P6, D-286, D-628: Admin cabang: berpaginasi, hanya dokter dan cabang miliknya, jumlah asisten hanya cabangnya', function () {
    $doctors = collect(range(1, ListPagination::PER_PAGE + 2))->map(fn () => doctorWithPairs([$this->own, $this->other]));
    doctorWithPairs([$this->other], ['display_name' => 'drg. Hanya Cabang Lain']);
    DoctorAssistantAssignment::factory()->for($doctors[0])->for($this->own)->create(['status' => AssignmentStatus::Active, 'configured_at' => now()]);
    DoctorAssistantAssignment::factory()->for($doctors[0])->for($this->other)->create(['status' => AssignmentStatus::Active, 'configured_at' => now()]);

    $response = $this->actingAs($this->admin)->get('/admin/doctors')
        ->assertInertia(fn (Assert $page) => $page->has('doctors.data', ListPagination::PER_PAGE)
            ->where('doctors.meta.total', ListPagination::PER_PAGE + 2)->where('doctors.data.0.id', $doctors[0]->id)->where('doctors.data.0.assistants_count', 1)
            ->where('doctors.data.0.branches', [['id' => $this->own->id, 'name' => 'Cabang Milik Admin', 'practice_active' => true]])
            ->where('doctors.links.next', fn (string $url) => str_contains($url, 'page=2'))->where('can_manage_all', false)
            // D-628: pilihan cabang Admin = cabang aktif yang ia pegang (dulu kosong); cabang lain tidak bocor.
            ->where('branches', [['id' => $this->own->id, 'name' => 'Cabang Milik Admin']]));

    expect($response->getContent())->not->toContain('Cabang Lain')->not->toContain('Hanya Cabang Lain');
    $this->get('/admin/doctors?page=2')->assertInertia(fn (Assert $page) => $page->has('doctors.data', 2));
});

it('D-255, D-244 P6: Admin cabang: q hanya di dalam lingkup cabangnya dan tidak membuka dokter cabang lain', function () {
    $mine = doctorWithPairs([$this->own], ['display_name' => 'drg. Melati Milik']);
    doctorWithPairs([$this->other], ['display_name' => 'drg. Melati Orang Lain']);

    $this->actingAs($this->admin)->get('/admin/doctors?q=Melati')
        ->assertInertia(fn (Assert $page) => $page->has('doctors.data', 1)->where('doctors.data.0.id', $mine->id)->where('doctors.meta.total', 1));
});

it('D-255, D-244 P6: Admin cabang tanpa N+1 (pasangan, jumlah asisten, dan dokter dimuat batch)', function () {
    $build = function (int $count): void {
        foreach (range(1, $count) as $ignored) {
            $doctor = doctorWithPairs([$this->own, $this->other]);
            DoctorAssistantAssignment::factory()->for($doctor)->for($this->own)->create(['status' => AssignmentStatus::Active, 'configured_at' => now()]);
        }
    };
    $build(2);
    $few = doctorListQueryCount($this->admin);
    $build(20);

    expect(doctorListQueryCount($this->admin))->toBe($few);
});
