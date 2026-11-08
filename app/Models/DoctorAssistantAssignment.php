<?php

namespace App\Models;

use App\Enums\AssignmentStatus;
use Carbon\CarbonImmutable;
use Database\Factories\DoctorAssistantAssignmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property AssignmentStatus $status
 * @property CarbonImmutable|null $configured_at
 * @property CarbonImmutable|null $revoked_at
 */
#[Fillable(['doctor_id', 'assistant_user_id', 'branch_id', 'doctor_assistant_invite_id', 'status', 'configured_at', 'revoked_at'])]
class DoctorAssistantAssignment extends Model
{
    /** @use HasFactory<DoctorAssistantAssignmentFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => AssignmentStatus::class,
            'configured_at' => 'datetime',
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

    /** @return BelongsTo<DoctorAssistantInvite, $this> */
    public function invite(): BelongsTo
    {
        return $this->belongsTo(DoctorAssistantInvite::class, 'doctor_assistant_invite_id');
    }
}
