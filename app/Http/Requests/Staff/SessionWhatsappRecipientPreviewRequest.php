<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Pratinjau penerima WhatsApp untuk pop-up ubah jam atau batal sesi (D-853). Otorisasi (izin dan lingkup sesi) dipegang middleware
 * `can:update,session` pada route, sama dengan `staff.sessions.update`; di sini hanya jenis perubahan.
 */
class SessionWhatsappRecipientPreviewRequest extends FormRequest
{
    private const string CHANGE_TIME = 'time';

    private const string CHANGE_CANCEL = 'cancel';

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['change' => ['required', Rule::in([self::CHANGE_TIME, self::CHANGE_CANCEL])]];
    }

    public function isCancel(): bool
    {
        return $this->validated('change') === self::CHANGE_CANCEL;
    }
}
