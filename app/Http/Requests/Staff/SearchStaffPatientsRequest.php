<?php

namespace App\Http\Requests\Staff;

use App\Models\Patient;
use App\Support\ListSort;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * Pencarian halaman Pasien petugas [D-132]: cakupan sama dengan walk-in [D-128], izin patients.manage. Hanya kolom identitas
 * `name` yang dapat diurutkan [D-265]; "Kunjungan terakhir" sengaja di luar whitelist agar urutan tidak membocorkan data klinis.
 */
class SearchStaffPatientsRequest extends SearchWalkInPatientsRequest
{
    protected const bool REQUIRED = false;

    public function authorize(): bool
    {
        return Gate::authorize('viewAnyForStaff', Patient::class)->allowed();
    }

    public function listSort(): ListSort
    {
        return new ListSort(
            columns: ['name' => 'name'],
            defaultOrder: function (Builder $query): void {
                $query->orderBy('name')->orderBy('id');
            },
        );
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [...parent::rules(), ...$this->listSort()->rules()];
    }

    public function canSearchDirectory(): bool
    {
        return Gate::allows('searchForStaff', Patient::class);
    }
}
