<?php

namespace App\Http\Requests\Staff;

use App\Support\ListSearch;
use Illuminate\Foundation\Http\FormRequest;

/** Kolom cari `q` untuk daftar petugas yang otorisasinya dilakukan controller [D-255]. */
class StaffListSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['q' => ['nullable', 'string', 'max:'.ListSearch::MAX_LENGTH]];
    }

    public function search(): ?string
    {
        return $this->validated('q');
    }
}
