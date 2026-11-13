<?php

namespace App\Http\Requests\Admin;

use App\Enums\ConsentType;
use App\Models\ConsentText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreConsentTextRequest extends FormRequest
{
    /** Batas panjang isi teks [D-216]; kolom `consent_texts.body` berupa longText. */
    public const BODY_MAX_LENGTH = 20000;

    public function authorize(): bool
    {
        return $this->user()?->can('create', ConsentText::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'consent_type' => ['required', Rule::enum(ConsentType::class)],
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:'.self::BODY_MAX_LENGTH],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return trans('consent-texts.attributes');
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'consent_type.required' => trans('consent-texts.consent_type.invalid'),
            'consent_type.enum' => trans('consent-texts.consent_type.invalid'),
        ];
    }
}
