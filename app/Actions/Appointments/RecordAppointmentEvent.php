<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentEventType;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\User;

class RecordAppointmentEvent
{
    public function statusChanged(
        Appointment $appointment,
        ?AppointmentStatus $from,
        ?User $actor = null,
        ?string $reason = null,
    ): AppointmentEvent {
        return $appointment->events()->create([
            'event_type' => AppointmentEventType::StatusChanged,
            'from_status' => $from,
            'to_status' => $appointment->status,
            'from_sort_order' => null,
            'to_sort_order' => null,
            'actor_user_id' => $actor?->id,
            'reason' => $reason,
            'occurred_at' => now(),
        ]);
    }

    public function reordered(
        Appointment $appointment,
        int $fromSortOrder,
        ?User $actor = null,
        ?string $reason = null,
    ): AppointmentEvent {
        return $appointment->events()->create([
            'event_type' => AppointmentEventType::Reordered,
            'from_status' => null,
            'to_status' => null,
            'from_sort_order' => $fromSortOrder,
            'to_sort_order' => $appointment->sort_order,
            'actor_user_id' => $actor?->id,
            'reason' => $reason,
            'occurred_at' => now(),
        ]);
    }
}
