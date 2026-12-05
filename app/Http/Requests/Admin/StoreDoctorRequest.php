<?php

namespace App\Http\Requests\Admin;

use App\Models\Doctor;
use App\Support\PhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDoctorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Doctor::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $phone = $this->input('phone');

        if (is_string($phone) && $phone !== '') {
            $this->merge(['phone' => PhoneNumber::normalize($phone)]);
        }
    }

    /** @return array<string, array<int, ValidationRule|string>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['bail', 'required', 'string', Rule::unique('users', 'phone')],
            'display_name' => ['required', 'string', 'max:150'],
            'speciality' => ['nullable', 'string', 'max:100'],
            'branch_ids' => ['required', 'array', 'min:1'],
            'branch_ids.*' => ['bail', 'required', 'integer', 'distinct', Rule::exists('branches', 'id')->where('is_active', true)],
        ];
    }
}
