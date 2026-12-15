<?php

use App\Models\Branch;
use App\Models\BranchSessionQuota;
use Database\Seeders\BranchSessionQuotaSeeder;
use Database\Seeders\DatabaseSeeder;

/*
| Seeder kuota per cabang (PK-29, D-624; domains/11-admin-settings/data.md §5): tiap cabang mendapat 5 dan 10 lewat firstOrCreate,
| seed ulang mempertahankan nilai yang sudah diubah. Kuota global tidak lagi di-seed (D-623).
*/

it('D-624: setiap cabang mendapat kuota awal 5 dan batas 10', function () {
    Branch::factory()->count(2)->create();

    $this->seed(BranchSessionQuotaSeeder::class);

    $this->assertDatabaseCount('branch_session_quotas', 2);
    foreach (BranchSessionQuota::all() as $quota) {
        expect([$quota->initial_capacity, $quota->max_capacity, $quota->updated_by_user_id])->toBe([5, 10, null]);
    }
});

it('D-624: seed ulang tidak menggandakan dan mempertahankan nilai yang sudah diubah', function () {
    $branch = Branch::factory()->create();
    $this->seed(BranchSessionQuotaSeeder::class);
    BranchSessionQuota::query()->where('branch_id', $branch->id)->update(['initial_capacity' => 8, 'max_capacity' => 12]);

    $this->seed(BranchSessionQuotaSeeder::class);

    $this->assertDatabaseCount('branch_session_quotas', 1);
    expect(BranchSessionQuota::query()->sole()->only(['initial_capacity', 'max_capacity']))->toBe(['initial_capacity' => 8, 'max_capacity' => 12]);
});

it('D-623, D-624: DatabaseSeeder mengisi kuota cabang pilot dan tidak membuat pengaturan kuota global', function () {
    $this->seed(DatabaseSeeder::class);

    $this->assertDatabaseCount('branch_session_quotas', 1);
    $this->assertDatabaseCount('system_settings', 0);
    $this->assertDatabaseMissing('system_settings', ['key' => 'default_session_capacity']);
});
