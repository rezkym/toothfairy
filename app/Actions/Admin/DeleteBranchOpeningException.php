<?php

namespace App\Actions\Admin;

use App\Models\Branch;
use App\Models\BranchOpeningException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteBranchOpeningException
{
    public function handle(Branch $branch, BranchOpeningException $exception, User $actor): void
    {
        DB::transaction(function () use ($branch, $exception, $actor): void {
            $locked = Branch::query()->lockForUpdate()->findOrFail($branch->id);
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
