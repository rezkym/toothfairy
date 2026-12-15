<?php

use App\Models\Branch;
use App\Models\BranchSessionQuota;
use App\Support\BranchSessionQuotas;

/*
| Satu pembaca kuota sesi cabang (PK-29, D-624): baris cabang bila ada, bila tidak bawaan dari config/clinic.php (cabang baru tidak
| membuat baris). Batas teknis kolom 65535 adalah konstanta bernama, bukan angka bisnis (D-626).
*/

it('D-624: cabang tanpa baris mendapat bawaan config/clinic.php (5 dan 10)', function () {
    $branch = Branch::factory()->create();

    expect(config('clinic.session_quota.initial_capacity'))->toBe(5)
        ->and(config('clinic.session_quota.max_capacity'))->toBe(10)
        ->and(BranchSessionQuotas::for($branch))->toBe(['initial_capacity' => 5, 'max_capacity' => 10])
        ->and(BranchSessionQuotas::for($branch->id))->toBe(['initial_capacity' => 5, 'max_capacity' => 10])
        ->and(BranchSessionQuotas::defaults())->toBe(['initial_capacity' => 5, 'max_capacity' => 10]);
    $this->assertDatabaseCount('branch_session_quotas', 0);
});

it('D-624: nilai bawaan mengikuti config, bukan angka tertulis di pembaca', function () {
    config(['clinic.session_quota.initial_capacity' => 3, 'clinic.session_quota.max_capacity' => 8]);

    expect(BranchSessionQuotas::for(Branch::factory()->create()))->toBe(['initial_capacity' => 3, 'max_capacity' => 8]);
});

it('D-624: cabang dengan baris mendapat nilai barisnya; cabang lain tetap bawaan', function () {
    $own = Branch::factory()->create();
    $other = Branch::factory()->create();
    BranchSessionQuota::factory()->create(['branch_id' => $own->id, 'initial_capacity' => 7, 'max_capacity' => 12]);

    expect(BranchSessionQuotas::for($own))->toBe(['initial_capacity' => 7, 'max_capacity' => 12])
        ->and(BranchSessionQuotas::for($other->id))->toBe(['initial_capacity' => 5, 'max_capacity' => 10])
        ->and(BranchSessionQuotas::resolve($own->sessionQuota))->toBe(['initial_capacity' => 7, 'max_capacity' => 12])
        ->and(BranchSessionQuotas::resolve(null))->toBe(['initial_capacity' => 5, 'max_capacity' => 10]);
});

it('D-626: batas teknis kolom adalah 65535', function () {
    expect(BranchSessionQuotas::COLUMN_LIMIT)->toBe(65535);
});
