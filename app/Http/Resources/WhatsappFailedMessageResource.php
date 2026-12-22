<?php

namespace App\Http\Resources;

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

        return [
            'request_id' => $this->request_id,
            'kind_label' => __('whatsapp.queue_kind.'.$this->type->value),
            'patient_name' => $this->appointment->patient->name,
            'phone_masked' => $this->destination_masked,
            'branch_name' => $this->session->branch->name,
            'state' => $state->value,
            'state_label' => $state->label(),
            'attempt' => $this->resource->getAttribute('attempt_number'),
            'failed_at' => $this->resource->getAttribute('failed_at')->toISOString(),
            'can_resend' => $blocked === null,
            'resend_blocked_reason' => $blocked === null ? null : __('whatsapp.resend_blocked.'.$blocked->value),
        ];
    }
}
