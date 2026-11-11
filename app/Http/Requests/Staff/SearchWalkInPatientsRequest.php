<?php

namespace App\Http\Requests\Staff;

use App\Models\Patient;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SearchWalkInPatientsRequest extends FormRequest
{
    public const RESULT_LIMIT = 20;

    public function authorize(): bool
    {
        return Gate::authorize('viewWalkIn', Patient::class)->allowed();
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['q' => ['required', 'string', 'min:2', 'max:150']];
    }

    public function namePattern(): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $this->validated('q')).'%';
    }

    public function normalizedPhone(): ?string
    {
        try {
            return PhoneNumber::normalize($this->validated('q'));
        } catch (ValidationException) {
            // q juga dapat berupa nama, No. RM atau NIK; hanya HP lengkap menambah filter nomor.
            return null;
        }
    }

    public function canSearchDirectory(): bool
    {
        return Gate::allows('searchWalkIn', Patient::class);
    }
}
