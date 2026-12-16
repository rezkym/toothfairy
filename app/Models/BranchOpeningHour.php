<?php

namespace App\Models;

use App\Casts\HourMinute;
use Database\Factories\BranchOpeningHourFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Jam buka mingguan satu cabang untuk satu hari (ISO 1–7), jam lokal cabang; hari tanpa baris = tutup [D-515, D-618]. */
#[Fillable(['branch_id', 'day_of_week', 'opens_at', 'closes_at'])]
class BranchOpeningHour extends Model
{
    /** @use HasFactory<BranchOpeningHourFactory> */
    use HasFactory;

    /** @return array{opens_at: class-string<HourMinute>, closes_at: class-string<HourMinute>} */
    protected function casts(): array
    {
        return ['opens_at' => HourMinute::class, 'closes_at' => HourMinute::class];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
