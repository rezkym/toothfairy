<?php

namespace App\Http\Requests\Staff;

use App\Http\Requests\PatientSearchListRequest;
use App\Models\Patient;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Cari pasien/akun saat walk-in [D-128]: `q` wajib, 2–150 karakter. */
class SearchWalkInPatientsRequest extends PatientSearchListRequest
{
    public const RESULT_LIMIT = 20;

    protected const bool REQUIRED = true;

    public function authorize(): bool
    {
        return Gate::authorize('viewWalkIn', Patient::class)->allowed();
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
