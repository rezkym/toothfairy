<?php

namespace App\Http\Resources;

use App\Models\Appointment;
use App\Models\AppointmentSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MyAppointmentStatusResource extends JsonResource
{
    public function __construct(private readonly Appointment $appointment, private readonly AppointmentSession $session)
    {
        parent::__construct($appointment);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...(new SessionSummaryResource($this->session))->resolve($request),
            'status' => $this->appointment->status->value,
            'status_label' => $this->appointment->status->label(),
            'queue_number' => $this->appointment->queue_number,
        ];
    }
}
