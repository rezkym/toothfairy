<?php

namespace App\Models;

use App\Enums\WhatsappDeliveryState;
use App\Enums\WhatsappMessageKind;
use Database\Factories\WhatsappDeliveryAttemptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['otp_challenge_id', 'kind', 'sender', 'destination_masked', 'request_id', 'attempt_number', 'delivery_state', 'error_code'])]
class WhatsappDeliveryAttempt extends Model
{
    /** @use HasFactory<WhatsappDeliveryAttemptFactory> */
    use HasFactory;

    /** @return array{kind: WhatsappMessageKind::class, delivery_state: WhatsappDeliveryState::class} */
    protected function casts(): array
    {
        return [
            'kind' => WhatsappMessageKind::class,
            'delivery_state' => WhatsappDeliveryState::class,
        ];
    }

    /**
     * Pesan pemberitahuan yang gagal dan belum pernah diterima klien WhatsApp.
     *
     * @param  Builder<WhatsappDeliveryAttempt>  $query
     */
    public function scopeFailedFinalNotifications(Builder $query): void
    {
        $query->where('kind', WhatsappMessageKind::Notification)
            ->whereIn('delivery_state', [WhatsappDeliveryState::Failed, WhatsappDeliveryState::ConnectionDisconnected])
            ->whereNotExists(WhatsappDeliveryAttempt::query()->from('whatsapp_delivery_attempts as accepted')
                ->select('id')->whereColumn('accepted.request_id', 'whatsapp_delivery_attempts.request_id')
                ->where('accepted.delivery_state', WhatsappDeliveryState::AcceptedByClient));
    }

    /** @return BelongsTo<OtpChallenge, $this> */
    public function otpChallenge(): BelongsTo
    {
        return $this->belongsTo(OtpChallenge::class);
    }
}
