<?php

namespace App\Actions\Admin;

use App\Models\Clinic;
use App\Models\Treatment;
use App\Support\DeadlockRetry;
use App\Support\TreatmentNameClash;
use Illuminate\Support\Facades\DB;

class SyncBuiltInTreatments
{
    /**
     * Menambah tindakan bawaan yang kodenya belum ada; yang sudah ada tidak disentuh. Nama yang sudah dipakai tindakan aktif lain
     * membuat bawaan barunya masuk nonaktif (spec-bank-tindakan.md §7). Data bawaan tidak menulis catatan aktivitas.
     *
     * @param  list<array{code: string, name: string}>  $items  sudah diperiksa pembaca berkas
     * @return list<array{name: string, branchNames: string|null}> yang masuk nonaktif; `branchNames` null = dipakai tindakan semua cabang
     */
    public function handle(array $items): array
    {
        return DB::transaction(function () use ($items): array {
            Clinic::query()->orderBy('id')->lockForUpdate()->firstOrFail();

            $codes = Treatment::query()->whereNotNull('code')->pluck('code')->all();
            $lastOrder = Treatment::query()->lockForUpdate()->max('sort_order');
            $order = $lastOrder === null ? 0 : (int) $lastOrder + 1;
            $clashes = [];

            foreach ($items as $item) {
                if (in_array($item['code'], $codes, true)) {
                    continue;
                }

                $clash = TreatmentNameClash::find($item['name'], null);
                Treatment::query()->create([
                    'code' => $item['code'],
                    'branch_id' => null,
                    'name' => $item['name'],
                    'sort_order' => $order++,
                    'is_active' => $clash === null,
                ]);
                if ($clash !== null) {
                    $clashes[] = ['name' => $item['name'], 'branchNames' => $clash->branchNames];
                }
            }

            return $clashes;
        }, DeadlockRetry::ATTEMPTS);
    }
}
