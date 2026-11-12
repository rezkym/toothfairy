<?php

namespace App\Models;

use App\Enums\ChangeRequestStatus;
use Database\Factories\MedicalChangeRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['medical_record_id', 'requested_by_user_id', 'reviewed_by_user_id', 'base_version', 'before_values', 'proposed_values', 'reason', 'status', 'review_note', 'reviewed_at'])]
class MedicalChangeRequest extends Model
{
    /** @use HasFactory<MedicalChangeRequestFactory> */
    use HasFactory;

    /** @return array{status: ChangeRequestStatus::class, base_version: 'integer', before_values: 'array', proposed_values: 'array', reviewed_at: 'datetime'} */
    protected function casts(): array
    {
        return [
            'status' => ChangeRequestStatus::class,
            'base_version' => 'integer',
            'before_values' => 'array',
            'proposed_values' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<MedicalRecord, $this> */
    public function medicalRecord(): BelongsTo
    {
        return $this->belongsTo(MedicalRecord::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requestedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }
}
