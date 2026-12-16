<?php

namespace App\Http\Requests\Patient;

use App\Enums\Gender;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdatePatientIdentityRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('patient'));
    }

    /** @return array<string, array<int, ValidationRule|string>> */
    public function rules(): array
    {
        return [
            'phone' => ['sometimes', 'nullable', 'string'],
            'nik' => ['bail', 'sometimes', 'nullable', 'string', 'digits:16', Rule::unique('patients', 'nik')->ignore($this->route('patient'))],
            'birth_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'gender' => ['sometimes', 'nullable', Rule::enum(Gender::class)],
            'address' => ['sometimes', 'nullable', 'string'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['nik.unique' => trans('patients.own_nik_taken')];
    }
}
