<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class RejectMedicalEditDelegationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('reject', $this->route('delegationRequest'))->allowed();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['review_note' => ['required', 'string']];
    }
}
