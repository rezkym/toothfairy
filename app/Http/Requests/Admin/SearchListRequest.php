<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Query daftar admin yang bisa dicari (D-255): `q` opsional maks 100 karakter (sama dengan `IndexUserRequest`), `page` bawaan.
 * Dipakai langsung bila otorisasi sudah di middleware route; subkelas menambah `authorize()` bila perlu.
 */
class SearchListRequest extends FormRequest
{
    /** @return array<string, array<int, ValidationRule|string>> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
