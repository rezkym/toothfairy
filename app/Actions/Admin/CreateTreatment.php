<?php

namespace App\Actions\Admin;

use App\Models\Clinic;
use App\Models\Treatment;
use App\Models\User;
use App\Support\DeadlockRetry;
use App\Support\TreatmentNameClash;
use Illuminate\Support\Facades\DB;

class CreateTreatment
{
    /**
     * Tindakan baru selalu aktif dan di urutan terakhir; simpanan dan catatan satu transaksi (data.md §6.3).
     *
     * @param  array<string, mixed>  $attributes  `name` dan, untuk tindakan cabang, `branch_id`
     */
    public function handle(array $attributes, User $actor): Treatment
    {
        return DB::transaction(function () use ($attributes, $actor): Treatment {
            // Kunci ini membuat semua perubahan nama bergiliran; tabel tindakan yang kosong tidak dapat dikunci.
            Clinic::query()->orderBy('id')->lockForUpdate()->firstOrFail();

            $name = (string) $attributes['name'];
            $branchId = isset($attributes['branch_id']) ? (int) $attributes['branch_id'] : null;
            TreatmentNameClash::find($name, $branchId)?->reject('name');

            $lastOrder = Treatment::query()->lockForUpdate()->max('sort_order');
            $treatment = Treatment::query()->create([
                'code' => null,
                'branch_id' => $branchId,
                'name' => $name,
                'sort_order' => $lastOrder === null ? 0 : (int) $lastOrder + 1,
                'is_active' => true,
            ]);

            activity('treatments')->causedBy($actor)->performedOn($treatment)->withProperties([
                'code' => null, 'branch_id' => $treatment->branch_id, 'before' => null, 'after' => $treatment->auditValues(),
            ])->log('create_treatment');

            return $treatment;
        }, DeadlockRetry::ATTEMPTS);
    }
}
