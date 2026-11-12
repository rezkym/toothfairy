<?php

namespace App\Models;

use App\Enums\WhatsappDeliveryState;
use Database\Factories\WhatsappDeliveryAttemptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['otp_challenge_id', 'request_id', 'attempt_number', 'delivery_state', 'error_code'])]
class WhatsappDeliveryAttempt extends Model
{
    /** @use HasFactory<WhatsappDeliveryAttemptFactory> */
    use HasFactory;

    /** @return array{delivery_state: WhatsappDeliveryState::class} */
    protected function casts(): array
    {
        return [
            'delivery_state' => WhatsappDeliveryState::class,
        ];
    }

    /** @return BelongsTo<OtpChallenge, $this> */
    public function otpChallenge(): BelongsTo
    {
        return $this->belongsTo(OtpChallenge::class);
    }
}
