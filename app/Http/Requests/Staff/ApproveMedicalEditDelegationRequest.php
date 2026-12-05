<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ApproveMedicalEditDelegationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('approve', $this->route('delegationRequest'))->allowed();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [];
    }
}
