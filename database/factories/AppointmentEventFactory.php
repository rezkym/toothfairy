<?php

namespace Database\Factories;

use App\Enums\AppointmentEventType;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AppointmentEvent> */
class AppointmentEventFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'appointment_id' => Appointment::factory(),
            'event_type' => AppointmentEventType::StatusChanged,
            'from_status' => null,
            'to_status' => AppointmentStatus::PendingApproval,
            'from_sort_order' => null,
            'to_sort_order' => null,
            'actor_user_id' => null,
            'reason' => null,
            'occurred_at' => now(),
        ];
    }
}
