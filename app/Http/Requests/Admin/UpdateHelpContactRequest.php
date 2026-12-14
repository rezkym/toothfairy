<?php

namespace App\Http\Requests\Admin;

use App\Models\SystemSetting;
use App\Rules\ContactPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateHelpContactRequest extends FormRequest
{
    public const HOURS_MAX_LENGTH = 100;

    public function authorize(): bool
    {
        return Gate::allows('update', SystemSetting::class);
    }

    /** @return array<string, array<int, string|ContactPhone>> */
    public function rules(): array
    {
        return [
            'help_contact_phone' => ['bail', 'required', 'string', new ContactPhone],
            'help_contact_hours' => ['bail', 'nullable', 'string', 'max:'.self::HOURS_MAX_LENGTH],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'help_contact_phone.required' => trans('system-settings.help_contact.phone_required'),
            'help_contact_hours.max' => trans('system-settings.help_contact.hours_max', ['max' => self::HOURS_MAX_LENGTH]),
        ];
    }
}
