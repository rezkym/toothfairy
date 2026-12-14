<?php

namespace App\Http\Requests\Admin;

use App\Models\Branch;
use App\Models\BranchOpeningException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/** Ubah pengecualian: aturan yang sama dengan tambah; semua kolom dikirim, tanggal lama dan baru belum lewat [D-622]. */
class UpdateBranchOpeningExceptionRequest extends StoreBranchOpeningExceptionRequest
{
    protected function uniqueDate(Branch $branch): Unique
    {
        /** @var BranchOpeningException $exception */
        $exception = $this->route('opening_exception');

        return Rule::unique('branch_opening_exceptions', 'date')->where('branch_id', $branch->id)->ignore($exception->id);
    }
}
