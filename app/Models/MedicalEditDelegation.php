<?php

namespace App\Models;

use App\Enums\DelegationStatus;
use Carbon\CarbonImmutable;
use Database\Factories\MedicalEditDelegationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property list<string> $allowed_fields
 * @property DelegationStatus $status
 * @property CarbonImmutable $valid_until
 * @property CarbonImmutable|null $revoked_at
 */
#[Fillable(['doctor_id', 'assistant_user_id', 'branch_id', 'allowed_fields', 'can_manage_visibility', 'valid_until', 'status', 'revoked_at'])]
class MedicalEditDelegation extends Model
{
    /** @use HasFactory<MedicalEditDelegationFactory> */
    use HasFactory;

    /** Jendela "segera berakhir" pil perhatian tab Delegasi `staff/delegations` [D-333]. */
    public const int ENDING_SOON_HOURS = 24;

    /** Masa berlaku izin edit (diberi maupun diminta) paling lama sekian hari dari saat dibuat [D-502, D-597]. */
    public const int MAX_VALIDITY_DAYS = 30;

    /** Batas akhir `valid_until` dan `requested_valid_until` untuk izin yang dibuat sekarang [D-597]. */
    public static function maxValidUntil(): CarbonImmutable
    {
        return now()->addDays(self::MAX_VALIDITY_DAYS);
    }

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

    /**
     * Delegasi yang berlaku untuk asisten pada praktik (dokter, cabang) tertentu. Kedaluwarsa dihitung dari
     * valid_until, bukan disimpan sebagai status [domains/06-clinical-records/spec.md §4.7]; tepat di valid_until masih berlaku [D-38, D-169].
     *
     * @param  Builder<MedicalEditDelegation>  $query
     */
    public function scopeEffectiveFor(Builder $query, int $assistantUserId, int $doctorId, int $branchId): void
    {
        $query->where('assistant_user_id', $assistantUserId)->where('doctor_id', $doctorId)->where('branch_id', $branchId)->activeNow();
    }

    /**
     * Status Aktif saat ini: belum dicabut dan belum lewat valid_until (satu aturan untuk scope di atas dan hitungan perhatian).
     *
     * @param  Builder<MedicalEditDelegation>  $query
     */
    public function scopeActiveNow(Builder $query): void
    {
        $query->where('status', DelegationStatus::Active)->where('valid_until', '>=', now());
    }

    /**
     * Delegasi Aktif yang berakhir dalam `$hours` jam ke depan [D-333]; yang sudah lewat atau dicabut tidak termasuk.
     *
     * @param  Builder<MedicalEditDelegation>  $query
     */
    public function scopeEndingWithin(Builder $query, int $hours = self::ENDING_SOON_HOURS): void
    {
        $query->activeNow()->where('valid_until', '<=', now()->addHours($hours));
    }
}
