<?php

namespace App\Actions\Admin;

use App\Models\Branch;
use App\Models\BranchOpeningException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateBranchOpeningException
{
    public function __construct(private readonly BranchOpeningExceptionValues $values) {}

    /** @param array<string, mixed> $attributes `date`, `is_closed`, `opens_at`, `closes_at`, `reason` */
    public function handle(Branch $branch, BranchOpeningException $exception, array $attributes, User $actor): BranchOpeningException
    {
        return DB::transaction(function () use ($branch, $exception, $attributes, $actor): BranchOpeningException {
            $locked = Branch::query()->lockForUpdate()->findOrFail($branch->id);
            $row = $locked->openingExceptions()->lockForUpdate()->findOrFail($exception->id);
            $this->ensureNotPast($row);

            $before = $row->auditValues();
            $after = $this->values->normalize($attributes);

            // Simpan tanpa perubahan nyata tidak menulis apa pun, termasuk `updated_at` [D-620].
            if ($before === $after) {
                return $row->refresh();
            }

            $row->update($after);
            activity('branches')->causedBy($actor)->performedOn($locked)->withProperties([
                'branch_id' => $locked->id, 'before' => $before, 'after' => $after,
            ])->log('update_branch_opening_exception');

            return $row->refresh();
        });
    }

    /** Pengecualian yang tanggalnya sudah lewat (zona cabang) tidak diubah [D-622]. */
    private function ensureNotPast(BranchOpeningException $exception): void
    {
        if ($exception->isPast()) {
            throw ValidationException::withMessages(['date' => trans('branches.opening_exception_past')]);
        }
    }
}
