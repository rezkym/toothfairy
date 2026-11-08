<?php

namespace App\Actions\Admin;

use App\Models\Branch;
use App\Models\Clinic;
use Illuminate\Support\Arr;

class CreateBranch
{
    /** @param array<string, mixed> $attributes */
    public function handle(array $attributes): Branch
    {
        return Branch::query()->create([
            ...Arr::only($attributes, ['name', 'address', 'timezone', 'is_active']),
            'clinic_id' => Clinic::query()->sole()->id,
        ])->refresh();
    }
}
