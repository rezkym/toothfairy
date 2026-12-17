<?php

namespace Database\Factories;

use App\Enums\SessionDelayAction;
use App\Enums\SessionDelayReason;
use App\Models\AppointmentSession;
use App\Models\SessionDelayHistory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SessionDelayHistory> */
class SessionDelayHistoryFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'appointment_session_id' => AppointmentSession::factory(),
            'action' => SessionDelayAction::Set,
            'old_minutes' => null,
            'new_minutes' => 30,
            'reason' => SessionDelayReason::DoctorLate,
            'note' => null,
            'actor_user_id' => User::factory(),
            'applied_to_following_sessions' => false,
        ];
    }
}
