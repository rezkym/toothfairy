<?php

namespace Tests\Support;

use App\Actions\Queue\SaveSessionDelay;
use App\Enums\SessionDelayReason;
use App\Models\AppointmentWhatsappMessage;
use App\Models\User;
use App\Models\WhatsappDeliveryAttempt;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

final class ResendDelay
{
    public static function save(WhatsappScenario $s, User $actor, int $minutes = 40, SessionDelayReason $reason = SessionDelayReason::DoctorLate): int
    {
        app(SaveSessionDelay::class)->handle($s->session, ['minutes' => $minutes, 'reason' => $reason, 'note' => 'Catatan pribadi', 'apply_to_following' => false], $actor);

        return $s->session->delayHistories()->max('id');
    }

    public static function failed(WhatsappScenario $s, int $history, string $type = 'session_delayed', int $minutes = 40): AppointmentWhatsappMessage
    {
        $link = $s->link(['sender' => 'main', 'type' => $type, ...($type === 'session_delayed' ? ['delay_minutes' => $minutes, 'session_delay_history_id' => $history] : [])]);
        WhatsappDeliveryAttempt::factory()->create(['kind' => 'notification', 'otp_challenge_id' => null, 'request_id' => $link->request_id, 'attempt_number' => 3, 'delivery_state' => 'failed']);

        return $link;
    }
}
