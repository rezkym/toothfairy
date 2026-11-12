<?php

namespace App\Http\Requests\Staff;

use App\Actions\MedicalRecords\SaveMedicalRecord;
use App\Models\MedicalChangeRequest;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class RequestMedicalRecordChangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('create', [MedicalChangeRequest::class, $this->route('visit')])->allowed();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'proposed_values' => ['required', 'array', $this->validateFields(...)],
            'proposed_values.*' => ['nullable', 'string'],
            'reason' => ['required', 'string'],
        ];
    }

    private function validateFields(string $attribute, mixed $values, Closure $fail): void
    {
        if (is_array($values) && array_diff(array_keys($values), SaveMedicalRecord::FIELDS) !== []) {
            $fail(trans('medical-records.change_request_invalid_field'));
        }
    }
}
