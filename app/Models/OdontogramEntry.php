<?php

namespace App\Models;

use App\Casts\ToothSurfaceCast;
use Database\Factories\OdontogramEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['visit_id', 'patient_id', 'tooth_number', 'surface', 'tooth_condition_id', 'note', 'recorded_by_user_id'])]
class OdontogramEntry extends Model
{
    /** @use HasFactory<OdontogramEntryFactory> */
    use HasFactory;

    /** @return array{surface: ToothSurfaceCast::class, tooth_number: 'integer', superseded_at: 'datetime'} */
    protected function casts(): array
    {
        return [
            'surface' => ToothSurfaceCast::class,
            'tooth_number' => 'integer',
            'superseded_at' => 'datetime',
        ];
    }

    /**
     * Entri aktif = belum diganti (superseded_at null). Baris yang diganti tetap di tabel sebagai riwayat [D-179];
     * semua pembaca "isi odontogram" wajib lewat scope ini. Kolom dikualifikasi agar aman dipakai bersama join.
     *
     * @param  Builder<OdontogramEntry>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull($query->getModel()->qualifyColumn('superseded_at'));
    }

    /** @return BelongsTo<Visit, $this> */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<ToothCondition, $this> */
    public function toothCondition(): BelongsTo
    {
        return $this->belongsTo(ToothCondition::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recordedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }
}
