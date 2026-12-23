<?php

namespace Database\Factories;

use App\Enums\AppointmentStatus;
use App\Enums\AppointmentWhatsappType;
use App\Enums\WhatsappRecipientRole;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\AppointmentWhatsappMessage;
use App\Models\SessionDelayHistory;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AppointmentWhatsappMessage> */
class AppointmentWhatsappMessageFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'request_id' => fake()->uuid(),
            'appointment_id' => Appointment::factory(),
            'type' => AppointmentWhatsappType::Rejected,
            'recipient_role' => WhatsappRecipientRole::Patient,
            'destination_masked' => '0812••••7890',
            'sender' => null,
            'reason' => null,
            'requested_by_user_id' => null,
            'appointment_status' => AppointmentStatus::Registered,
            'appointment_session_id' => AppointmentSession::factory(),
            'session_starts_at' => now(),
            'session_ends_at' => now()->addMinutes(30),
            'failure_notified_at' => null,
        ];
    }

    public function sessionDelayed(int $minutes = 40): static
    {
        return $this->state([
            'type' => AppointmentWhatsappType::SessionDelayed,
            'reason' => null,
            'delay_minutes' => $minutes,
            'session_delay_history_id' => fn (array $attributes): int => SessionDelayHistory::factory()->create([
                'appointment_session_id' => $attributes['appointment_session_id'],
                'new_minutes' => $minutes,
            ])->id,
        ]);
    }
}
