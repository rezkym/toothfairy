<?php

namespace App\Http\Requests\Staff;

use App\Enums\MedicalRecordField;
use App\Models\Visit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateMedicalRecordVisibilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        $visit = $this->route('visit');

        return $visit instanceof Visit && Gate::authorize('updateVisibility', $visit)->allowed();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'field' => ['bail', 'required', Rule::enum(MedicalRecordField::class)],
            'is_visible_to_patient' => ['required', 'boolean'],
        ];
    }
}
