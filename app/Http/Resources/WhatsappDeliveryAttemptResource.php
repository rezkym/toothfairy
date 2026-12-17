<?php

namespace App\Http\Resources;

use App\Models\WhatsappDeliveryAttempt;
use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Baris tabel pengiriman di `admin/whatsapp` [D-202]; whitelist: tanpa `request_id`, `otp_challenge_id`, OTP, pesan,
 * atau nomor penuh. Nomor tersamar dari `destination_masked`; baris lama tanpa kolom itu menyamarkan `otp_challenges.phone`, jadi pemanggil
 * wajib memuat relasi `otpChallenge`.
 *
 * @mixin WhatsappDeliveryAttempt
 */
class WhatsappDeliveryAttemptResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'attempted_at' => $this->created_at?->toISOString(),
            'phone_masked' => $this->destination_masked ?? PhoneNumber::mask($this->otpChallenge->phone),
            'attempt_number' => $this->attempt_number,
            'delivery_state' => $this->delivery_state->value,
            'delivery_state_label' => $this->delivery_state->label(),
            'error_code' => $this->error_code,
        ];
    }
}
