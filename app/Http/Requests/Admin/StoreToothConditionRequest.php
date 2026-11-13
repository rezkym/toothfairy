<?php

namespace App\Http\Requests\Admin;

use App\Models\ToothCondition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreToothConditionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', ToothCondition::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:100', Rule::unique('tooth_conditions', 'label')],
            'symbol' => ['nullable', 'string', 'max:10'],
            'color' => ['nullable', 'string', 'regex:'.ToothCondition::COLOR_PATTERN],
            'is_active' => ['sometimes', 'required', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return trans('tooth-conditions.attributes');
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'label.required' => trans('tooth-conditions.label.required'),
            'label.unique' => trans('tooth-conditions.label.unique'),
            'symbol.max' => trans('tooth-conditions.symbol.max', ['max' => 10]),
            'color.regex' => trans('tooth-conditions.color.regex'),
        ];
    }
}
