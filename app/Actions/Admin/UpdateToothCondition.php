<?php

namespace App\Actions\Admin;

use App\Models\ToothCondition;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class UpdateToothCondition
{
    /**
     * `code` dan `sort_order` tidak pernah berubah di sini [D-215]. Nilai sama = tanpa write dan tanpa audit;
     * perubahan dan audit satu transaksi (gagal audit = rollback).
     *
     * @param  array<string, mixed>  $attributes
     */
    public function handle(ToothCondition $toothCondition, array $attributes, User $actor): ToothCondition
    {
        return DB::transaction(function () use ($toothCondition, $attributes, $actor): ToothCondition {
            $condition = ToothCondition::query()->lockForUpdate()->findOrFail($toothCondition->id);
            $before = $condition->auditValues();
            $changes = Arr::only($attributes, ['label', 'symbol', 'color', 'is_active']);
            if (isset($changes['color'])) {
                $changes['color'] = strtoupper((string) $changes['color']);
            }

            $condition->fill($changes);
            if (! $condition->isDirty()) {
                return $condition;
            }

            $condition->save();
            activity('tooth-conditions')->causedBy($actor)->performedOn($condition)->withProperties([
                'code' => $condition->code, 'before' => $before, 'after' => $condition->auditValues(),
            ])->log('update_tooth_condition');

            return $condition;
        });
    }
}
