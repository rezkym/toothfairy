<?php

namespace App\Http\Requests\Admin;

use App\Enums\BranchTimezone;
use App\Models\Branch;
use App\Rules\ContactPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Branch::class) ?? false;
    }

    /** @return array<string, array<int, string|ContactPhone>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string'],
            'contact_phone' => ['bail', 'nullable', 'string', new ContactPhone],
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
