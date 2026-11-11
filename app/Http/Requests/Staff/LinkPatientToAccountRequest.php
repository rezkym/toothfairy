<?php

namespace App\Http\Requests\Staff;

use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

class LinkPatientToAccountRequest extends ChangePatientAccountRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('linkAccountForStaff', $this->route('patient'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...parent::rules(), 'identity_verified' => ['required', 'accepted']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [...parent::messages(), 'identity_verified.*' => trans('patients.identity_verification_required')];
    }
}
