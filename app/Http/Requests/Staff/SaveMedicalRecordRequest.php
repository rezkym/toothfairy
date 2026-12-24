<?php

namespace App\Http\Requests\Staff;

use App\Actions\MedicalRecords\SaveMedicalRecord;
use App\Models\Visit;
use App\Support\ClinicalVersion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class SaveMedicalRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        $visit = $this->route('visit');

        return $visit instanceof Visit && Gate::authorize('updateMedicalRecord', $visit)->allowed();
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            ...array_fill_keys(SaveMedicalRecord::FIELDS, ['sometimes', 'nullable', 'string']),
            // D-1025: tidak dikirim = tidak diubah, `[]` = lepas semua.
            'treatment_ids' => ['sometimes', 'array', 'list'],
            'treatment_ids.*' => ['integer', 'distinct'],
            ...ClinicalVersion::rules(),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ClinicalVersion::messages();
    }
}
