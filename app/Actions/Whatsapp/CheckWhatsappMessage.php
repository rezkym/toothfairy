<?php

namespace App\Actions\Whatsapp;

use App\Enums\WhatsappNotSentReason;
use App\Models\AppointmentWhatsappMessage;
use App\Support\AppointmentWhatsappValidity;
use Illuminate\Support\Facades\Log;

/**
 * Menjawab pertanyaan `message.check` dari service WhatsApp: boleh (`null`) atau tidak boleh dengan satu kode alasan (domains/12-whatsapp-service/spec.md §4.20, D-965).
 * Hanya membaca: tanpa kunci, transaksi, audit, atau tulisan apa pun, sehingga tidak pernah membuat Kirim ulang menunggu. Nomor yang dibawa pertanyaan
 * hanya dibandingkan, tidak pernah masuk log atau jawaban.
 */
class CheckWhatsappMessage
{
    public function __construct(private readonly AppointmentWhatsappValidity $validity) {}

    public function handle(string $requestId, string $phone): ?WhatsappNotSentReason
    {
        $message = AppointmentWhatsappMessage::query()->with(['appointment.session', 'appointment.patient.accountUser'])->where('request_id', $requestId)->first();
        if ($message === null) {
            Log::warning('whatsapp.message_check_unknown', ['request_id' => $requestId]);

            return WhatsappNotSentReason::MessageUnknown;
        }

        $now = now('UTC');

        return $this->validity->reason(
            $message,
            $this->validity->isSuperseded($message),
            $this->validity->isDelayCurrent($message, $message->appointment->session, $now),
            $now,
            outcomeFollowsSchedule: false,
            queuedPhone: $phone,
        );
    }
}
