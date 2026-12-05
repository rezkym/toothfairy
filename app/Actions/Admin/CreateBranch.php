<?php

namespace App\Actions\Admin;

use App\Models\Branch;
use App\Models\Clinic;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class CreateBranch
{
    /** @param array<string, mixed> $attributes */
    public function handle(array $attributes, User $actor): Branch
    {
        return DB::transaction(function () use ($attributes, $actor): Branch {
            $branch = Branch::query()->create([
                ...Arr::only($attributes, UpdateBranch::FIELDS),
                'clinic_id' => Clinic::query()->sole()->id,
            ])->refresh();

            activity('branches')->causedBy($actor)->performedOn($branch)->withProperties([
                'branch_id' => $branch->id, 'before' => null, 'after' => $branch->auditValues(),
            ])->log('create_branch');

            return $branch;
        });
    }
}
