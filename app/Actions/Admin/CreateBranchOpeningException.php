<?php

namespace App\Actions\Admin;

use App\Models\Branch;
use App\Models\BranchOpeningException;
use App\Models\User;

class CreateBranchOpeningException
{
    public function __construct(
        private readonly BranchOpeningExceptionValues $values,
        private readonly ChangeBranchOpening $changeBranchOpening,
    ) {}

    /** @param array<string, mixed> $attributes `date`, `is_closed`, `opens_at`, `closes_at`, `reason` */
    public function handle(Branch $branch, array $attributes, User $actor): BranchOpeningException
    {
        return $this->changeBranchOpening->handle($branch, $actor, 'date', function (Branch $locked) use ($attributes, $actor): BranchOpeningException {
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
