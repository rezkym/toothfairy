<?php

namespace App\Models;

use App\Enums\DelegationStatus;
use Carbon\CarbonImmutable;
use Database\Factories\MedicalEditDelegationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property DelegationStatus $status
 * @property CarbonImmutable $valid_until
 * @property CarbonImmutable|null $revoked_at
 */
#[Fillable(['doctor_id', 'assistant_user_id', 'branch_id', 'allowed_fields', 'can_manage_visibility', 'valid_until', 'status', 'revoked_at'])]
class MedicalEditDelegation extends Model
{
    /** @use HasFactory<MedicalEditDelegationFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => DelegationStatus::class,
            'allowed_fields' => 'array',
            'can_manage_visibility' => 'boolean',
            'valid_until' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Doctor, $this> */
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assistantUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assistant_user_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
