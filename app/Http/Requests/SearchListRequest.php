<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Kata cari `q` daftar [D-255]: boleh kosong (= daftar penuh), maksimal 100 karakter. Izin halaman ditentukan route/Policy
 * atau subkelas. Batas halaman pasien (2–150) ada di `PatientSearchListRequest`; mirror frontend: `list-search.ts`.
 */
class SearchListRequest extends FormRequest
{
    public const int MIN_LENGTH = 0;

    public const int MAX_LENGTH = 100;

    /** True bila `q` wajib diisi (cari langsung, bukan filter daftar). */
    protected const bool REQUIRED = false;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['q' => [static::REQUIRED ? 'required' : 'nullable', ...$this->lengthRules()]];
    }

    public function term(): ?string
    {
        return $this->validated('q');
    }

    /** @return list<string> */
    protected function lengthRules(): array
    {
        return ['string', ...(static::MIN_LENGTH > 0 ? ['min:'.static::MIN_LENGTH] : []), 'max:'.static::MAX_LENGTH];
    }
}
