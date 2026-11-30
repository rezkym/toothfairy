<?php

namespace App\Http\Requests\Staff;

use App\Support\ListPagination;
use Illuminate\Foundation\Http\FormRequest;

/** Dasar aksi massal pendaftaran terpilih [D-271]: subkelas hanya menentukan izin; batas = satu halaman daftar terbesar (`ListPagination::MAX_PER_PAGE`). */
abstract class SelectedAppointmentsRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:'.ListPagination::MAX_PER_PAGE],
            'ids.*' => ['integer', 'distinct'],
        ];
    }

    /** @return list<int> */
    public function ids(): array
    {
        return array_values(array_map(intval(...), $this->validated('ids')));
    }
}
