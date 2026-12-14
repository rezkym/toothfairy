<?php

namespace App\Http\Requests\Staff;

use App\Enums\MedicalRecordField;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalEditDelegationRequest;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class RequestMedicalEditDelegationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('create', MedicalEditDelegationRequest::class)->allowed();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'doctor_id' => ['required', 'integer'], 'branch_id' => ['required', 'integer'],
            'requested_fields' => ['present', 'array', $this->validateRequestedFields(...)],
            'requested_fields.*' => ['distinct', Rule::enum(MedicalRecordField::class)],
            // D-502/D-597: paling lama 30 hari dari sekarang.
            'requested_valid_until' => ['required', 'date', 'after:'.now()->toISOString(), 'before_or_equal:'.MedicalEditDelegation::maxValidUntil()->toISOString()],
            'can_manage_visibility' => ['sometimes', 'boolean'], 'reason' => ['required', 'string'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'requested_valid_until.before_or_equal' => trans('validation.custom.requested_valid_until.before_or_equal', ['days' => MedicalEditDelegation::MAX_VALIDITY_DAYS]),
        ];
    }

    private function validateRequestedFields(string $attribute, mixed $fields, Closure $fail): void
    {
        if (! is_array($fields)) {
            return;
        }

        if (in_array(MedicalRecordField::InternalNote->value, $fields, true)) {
            $fail(trans('delegations.internal_note_not_allowed'));
        } elseif ($fields === [] && ! $this->boolean('can_manage_visibility')) {
            $fail(trans('delegations.fields_required'));
        }
    }
}
