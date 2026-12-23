<?php

namespace App\Http\Requests\Staff;

use App\Support\ListPagination;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Pratinjau penerima WhatsApp untuk pop-up aksi pendaftaran (D-853): nomor tujuan dibaca dari profil pasien, bukan dari daftar
 * antrean, sehingga rute ini terpisah. Izin mengikuti aksi yang akan dijalankan: Tidak Hadir memakai `queue.manage`, selebihnya `appointments.manage`.
 */
class WhatsappRecipientPreviewRequest extends FormRequest
{
    /** Aksi yang dapat diberi pesan, sama dengan route aksi pendaftaran petugas. */
    private const array ACTIONS = ['approve', 'reject', 'cancel', 'reschedule', 'no_show'];

    private const string NO_SHOW_ACTION = 'no_show';

    public function authorize(): bool
    {
        return $this->user()?->can($this->permission()) === true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:'.ListPagination::MAX_PER_PAGE],
            'ids.*' => ['integer', 'distinct'],
            'action' => ['required', Rule::in(self::ACTIONS)],
        ];
    }

    public function permission(): string
    {
        return $this->input('action') === self::NO_SHOW_ACTION ? 'queue.manage' : 'appointments.manage';
    }

    /** @return list<int> */
    public function ids(): array
    {
        return array_values(array_map(intval(...), $this->validated('ids')));
    }
}
