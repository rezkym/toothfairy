<?php

namespace App\Actions\Admin;

use App\Models\Branch;
use App\Models\BranchOpeningException;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateBranchOpeningException
{
    public function __construct(private readonly BranchOpeningExceptionValues $values) {}

    /** @param array<string, mixed> $attributes `date`, `is_closed`, `opens_at`, `closes_at`, `reason` */
    public function handle(Branch $branch, array $attributes, User $actor): BranchOpeningException
    {
        return DB::transaction(function () use ($branch, $attributes, $actor): BranchOpeningException {
            $locked = Branch::query()->lockForUpdate()->findOrFail($branch->id);
            $exception = $locked->openingExceptions()->create([
                ...$this->values->normalize($attributes),
                'created_by_user_id' => $actor->id,
            ])->refresh();

            activity('branches')->causedBy($actor)->performedOn($locked)->withProperties([
                'branch_id' => $locked->id, 'before' => null, 'after' => $exception->auditValues(),
            ])->log('create_branch_opening_exception');

            return $exception;
        });
    }
}
