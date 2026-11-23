<?php

namespace App\Http\Requests\Staff;

use App\Support\ListPagination;
use Illuminate\Foundation\Http\FormRequest;

/** Dasar aksi massal pendaftaran terpilih [D-271]: subkelas hanya menentukan izin; batas = satu halaman daftar. */
abstract class SelectedAppointmentsRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:'.ListPagination::PER_PAGE],
            'ids.*' => ['integer', 'distinct'],
        ];
    }

    /** @return list<int> */
    public function ids(): array
    {
        return array_values(array_map(intval(...), $this->validated('ids')));
    }
}
