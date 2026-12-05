<?php

namespace App\Http\Requests\Staff;

use App\Models\Patient;
use Illuminate\Support\Facades\Gate;

/** Pencarian akun tidak digerbang peran karena dipakai dialog Pindahkan/Tautkan akun di halaman Pasien [D-268]. */
class SearchWalkInAccountsRequest extends SearchWalkInPatientsRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('viewAccountSearch', Patient::class)->allowed();
    }

    public function canSearchDirectory(): bool
    {
        return Gate::allows('searchAccounts', Patient::class);
    }
}
