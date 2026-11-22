<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\SearchListRequest;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Query daftar admin yang bisa dicari (D-255): `q` (batas `SearchListRequest`) dan `page`. Dipakai langsung bila otorisasi
 * sudah di middleware route; subkelas menambah `authorize()` bila perlu.
 */
class PagedSearchListRequest extends SearchListRequest
{
    /** @return array<string, array<int, ValidationRule|string>> */
    public function rules(): array
    {
        return [...parent::rules(), 'page' => ['nullable', 'integer', 'min:1']];
    }
}
