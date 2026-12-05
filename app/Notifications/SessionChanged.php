<?php

namespace App\Notifications;

use App\Models\Appointment;
use Illuminate\Notifications\Notification;

class SessionChanged extends Notification
{
    /** @var array<string, mixed> */
    private readonly array $data;

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function __construct(
        Appointment $appointment,
        string $branchTimezone,
        array $before,
        array $after,
    ) {
        // D-103: bekukan data sebelum model hasil Action dapat diubah lagi sambil menunggu commit.
        $this->data = [
            'appointment_id' => $appointment->id,
            'appointment_session_id' => $appointment->appointment_session_id,
            'patient_id' => $appointment->patient_id,
            'patient_name' => $appointment->patient->name,
            'reference_number' => $appointment->reference_number,
            'branch_timezone' => $branchTimezone,
            'before' => $this->sessionSnapshot($before),
            'after' => $this->sessionSnapshot($after),
            'message' => trans('sessions.changed_notification', [
                'reference_number' => $appointment->reference_number,
                'patient_name' => $appointment->patient->name,
            ]),
        ];
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return $this->data;
    }

    /** @param array<string, mixed> $snapshot
     * @return array{starts_at: string, ends_at: string, state: string}
     */
    private function sessionSnapshot(array $snapshot): array
    {
        return [
            'starts_at' => $snapshot['starts_at'],
            'ends_at' => $snapshot['ends_at'],
            'state' => $snapshot['state'],
        ];
    }
}
