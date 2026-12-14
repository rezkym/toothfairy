<?php

namespace App\Http\Requests\Staff;

use App\Enums\MedicalRecordField;
use App\Models\MedicalEditDelegation;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class GrantMedicalEditDelegationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('create', MedicalEditDelegation::class)->allowed();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'assistant_user_id' => ['required', 'integer'],
            'branch_id' => ['required', 'integer'],
            'allowed_fields' => ['present', 'array', $this->validateAllowedFields(...)],
            'allowed_fields.*' => ['distinct', Rule::enum(MedicalRecordField::class)],
            'can_manage_visibility' => ['sometimes', 'boolean'],
            // D-38: wajib dan di masa depan; D-502/D-597: paling lama 30 hari dari sekarang.
            'valid_until' => ['required', 'date', 'after:'.now()->toISOString(), 'before_or_equal:'.MedicalEditDelegation::maxValidUntil()->toISOString()],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'valid_until.before_or_equal' => trans('validation.custom.valid_until.before_or_equal', ['days' => MedicalEditDelegation::MAX_VALIDITY_DAYS]),
        ];
    }

    private function validateAllowedFields(string $attribute, mixed $fields, Closure $fail): void
    {
        if (! is_array($fields)) {
            return;
        }

        if (in_array(MedicalRecordField::InternalNote->value, $fields, true)) {
            $fail(trans('delegations.internal_note_not_allowed'));
        } elseif ($fields === [] && ! $this->boolean('can_manage_visibility')) {
            // D-36: field kosong hanya sah untuk izin tampilan.
            $fail(trans('delegations.fields_required'));
        }
    }
}
