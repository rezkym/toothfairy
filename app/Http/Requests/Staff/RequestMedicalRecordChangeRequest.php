<?php

namespace App\Http\Requests\Staff;

use App\Actions\MedicalRecords\SaveMedicalRecord;
use App\Actions\MedicalRecords\SaveOdontogram;
use App\Models\MedicalChangeRequest;
use App\Support\OdontogramEntries;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class RequestMedicalRecordChangeRequest extends FormRequest
{
    private const ODONTOGRAM_KEY = 'proposed_values.'.SaveOdontogram::FIELD;

    public function authorize(): bool
    {
        return Gate::authorize('create', [MedicalChangeRequest::class, $this->route('visit')])->allowed();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $textRules = [];
        foreach (SaveMedicalRecord::FIELDS as $field) {
            $textRules['proposed_values.'.$field] = ['nullable', 'string'];
        }

        return [
            'proposed_values' => ['required', 'array', $this->validateFields(...)],
            ...$textRules,
            // D-1028: bentuk sama dengan simpan langsung; tidak dikirim = pilihan tidak diusulkan, `[]` = usul lepas semua.
            'proposed_values.treatment_ids' => ['sometimes', 'array', 'list'],
            'proposed_values.treatment_ids.*' => ['integer', 'distinct'],
            ...OdontogramEntries::rules(self::ODONTOGRAM_KEY, optional: true),
            'reason' => ['required', 'string'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return OdontogramEntries::messages(self::ODONTOGRAM_KEY);
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [fn (Validator $validator) => OdontogramEntries::addEntryErrors($validator, self::ODONTOGRAM_KEY)];
    }

    private function validateFields(string $attribute, mixed $values, Closure $fail): void
    {
        if (is_array($values) && array_diff(array_keys($values), [...SaveMedicalRecord::FIELDS, SaveOdontogram::FIELD, 'treatment_ids']) !== []) {
            $fail(trans('medical-records.change_request_invalid_field'));
        }
    }
}
