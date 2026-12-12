<?php

namespace App\Actions\Admin;

use App\Models\ToothCondition;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateToothCondition
{
    /** Panjang kolom `tooth_conditions.code` (domains/07-odontogram/data.md §1.1). */
    private const CODE_MAX_LENGTH = 40;

    /** Dasar `code` bila label tidak menyisakan huruf/angka [D-215]. */
    private const FALLBACK_CODE = 'kondisi';

    /** @param array<string, mixed> $attributes */
    public function handle(array $attributes, User $actor): ToothCondition
    {
        return DB::transaction(function () use ($attributes, $actor): ToothCondition {
            $attributes = Arr::only($attributes, ['label', 'symbol', 'color', 'is_active']);
            $sortOrder = ToothCondition::query()->lockForUpdate()->max('sort_order');
            $condition = ToothCondition::query()->create([
                'code' => $this->uniqueCode((string) $attributes['label']),
                'label' => $attributes['label'],
                'symbol' => $attributes['symbol'] ?? null,
                'color' => isset($attributes['color']) ? strtoupper((string) $attributes['color']) : null,
                'sort_order' => $sortOrder === null ? 0 : (int) $sortOrder + 1,
                'is_active' => $attributes['is_active'] ?? true,
            ])->refresh();

            activity('tooth-conditions')->causedBy($actor)->performedOn($condition)->withProperties([
                'code' => $condition->code, 'before' => null, 'after' => $condition->auditValues(),
            ])->log('create_tooth_condition');

            return $condition;
        });
    }

    /** `code` dari label (huruf kecil ASCII, selain huruf/angka menjadi `_`, maks 40); bentrok diberi akhiran `_2`, `_3`, ... tanpa melewati batas panjang. */
    private function uniqueCode(string $label): string
    {
        $slug = Str::of($label)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->toString();
        $base = rtrim(substr($slug, 0, self::CODE_MAX_LENGTH), '_');
        $base = $base === '' ? self::FALLBACK_CODE : $base;
        $taken = ToothCondition::query()->lockForUpdate()->pluck('code')->all();

        $code = $base;
        for ($number = 2; in_array($code, $taken, true); $number++) {
            $suffix = '_'.$number;
            $code = rtrim(substr($base, 0, self::CODE_MAX_LENGTH - strlen($suffix)), '_').$suffix;
        }

        return $code;
    }
}
