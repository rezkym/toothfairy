<?php

namespace App\Notifications;

use App\Models\Appointment;
use Illuminate\Notifications\Notification;

class AppointmentRescheduled extends Notification
{
    /** @var array<string, mixed> */
    private readonly array $data;

    public function __construct(Appointment $appointment, Appointment $previous)
    {
        $this->data = [
            'appointment_id' => $appointment->id,
            'appointment_session_id' => $appointment->appointment_session_id,
            'patient_id' => $appointment->patient_id,
            'patient_name' => $appointment->patient->name,
            'reference_number' => $appointment->reference_number,
            'previous_appointment_id' => $previous->id,
            'previous_reference_number' => $previous->reference_number,
            'queue_number' => $appointment->queue_number,
            'message' => trans('appointments.rescheduled_notification', [
                'previous_reference_number' => $previous->reference_number,
                'name' => $appointment->patient->name,
                'reference_number' => $appointment->reference_number,
                'number' => $appointment->queue_number,
            ]),
        ];
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return $this->data;
    }
}
