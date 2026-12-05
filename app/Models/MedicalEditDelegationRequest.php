<?php

namespace App\Models;

use App\Enums\DelegationRequestStatus;
use Carbon\CarbonImmutable;
use Database\Factories\MedicalEditDelegationRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * @property list<string> $requested_fields
 * @property DelegationRequestStatus $status
 * @property CarbonImmutable $requested_valid_until
 * @property CarbonImmutable|null $reviewed_at
 */
#[Fillable(['doctor_id', 'assistant_user_id', 'branch_id', 'requested_fields', 'requested_valid_until', 'can_manage_visibility', 'reason', 'status', 'reviewed_by_user_id', 'review_note', 'reviewed_at', 'medical_edit_delegation_id'])]
class MedicalEditDelegationRequest extends Model
{
    /** @use HasFactory<MedicalEditDelegationRequestFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'requested_fields' => 'array', 'requested_valid_until' => 'datetime', 'can_manage_visibility' => 'boolean',
            'status' => DelegationRequestStatus::class, 'reviewed_at' => 'datetime',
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

    /** @return BelongsTo<User, $this> */
    public function reviewedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    /** @return BelongsTo<MedicalEditDelegation, $this> */
    public function medicalEditDelegation(): BelongsTo
    {
        return $this->belongsTo(MedicalEditDelegation::class);
    }

    /**
     * Permintaan yang menunggu keputusan dokter: satu sumber untuk angka menu samping, pil tab Permintaan, dan daftar dokter [D-122, D-333].
     *
     * @param  Builder<MedicalEditDelegationRequest>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->where('status', DelegationRequestStatus::Pending);
    }

    public function ensurePending(): void
    {
        if ($this->status !== DelegationRequestStatus::Pending) {
            throw ValidationException::withMessages(['delegation_request' => trans('delegations.request_already_reviewed')]);
        }
    }

    public function ensureFutureValidity(): void
    {
        if ($this->requested_valid_until->lessThanOrEqualTo(now())) {
            throw ValidationException::withMessages(['requested_valid_until' => trans('validation.custom.requested_valid_until.after')]);
        }
    }

    /** @return array<string, mixed> */
    public function accessAuditProperties(?DelegationRequestStatus $before): array
    {
        // D-172: alasan dan catatan bebas hanya di request, tidak disalin ke log access.
        return [
            'giver_user_id' => $this->doctor->user_id, 'receiver_user_id' => $this->assistant_user_id,
            'scope' => ['doctor_id' => $this->doctor_id, 'branch_id' => $this->branch_id, 'delegation_request_id' => $this->id],
            'before' => ['status' => $before?->value],
            'after' => [
                'status' => $this->status->value, 'requested_fields' => $this->requested_fields,
                'requested_valid_until' => $this->requested_valid_until->toISOString(), 'can_manage_visibility' => $this->can_manage_visibility,
                'reviewed_by_user_id' => $this->reviewed_by_user_id, 'reviewed_at' => $this->reviewed_at?->toISOString(),
                'medical_edit_delegation_id' => $this->medical_edit_delegation_id,
            ],
        ];
    }
}
