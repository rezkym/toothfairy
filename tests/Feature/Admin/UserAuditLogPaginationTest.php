<?php

use App\Models\Branch;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Support\ListPagination;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/**
 * D-255, MT-T12.7b-01: `admin/users` dan `admin/audit-log` mengirim `links` (`prev`/`next` dari paginator, membawa query yang
 * berlaku); jumlah baris = `ListPagination::PER_PAGE`; tanpa N+1 (jumlah query tidak tumbuh seiring jumlah baris,
 * `preventLazyLoading` aktif di non-produksi). D-289: props `admin/users` berbentuk Resource collection `{data, meta, links}`
 * (tanpa `pagination`/`links` tingkat atas); D-286: bawaan 10 baris.
 */
beforeEach(function () {
    $this->superadmin = User::factory()->withCurrentConsent()->create(['name' => 'Zeta Superadmin', 'phone' => '6280000000001'])->assignRole('superadmin');
});

function paginationQueryCount(User $viewer, string $url): int
{
    test()->actingAs($viewer)->get($url)->assertOk(); // pemanasan: cache izin Spatie dimuat sekali, bukan per baris
    DB::enableQueryLog();
    test()->actingAs($viewer)->get($url)->assertOk();
    $count = count(DB::getQueryLog());
    DB::flushQueryLog();
    DB::disableQueryLog();

    return $count;
}

it('D-255, D-286, D-289: admin/users mengirim users.links prev/next dari paginator dengan q dan role terbawa', function () {
    User::factory()->count(ListPagination::PER_PAGE + 4)->create(['name' => 'Sari Pengguna'])->each->assignRole('assistant');

    $this->actingAs($this->superadmin)->get('/admin/users?q=Sari&role=assistant')
        ->assertInertia(fn (Assert $page) => $page->has('users.data', ListPagination::PER_PAGE)
            ->where('users.links.prev', null)
            ->where('users.links.next', fn (string $url) => str_contains($url, 'page=2') && str_contains($url, 'q=Sari') && str_contains($url, 'role=assistant'))
            ->where('filters', ['q' => 'Sari', 'role' => 'assistant'])->missing('links')->missing('pagination'));
    $this->get('/admin/users?q=Sari&role=assistant&page=2')
        ->assertInertia(fn (Assert $page) => $page->has('users.data', 4)->where('users.links.next', null)
            ->where('users.links.prev', fn (string $url) => str_contains($url, 'page=1') && str_contains($url, 'q=Sari')));
});

it('D-255, D-286: admin/users tanpa N+1 untuk Superadmin: jumlah query halaman 3 baris = halaman penuh 10 baris', function () {
    User::factory()->count(2)->create()->each->assignRole('assistant');
    $few = paginationQueryCount($this->superadmin, '/admin/users');

    User::factory()->count(30)->create()->each(fn (User $user) => $user->assignRole('doctor')->givePermissionTo('reports.view'));
    $many = paginationQueryCount($this->superadmin, '/admin/users');

    expect($many)->toBe($few);
});

it('D-255: admin/users tanpa N+1 untuk Admin cabang (policy per baris memakai relasi yang sudah dimuat)', function () {
    $branch = Branch::factory()->create(['clinic_id' => Clinic::factory()->create()->id]);
    $admin = User::factory()->withCurrentConsent()->create()->assignRole('admin');
    $admin->adminBranches()->attach($branch->id);
    $addDoctors = function (int $count) use ($branch): void {
        Doctor::factory()->count($count)->create()->each(fn (Doctor $doctor) => DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]));
    };

    $addDoctors(2);
    $few = paginationQueryCount($admin, '/admin/users');
    $addDoctors(20);
    $many = paginationQueryCount($admin, '/admin/users');

    expect($many)->toBe($few);
});

it('D-255, D-286: admin/audit-log mengirim links prev/next dengan filter terbawa dan per halaman = ListPagination::PER_PAGE', function () {
    foreach (range(1, ListPagination::PER_PAGE + 5) as $minute) {
        Activity::query()->create(['log_name' => 'auth', 'description' => 'login', 'created_at' => "2026-11-13 00:{$minute}:00", 'updated_at' => '2026-11-13 00:00:00']);
    }

    $this->actingAs($this->superadmin)->get('/admin/audit-log?log_name=auth')
        ->assertInertia(fn (Assert $page) => $page->has('logs.data', ListPagination::PER_PAGE)->where('logs.links.prev', null)
            ->where('logs.links.next', fn (string $url) => str_contains($url, 'page=2') && str_contains($url, 'log_name=auth')));
    $this->get('/admin/audit-log?log_name=auth&page=2')
        ->assertInertia(fn (Assert $page) => $page->has('logs.data', 5)->where('logs.links.next', null)
            ->where('logs.links.prev', fn (string $url) => str_contains($url, 'page=1') && str_contains($url, 'log_name=auth')));
});

it('D-255: admin/audit-log memuat pelaku secara batch: jumlah query tidak tumbuh dengan jumlah baris atau pelaku', function () {
    $log = fn (User $causer) => Activity::query()->create([
        'log_name' => 'auth', 'description' => 'login', 'causer_type' => $causer->getMorphClass(), 'causer_id' => $causer->id,
        'created_at' => '2026-11-13 00:00:00', 'updated_at' => '2026-11-13 00:00:00',
    ]);
    User::factory()->count(2)->create()->each($log);
    $few = paginationQueryCount($this->superadmin, '/admin/audit-log');

    User::factory()->count(18)->create()->each($log);
    $many = paginationQueryCount($this->superadmin, '/admin/audit-log');

    expect($many)->toBe($few);
});
