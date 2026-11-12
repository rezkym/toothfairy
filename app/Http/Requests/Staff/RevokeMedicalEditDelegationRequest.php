<?php

namespace App\Http\Requests\Staff;

use App\Models\MedicalEditDelegation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class RevokeMedicalEditDelegationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $delegation = $this->route('delegation');

        return $delegation instanceof MedicalEditDelegation && Gate::authorize('revoke', $delegation)->allowed();
    }

    /** @return array<string, never> */
    public function rules(): array
    {
        return [];
    }
}
