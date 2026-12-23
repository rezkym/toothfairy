<?php

namespace App\Http\Resources;

use App\Enums\WhatsappNotSentReason;
use App\Models\AppointmentWhatsappMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AppointmentWhatsappMessage */
class WhatsappFailedMessageResource extends JsonResource
{
    /** @return array<string,mixed> */
    public function toArray(Request $request): array
    {
        $blocked = $this->resource->getAttribute('resend_blocked');
        $state = $this->resource->getAttribute('delivery_state');
        $code = $this->resource->getAttribute('error_code');
        $notSent = $code === null ? null : WhatsappNotSentReason::tryFrom($code);

        return [
            'request_id' => $this->request_id,
            'kind_label' => __('whatsapp.queue_kind.'.$this->type->value),
            'patient_name' => $this->appointment->patient->name,
            'phone_masked' => $this->destination_masked,
            'branch_name' => $this->session->branch->name,
            'state' => $state->value,
            'state_label' => $notSent === null ? $state->label() : __('whatsapp.not_sent'),
            'not_sent_reason' => $notSent === null ? null : __('whatsapp.not_sent_reason.'.$notSent->value),
            'attempt' => $this->resource->getAttribute('attempt_number'),
            'failed_at' => $this->resource->getAttribute('failed_at')->toISOString(),
            'can_resend' => $blocked === null,
            // Alasan yang sama dengan "tidak dikirim" ditulis sekali, di kolom Status (D-969).
            'resend_blocked_reason' => $blocked === null || $blocked->value === $notSent?->value ? null : __('whatsapp.resend_blocked.'.$blocked->value),
        ];
    }
}
