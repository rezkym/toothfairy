<?php

namespace App\Http\Requests\Admin;

use App\Enums\SystemSettingKey;
use App\Models\SystemSetting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class UpdateSystemSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('update', SystemSetting::class);
    }

    /** @return array<string, array<int, string|Enum>> */
    public function rules(): array
    {
        return [
            'key' => ['bail', 'required', Rule::enum(SystemSettingKey::class)->only([SystemSettingKey::DefaultSessionCapacity])],
            'value' => ['bail', 'required', 'integer', 'min:1', 'max:65535'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'key.required' => trans('system-settings.key.required'),
            'key.enum' => trans('system-settings.key.enum'),
            'value.required' => trans('system-settings.value.required'),
            'value.integer' => trans('system-settings.value.integer'),
            'value.min' => trans('system-settings.value.min'),
            'value.max' => trans('system-settings.value.max'),
        ];
    }
}
