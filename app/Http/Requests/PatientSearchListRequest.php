<?php

namespace App\Http\Requests;

/** Kata cari daftar pasien, riwayat, dan kontrol [D-255]: boleh kosong, 2–150 karakter. Mirror frontend: `list-search.ts`. */
class PatientSearchListRequest extends SearchListRequest
{
    public const int MIN_LENGTH = 2;

    public const int MAX_LENGTH = 150;

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['q.min' => 'Ketik minimal '.static::MIN_LENGTH.' huruf.'];
    }
}
