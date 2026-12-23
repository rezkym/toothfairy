<?php

namespace App\Http\Requests\Internal;

use Illuminate\Validation\Rule;

/** Isi pertanyaan `message.check` dari service WhatsApp tepat sebelum mengirim pesan pemberitahuan (domains/12-whatsapp-service/backend.md §1, domains/12-whatsapp-service/spec.md §4.20). */
class StoreWhatsappCheckRequest extends WhatsappEventRequest
{
    public const string EVENT = 'message.check';

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'event' => ['required', 'string', Rule::in([self::EVENT])],
            'request_id' => ['required', 'string', 'uuid'],
            'phone' => ['required', 'string', 'regex:/^62\d{8,13}$/D'],
        ];
    }
}
