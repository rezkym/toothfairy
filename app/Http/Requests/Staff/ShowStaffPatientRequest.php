<?php

namespace App\Http\Requests\Staff;

use App\Http\Requests\PatientSearchListRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Halaman detail pasien petugas [D-132, D-255]: `?tab=` memilih satu tab (hanya tab aktif yang memuat daftar), `q` mencari di
 * tab itu. Tab klinis hanya untuk petugas berhak baca klinis [D-244 butir 4]; tab kosong/tak dikenal = Ringkasan.
 */
class ShowStaffPatientRequest extends PatientSearchListRequest
{
    public const string SUMMARY = 'summary';

    public const string VISITS = 'visits';

    public const string FILES = 'files';

    public const string FOLLOW_UPS = 'follow-ups';

    private const array CLINICAL_TABS = [self::VISITS, self::FILES, self::FOLLOW_UPS];

    public function authorize(): bool
    {
        return Gate::authorize('viewForStaff', $this->route('patient'))->allowed();
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [...parent::rules(), 'tab' => ['nullable', 'string']];
    }

    public function activeTab(): string
    {
        $tab = $this->validated('tab');

        return in_array($tab, self::CLINICAL_TABS, true) && $this->user()->mayViewClinicalRecords() ? $tab : self::SUMMARY;
    }
}
