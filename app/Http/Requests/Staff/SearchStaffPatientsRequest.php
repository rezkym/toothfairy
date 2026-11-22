<?php

namespace App\Http\Requests\Staff;

use App\Models\Patient;
use Illuminate\Support\Facades\Gate;

/** Pencarian halaman Pasien petugas [D-132]: cakupan sama dengan walk-in [D-128], izin patients.manage. */
class SearchStaffPatientsRequest extends SearchWalkInPatientsRequest
{
    protected const bool REQUIRED = false;

    public function authorize(): bool
    {
        return Gate::authorize('viewAnyForStaff', Patient::class)->allowed();
    }

    public function canSearchDirectory(): bool
    {
        return Gate::allows('searchForStaff', Patient::class);
    }
}
