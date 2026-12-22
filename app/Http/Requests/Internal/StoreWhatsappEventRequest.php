<?php

namespace App\Http\Requests\Internal;

use App\Enums\WhatsappDeliveryState;
use App\Enums\WhatsappMessageKind;
use Illuminate\Validation\Rule;

/**
 * Isi laporan `message.final` dari service WhatsApp (domains/12-whatsapp-service/backend.md §1); bentuk lain (`message.check`) dan peristiwa asing ditolak
 * 422 `invalid_event` oleh dasar `WhatsappEventRequest`.
 */
class StoreWhatsappEventRequest extends WhatsappEventRequest
{
    public const string FINAL_AT_FORMAT = 'Y-m-d\TH:i:s.v\Z';

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'event' => ['required', 'string', Rule::in(['message.final'])],
            'request_id' => ['required', 'string', 'uuid'],
            'kind' => ['required', 'string', Rule::enum(WhatsappMessageKind::class)],
            'sender' => ['required', 'string', 'regex:/^(main|branch:[1-9]\d{0,19})$/D'],
            'phone' => ['required', 'string', 'regex:/^62\d{8,13}$/D'],
            'state' => ['required', 'string', Rule::in([
                WhatsappDeliveryState::AcceptedByClient->value,
                WhatsappDeliveryState::Failed->value,
                WhatsappDeliveryState::ConnectionDisconnected->value,
            ])],
            'attempts' => ['required', 'integer', 'between:0,255'],
            'error_code' => ['present', 'nullable', 'string', 'regex:/^[a-z_]{1,50}$/D'],
            'final_at' => ['required', 'string', 'date_format:'.self::FINAL_AT_FORMAT],
        ];
    }

    /**
     * Laporan yang sudah lolos validasi, hanya kolom kontrak (kolom asing dan isi pesan tidak ikut).
     *
     * @return array{request_id: string, kind: string, sender: string, phone: string, state: string, attempts: int, error_code: string|null, final_at: string}
     */
    public function report(): array
    {
        return [
            'request_id' => $this->string('request_id')->toString(),
            'kind' => $this->string('kind')->toString(),
            'sender' => $this->string('sender')->toString(),
            'phone' => $this->string('phone')->toString(),
            'state' => $this->string('state')->toString(),
            'attempts' => $this->integer('attempts'),
            'error_code' => $this->filled('error_code') ? $this->string('error_code')->toString() : null,
            'final_at' => $this->string('final_at')->toString(),
        ];
    }
}
