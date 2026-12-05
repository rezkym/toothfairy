<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateDoctorBranchesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('updateBranches', $this->route('doctor'));
    }

    /** @return array<string, array<int, ValidationRule|string>> */
    public function rules(): array
    {
        return [
            'branch_ids' => ['present', 'array'],
            'branch_ids.*' => ['bail', 'required', 'integer', 'distinct', Rule::exists('branches', 'id')->where('is_active', true)],
        ];
    }
}
