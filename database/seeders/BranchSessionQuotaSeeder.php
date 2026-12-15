<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\BranchSessionQuota;
use App\Support\BranchSessionQuotas;
use Illuminate\Database\Seeder;

/** Kuota sesi bawaan tiap cabang (kuota awal 5, batas 10); seed ulang mempertahankan nilai yang sudah diubah [D-624]. */
class BranchSessionQuotaSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Branch::query()->orderBy('id')->pluck('id') as $branchId) {
            BranchSessionQuota::query()->firstOrCreate(['branch_id' => $branchId], BranchSessionQuotas::defaults());
        }
    }
}
