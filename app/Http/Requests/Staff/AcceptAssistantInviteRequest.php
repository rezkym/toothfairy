<?php

namespace App\Http\Requests\Staff;

use App\Actions\Assistants\CreateAssistantInvite;
use App\Models\DoctorAssistantInvite;
use Illuminate\Foundation\Http\FormRequest;

class AcceptAssistantInviteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('accept', DoctorAssistantInvite::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $code = $this->input('code');
        if (is_string($code)) {
            $this->merge(['code' => strtoupper(trim($code))]);
        }
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['code' => ['bail', 'required', 'string', 'regex:/^['.CreateAssistantInvite::CODE_ALPHABET.']{'.CreateAssistantInvite::CODE_LENGTH.'}$/D']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['code.*' => trans('assistants.invalid_code')];
    }
}
