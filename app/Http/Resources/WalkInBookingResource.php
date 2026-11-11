<?php

namespace App\Http\Resources;

use App\Models\Appointment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WalkInBookingResource extends JsonResource
{
    public function __construct(private readonly Appointment $appointment, private readonly bool $hasTemporaryAccount)
    {
        parent::__construct($appointment);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $summary = (new BookingSummaryResource($this->appointment))->resolve($request);

        return [
            'appointment' => [...$summary['appointment'],
                'medical_record_number' => $this->appointment->patient->medical_record_number,
                'queue_number' => $this->appointment->queue_number, 'created_by_name' => $request->user()->name],
            'session' => $summary['session'],
            'queue' => $this->appointment->session->appointments->map(fn (Appointment $appointment): array => (new WalkInQueueResource($appointment, $this->appointment->id))->resolve($request))->all(),
            'temporary_account_message' => $this->hasTemporaryAccount ? trans('appointments.temporary_account_message') : null,
        ];
    }
}
