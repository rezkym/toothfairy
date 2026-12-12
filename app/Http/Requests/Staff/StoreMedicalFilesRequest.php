<?php

namespace App\Http\Requests\Staff;

use App\Models\Visit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreMedicalFilesRequest extends FormRequest
{
    public function authorize(): bool
    {
        $visit = $this->route('visit');

        return $visit instanceof Visit && Gate::authorize('uploadMedicalFile', $visit)->allowed();
    }

    /**
     * Tipe dinilai dari ISI file (`mimes` dan `mimetypes` membaca isi, bukan ekstensi klien) [04-security-privacy.md §File, FILE-08].
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'files' => ['bail', 'required', 'array', 'min:1'],
            'files.*' => [
                'bail', 'required', 'file',
                'mimes:jpg,jpeg,png,pdf',
                'mimetypes:image/jpeg,image/png,application/pdf',
                'max:'.config('clinic.medical_file_max_kilobytes'),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $invalidType = trans('medical-files.invalid_type');
        $uploadFailed = trans('medical-files.upload_failed');

        return [
            'files.required' => trans('medical-files.files_required'),
            'files.array' => trans('medical-files.files_required'),
            'files.min' => trans('medical-files.files_required'),
            'files.*.required' => $uploadFailed,
            'files.*.file' => $uploadFailed,
            'files.*.uploaded' => $uploadFailed,
            'files.*.mimes' => $invalidType,
            'files.*.mimetypes' => $invalidType,
            'files.*.max' => trans('medical-files.too_large', ['size' => intdiv((int) config('clinic.medical_file_max_kilobytes'), 1024)]),
        ];
    }
}
