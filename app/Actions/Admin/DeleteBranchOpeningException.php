<?php

namespace App\Actions\Admin;

use App\Models\Branch;
use App\Models\BranchOpeningException;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class DeleteBranchOpeningException
{
    public function __construct(private readonly ChangeBranchOpening $changeBranchOpening) {}

    public function handle(Branch $branch, BranchOpeningException $exception, User $actor): void
    {
        $this->changeBranchOpening->handle($branch, $actor, 'date', function (Branch $locked) use ($exception, $actor): void {
            $row = $locked->openingExceptions()->lockForUpdate()->findOrFail($exception->id);

            if ($row->isPast()) {
                throw ValidationException::withMessages(['date' => trans('branches.opening_exception_past')]);
            }

            $before = $row->auditValues();
            $row->delete();

            activity('branches')->causedBy($actor)->performedOn($locked)->withProperties([
                'branch_id' => $locked->id, 'before' => $before, 'after' => null,
            ])->log('delete_branch_opening_exception');
        });
    }
}
