<?php

namespace App\Http\Resources;

use App\Models\Appointment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Appointment */
class BookingSummaryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $session = $this->session;

        return [
            'appointment' => [
                'id' => $this->id, 'reference_number' => $this->reference_number,
                'patient_id' => $this->patient_id, 'patient_name' => $this->patient->name,
                'doctor_name' => $session->doctor->display_name, 'branch_name' => $session->branch->name,
                'branch_timezone' => $session->branch->timezone,
                'starts_at' => $session->starts_at->toISOString(), 'ends_at' => $session->ends_at->toISOString(),
                'created_at' => $this->created_at->toISOString(),
                'status' => $this->status->value, 'status_label' => $this->status->label(),
            ],
            'session' => (new PublicScheduleSessionResource($session, $session->doctor, $session->branch))->resolve($request),
        ];
    }
}
