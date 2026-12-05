<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class UpdateMedicalFileVisibilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        $media = $this->route('media');

        return $media instanceof Media && Gate::authorize('updateVisibility', $media)->allowed();
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['is_visible_to_patient' => ['required', 'boolean']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $required = trans('medical-files.visibility_required');

        return ['is_visible_to_patient.required' => $required, 'is_visible_to_patient.boolean' => $required];
    }
}
