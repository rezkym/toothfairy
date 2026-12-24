<?php

namespace App\Actions\Admin;

use App\Models\Clinic;
use App\Models\Treatment;
use App\Models\User;
use App\Support\DeadlockRetry;
use App\Support\TreatmentNameClash;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class UpdateTreatment
{
    /**
     * `code`, `branch_id`, dan `sort_order` tidak pernah berubah di sini. Nilai sama = tanpa tulis dan tanpa catatan; perubahan
     * dan catatan satu transaksi (data.md §6.3).
     *
     * @param  array<string, mixed>  $attributes
     */
    public function handle(Treatment $treatment, array $attributes, User $actor): Treatment
    {
        return DB::transaction(function () use ($treatment, $attributes, $actor): Treatment {
            Clinic::query()->orderBy('id')->lockForUpdate()->firstOrFail();

            $current = Treatment::query()->lockForUpdate()->findOrFail($treatment->id);
            $before = $current->auditValues();
            $current->fill(Arr::only($attributes, ['name', 'is_active']));
            if (! $current->isDirty()) {
                return $current;
            }

            if ($current->is_active) {
                TreatmentNameClash::find($current->name, $current->branch_id, $current->id)
                    ?->reject($current->isDirty('name') ? 'name' : 'is_active');
            }

            $current->save();
            activity('treatments')->causedBy($actor)->performedOn($current)->withProperties([
                'code' => $current->code, 'branch_id' => $current->branch_id, 'before' => $before, 'after' => $current->auditValues(),
            ])->log('update_treatment');

            return $current;
        }, DeadlockRetry::ATTEMPTS);
    }
}
