<?php

namespace App\Http\Requests\Patient;

use App\Enums\FamilyRelationship;
use App\Enums\Gender;
use App\Models\Patient;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFamilyMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Patient::class) ?? false;
    }

    /** @return array<string, array<int, ValidationRule|string>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            // Format dan normalisasi di Action setelah Gate (PhoneNumber::normalize), agar 403/404 lebih dulu dari galat format.
            'phone' => ['nullable', 'string'],
            'relationship_to_account' => ['nullable', Rule::enum(FamilyRelationship::class)->except([FamilyRelationship::Self])],
            'nik' => ['bail', 'nullable', 'string', 'digits:16'],
            'birth_date' => ['nullable', 'date_format:Y-m-d'],
            'gender' => ['nullable', Rule::enum(Gender::class)],
            'address' => ['nullable', 'string'],
            'confirm_new_patient' => ['nullable', 'boolean'],
        ];
    }
}
