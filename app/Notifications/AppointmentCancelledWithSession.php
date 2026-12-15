<?php

namespace App\Notifications;

use App\Models\Appointment;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Notification;

class AppointmentCancelledWithSession extends Notification
{
    /** @var array<string, mixed> */
    private readonly array $data;

    public function __construct(Appointment $appointment, CarbonImmutable $startsAt, CarbonImmutable $endsAt, string $branchTimezone)
    {
        $this->data = [
            'appointment_id' => $appointment->id,
            'appointment_session_id' => $appointment->appointment_session_id,
            'patient_id' => $appointment->patient_id,
            'patient_name' => $appointment->patient->name,
            'reference_number' => $appointment->reference_number,
            'message' => trans('appointments.cancelled_with_session_notification', [
                'reference_number' => $appointment->reference_number,
                'name' => $appointment->patient->name,
                'date' => ClinicClock::sessionDate($startsAt, $branchTimezone),
                'time' => ClinicClock::sessionTimeRange($startsAt, $endsAt, $branchTimezone),
            ]),
            'cancellation_reason' => $appointment->cancellation_reason,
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
