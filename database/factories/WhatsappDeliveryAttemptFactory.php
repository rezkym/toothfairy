<?php

namespace Database\Factories;

use App\Enums\WhatsappDeliveryState;
use App\Enums\WhatsappMessageKind;
use App\Models\OtpChallenge;
use App\Models\WhatsappDeliveryAttempt;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WhatsappDeliveryAttempt> */
class WhatsappDeliveryAttemptFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'otp_challenge_id' => OtpChallenge::factory(),
            'kind' => WhatsappMessageKind::Otp,
            'sender' => 'main',
            'request_id' => fake()->uuid(),
            'attempt_number' => 1,
            'delivery_state' => WhatsappDeliveryState::Queued,
            'error_code' => null,
        ];
    }
}
