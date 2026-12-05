<?php

namespace App\Models;

use App\Enums\OtpStatus;
use Database\Factories\OtpChallengeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'phone', 'otp_hash', 'expires_at', 'attempt_count', 'status', 'verified_at', 'reset_token_hash', 'reset_token_expires_at', 'used_at'])]
#[Hidden(['otp_hash', 'reset_token_hash'])]
class OtpChallenge extends Model
{
    /** @use HasFactory<OtpChallengeFactory> */
    use HasFactory;

    /** @return array{status: OtpStatus::class, expires_at: 'datetime', verified_at: 'datetime', reset_token_expires_at: 'datetime', used_at: 'datetime'} */
    protected function casts(): array
    {
        return [
            'status' => OtpStatus::class,
            'expires_at' => 'datetime',
            'verified_at' => 'datetime',
            'reset_token_expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<WhatsappDeliveryAttempt, $this> */
    public function deliveryAttempts(): HasMany
    {
        return $this->hasMany(WhatsappDeliveryAttempt::class);
    }
}
