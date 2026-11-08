<?php

namespace App\Actions\Admin;

use App\Models\Branch;
use Illuminate\Support\Arr;

class UpdateBranch
{
    /** @param array<string, mixed> $attributes */
    public function handle(Branch $branch, array $attributes): Branch
    {
        $branch->update(Arr::only($attributes, ['name', 'address', 'timezone', 'is_active']));

        return $branch;
    }
}
