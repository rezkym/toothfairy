<?php

namespace App\Http\Requests\Staff;

use App\Support\ListPagination;
use App\Support\WhatsappSendChoice;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Validator;

/**
 * Dasar aksi massal pendaftaran terpilih [D-271]: subkelas hanya menentukan izin; batas = satu halaman daftar terbesar (`ListPagination::MAX_PER_PAGE`).
 * Membawa pilihan pop-up Kirim WhatsApp (D-846): `whatsapp_send` wajib, pengecualian dan pilihan penerima per id hanya untuk id dalam `ids`.
 */
abstract class SelectedAppointmentsRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:'.ListPagination::MAX_PER_PAGE],
            'ids.*' => ['integer', 'distinct'],
            ...WhatsappSendChoice::bulkRules('required', $this->submittedIds()),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return WhatsappSendChoice::messages();
    }

    /**
     * Kunci `whatsapp_recipients` adalah id dari `ids`.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $foreignKeys = array_diff(array_map(strval(...), array_keys(Arr::wrap($this->input('whatsapp_recipients', [])))), array_map(strval(...), $this->submittedIds()));
            if ($foreignKeys !== []) {
                $validator->errors()->add('whatsapp_recipients', trans('validation.in', ['attribute' => 'whatsapp_recipients']));
            }
        }];
    }

    /** @return list<int> id mentah yang dikirim; yang bukan angka dibuang karena galatnya dilaporkan aturan `ids.*` */
    private function submittedIds(): array
    {
        return array_values(array_map(intval(...), array_filter(Arr::wrap($this->input('ids', [])), is_numeric(...))));
    }

    /** @return list<int> */
    public function ids(): array
    {
        return array_values(array_map(intval(...), $this->validated('ids')));
    }
}
