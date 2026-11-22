<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Kata cari `q` daftar berpaginasi [D-255]: 2–150 karakter, kosong = daftar penuh. Izin halaman ditentukan route/Policy. */
class SearchListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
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

    /** Pola `LIKE` "mengandung" dengan wildcard di kata cari dianggap teks biasa; null bila tidak mencari. */
    public function likePattern(): ?string
    {
        $term = $this->term();

        return $term === null ? null : '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
    }
}
