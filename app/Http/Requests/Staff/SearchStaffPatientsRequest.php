<?php

namespace App\Http\Requests\Staff;

use App\Models\Patient;
use Illuminate\Support\Facades\Gate;

/** Pencarian halaman Pasien petugas [D-132]: cakupan sama dengan walk-in [D-128], izin patients.manage. */
class SearchStaffPatientsRequest extends SearchWalkInPatientsRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('viewAnyForStaff', Patient::class)->allowed();
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['q' => ['nullable', 'string', 'min:2', 'max:150']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['q.min' => 'Ketik minimal 2 huruf.'];
    }

    public function term(): ?string
    {
        return $this->validated('q');
    }

    public function canSearchDirectory(): bool
    {
        return Gate::allows('searchForStaff', Patient::class);
    }
}
