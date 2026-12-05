<?php

namespace App\Http\Requests\Auth;

use App\Enums\ConsentType;
use App\Models\ConsentText;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

class AcceptConsentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && ! $user->must_change_password;
    }

    /** @return array<string, array<int, string|In>> */
    public function rules(): array
    {
        $consentText = ConsentText::query()
            ->where('consent_type', ConsentType::PrivacyNotice)
            ->where('is_active', true)->firstOrFail();

        return [
            'consent_accepted' => ['accepted'],
            'consent_text_id' => ['bail', 'required', 'integer', Rule::in([$consentText->id])],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['consent_text_id.in' => trans('auth.consent_text_updated')];
    }
}
