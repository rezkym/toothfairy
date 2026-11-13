<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ManualPasswordResetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int $issued_by_user_id
 * @property string $code_hash
 * @property CarbonImmutable $expires_at
 * @property int $attempt_count
 * @property CarbonImmutable|null $used_at
 * @property CarbonImmutable|null $revoked_at
 */
#[Fillable(['user_id', 'issued_by_user_id', 'code_hash', 'expires_at', 'attempt_count', 'used_at', 'revoked_at'])]
#[Hidden(['code_hash'])]
class ManualPasswordReset extends Model
{
    /** @use HasFactory<ManualPasswordResetFactory> */
    use HasFactory;

    /** @return array{expires_at: 'datetime', used_at: 'datetime', revoked_at: 'datetime'} */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by_user_id');
    }
}
