<?php

namespace App\Http\Resources;

use App\Models\Appointment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Appointment */
class AffectedAppointmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference_number' => $this->reference_number,
            'patient_id' => $this->patient_id,
            'patient_name' => $this->patient->name,
            // D-568: HP pasien, atau HP akun pemiliknya bila kosong; pasien tanpa akun tidak mendapat notifikasi website.
            'contact_phone' => $this->patient->phone ?? $this->patient->accountUser?->phone,
            'has_account' => $this->patient->account_user_id !== null,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
        ];
    }
}
