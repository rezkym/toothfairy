<?php

namespace App\Models;

use App\Casts\HourMinute;
use Database\Factories\BranchOpeningExceptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Penyimpangan jam buka cabang pada satu tanggal lokal: tutup atau buka lebih lama; mengalahkan jam mingguan [D-515, D-618]. */
#[Fillable(['branch_id', 'date', 'is_closed', 'opens_at', 'closes_at', 'reason', 'created_by_user_id'])]
class BranchOpeningException extends Model
{
    /** @use HasFactory<BranchOpeningExceptionFactory> */
    use HasFactory;

    /** @return array{date: 'date', is_closed: 'boolean', opens_at: class-string<HourMinute>, closes_at: class-string<HourMinute>} */
    protected function casts(): array
    {
        return ['date' => 'date', 'is_closed' => 'boolean', 'opens_at' => HourMinute::class, 'closes_at' => HourMinute::class];
    }

    /** Sudah lewat menurut tanggal lokal cabang: tidak dapat diubah atau dihapus [D-622]. */
    public function isPast(): bool
    {
        return $this->date->toDateString() < $this->branch->localToday();
    }

    /**
     * Nilai yang dicatat audit pengecualian jam buka [D-620]: tanggal, jenis, jam lokal cabang, dan keterangan.
     *
     * @return array{date: string, is_closed: bool, opens_at: string|null, closes_at: string|null, reason: string|null}
     */
    public function auditValues(): array
    {
        return [
            'date' => $this->date->toDateString(), 'is_closed' => $this->is_closed,
            'opens_at' => $this->opens_at, 'closes_at' => $this->closes_at, 'reason' => $this->reason,
        ];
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
