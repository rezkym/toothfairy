<?php

namespace App\Http\Resources;

use App\Enums\WhatsappRecipientChoice;
use App\Enums\WhatsappRecipientRole;
use App\Models\Appointment;
use App\Support\AppointmentWhatsappRecipients;
use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Whitelist pratinjau penerima WhatsApp (D-853): nama pasien dan nomor tujuan utuh dalam bentuk tersimpan (62…); format tampilan dikerjakan
 * frontend (G-5). Tanpa data klinis, NIK, alamat, atau nomor referensi. Anggota keluarga ber-HP memuat dua nomor (anggota lalu akun induk)
 * dan `needs_recipient_choice` true, karena petugas memilih salah satu di pop-up.
 *
 * @mixin Appointment
 */
class WhatsappRecipientPreviewResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $patient = $this->patient;
        $numbers = app(AppointmentWhatsappRecipients::class)->resolve($patient, WhatsappRecipientChoice::MemberAndAccount, false);

        return [
            'appointment_id' => $this->id,
            'patient_name' => $patient->name,
            'needs_recipient_choice' => $patient->isFamilyMember() && PhoneNumber::normalizeOptional($patient->phone) !== null,
            'numbers' => array_map(fn (array $number): array => [
                'role' => $number['role']->value,
                'phone' => $number['phone'],
                'account_name' => $number['role'] === WhatsappRecipientRole::Account ? $patient->accountUser?->name : null,
            ], $numbers),
        ];
    }
}
