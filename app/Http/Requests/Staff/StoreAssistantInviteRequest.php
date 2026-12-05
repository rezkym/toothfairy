<?php

namespace App\Http\Requests\Staff;

use App\Models\DoctorAssistantInvite;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAssistantInviteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', DoctorAssistantInvite::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->exists('valid_days')) {
            $this->merge(['valid_days' => config('clinic.invite_valid_days_default')]);
        }
    }

    /** @return array<string, array<int, ValidationRule|string>> */
    public function rules(): array
    {
        return [
            'branch_id' => ['bail', 'required', 'integer', Rule::exists('branches', 'id')->where('is_active', true),
                Rule::exists('doctor_branches', 'branch_id')->where('doctor_id', $this->user()?->doctor()->value('id'))->where('is_active', true)],
            'valid_days' => ['bail', 'required', 'integer', 'min:'.config('clinic.invite_valid_days_min'), 'max:'.config('clinic.invite_valid_days_max')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['branch_id.exists' => trans('assistants.unavailable_branch')];
    }
}
