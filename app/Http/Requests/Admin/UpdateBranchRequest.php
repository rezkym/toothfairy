<?php

namespace App\Http\Requests\Admin;

use App\Enums\BranchTimezone;
use App\Rules\ContactPhone;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateBranchRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('branch'));
    }

    /** @return array<string, array<int, string|ContactPhone>> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'address' => ['sometimes', 'nullable', 'string'],
            'contact_phone' => ['bail', 'sometimes', 'nullable', 'string', new ContactPhone],
            'timezone' => ['bail', 'sometimes', 'required', 'string', 'max:64', 'timezone', Rule::in(BranchTimezone::values())],
            'is_active' => ['sometimes', 'required', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['timezone.in' => trans('branches.timezone_unsupported')];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => trans('validation.attributes.branch_name')];
    }
}
