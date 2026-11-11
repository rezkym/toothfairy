<?php

namespace App\Http\Requests\Staff;

use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

class MovePatientToAccountRequest extends ChangePatientAccountRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('moveAccountForStaff', $this->route('patient'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...parent::rules(), 'reason' => ['required', 'string', 'max:255']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [...parent::messages(), 'reason.required' => trans('patients.move_reason_required')];
    }
}
