<?php

namespace App\Models;

use App\Enums\AssignmentStatus;
use App\Enums\ChangeRequestStatus;
use Database\Factories\MedicalChangeRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['medical_record_id', 'requested_by_user_id', 'reviewed_by_user_id', 'base_version', 'before_values', 'proposed_values', 'reason', 'status', 'review_note', 'reviewed_at'])]
class MedicalChangeRequest extends Model
{
    /** @use HasFactory<MedicalChangeRequestFactory> */
    use HasFactory;

    /** @param Builder<MedicalChangeRequest> $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->can('viewAny', self::class)) {
            $query->whereRaw('1 = 0');

            return;
        }
        // Pembaca semua rekam medis melihat semua permintaan, juga bila akunnya sekaligus dokter.
        if ($user->readsAllClinicalRecords()) {
            return;
        }
        if ($user->can('reviewAny', self::class)) {
            $query->whereHas('medicalRecord.visit.doctor', fn (Builder $doctor) => $doctor->where('user_id', $user->id));

            return;
        }

        // D-176: daftar memuat diff klinis, jadi pengaju tetap wajib punya scope baca kunjungan D-167.
        $query->where('requested_by_user_id', $user->id)->whereHas('medicalRecord.visit', function (Builder $visit) use ($user): void {
            $visit->whereExists(DoctorBranch::query()->selectRaw('1')
                ->whereColumn('doctor_branches.doctor_id', 'visits.doctor_id')
                ->whereColumn('doctor_branches.branch_id', 'visits.branch_id')->where('is_active', true)
                ->whereHas('branch', fn (Builder $branch) => $branch->where('is_active', true)));
            $visit->where(function (Builder $practice) use ($user): void {
                $practice->whereHas('doctor', fn (Builder $doctor) => $doctor->where('user_id', $user->id))
                    ->orWhereExists(DoctorAssistantAssignment::query()->selectRaw('1')
                        ->whereColumn('doctor_assistant_assignments.doctor_id', 'visits.doctor_id')
                        ->whereColumn('doctor_assistant_assignments.branch_id', 'visits.branch_id')
                        ->where('assistant_user_id', $user->id)->where('status', AssignmentStatus::Active)
                        ->whereHas('doctor', fn (Builder $doctor) => $doctor->where('is_active', true)));
            });
        });
    }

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
