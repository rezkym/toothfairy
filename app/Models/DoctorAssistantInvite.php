<?php

namespace App\Models;

use App\Enums\InviteStatus;
use Carbon\CarbonImmutable;
use Database\Factories\DoctorAssistantInviteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property InviteStatus $status
 * @property CarbonImmutable $expires_at
 * @property int $max_uses
 * @property int $used_count
 */
#[Fillable(['doctor_id', 'branch_id', 'created_by_user_id', 'code_hash', 'expires_at', 'max_uses', 'used_count', 'status'])]
class DoctorAssistantInvite extends Model
{
    /** @use HasFactory<DoctorAssistantInviteFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => InviteStatus::class,
            'expires_at' => 'datetime',
            'max_uses' => 'integer',
            'used_count' => 'integer',
        ];
    }

    /** @return BelongsTo<Doctor, $this> */
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
