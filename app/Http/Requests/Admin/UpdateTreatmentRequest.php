<?php

namespace App\Http\Requests\Admin;

use App\Enums\TreatmentOrigin;
use App\Models\Treatment;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class UpdateTreatmentRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('treatment'));
    }

    protected function prepareForValidation(): void
    {
        $name = $this->input('name');

        if (is_string($name)) {
            $this->merge(['name' => Str::squish($name)]);
        }
    }

    /** @return array<string, array<int, ValidationRule|string>> */
    public function rules(): array
    {
        /** @var Treatment $treatment */
        $treatment = $this->route('treatment');

        // `missing`: nama bawaan, cabang, dan kode tidak boleh dikirim, termasuk kosong.
        return [
            'name' => $treatment->origin() === TreatmentOrigin::BuiltIn ? ['missing'] : ['sometimes', 'required', 'string', 'max:100'],
            'is_active' => ['sometimes', 'required', 'boolean'],
            'branch_id' => ['missing'],
            'code' => ['missing'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return trans('treatments.attributes');
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.missing' => trans('treatments.name.built_in'),
            'name.required' => trans('treatments.name.required'),
            'name.max' => trans('treatments.name.max', ['max' => 100]),
        ];
    }
}
