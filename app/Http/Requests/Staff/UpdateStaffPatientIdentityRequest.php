<?php

namespace App\Http\Requests\Staff;

use App\Http\Requests\Patient\UpdatePatientIdentityRequest;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/** Aturan field sama dengan pemilik akun [D-70]; otorisasi lewat Policy staf [D-132]. */
class UpdateStaffPatientIdentityRequest extends UpdatePatientIdentityRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('updateForStaff', $this->route('patient'));
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['nik.unique' => trans('patients.nik_taken')];
    }
}
