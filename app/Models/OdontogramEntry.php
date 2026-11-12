<?php

namespace App\Models;

use App\Enums\ToothSurface;
use Database\Factories\OdontogramEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['visit_id', 'patient_id', 'tooth_number', 'surface', 'tooth_condition_id', 'note', 'recorded_by_user_id'])]
class OdontogramEntry extends Model
{
    /** @use HasFactory<OdontogramEntryFactory> */
    use HasFactory;

    /** @return array{surface: ToothSurface::class, tooth_number: 'integer'} */
    protected function casts(): array
    {
        return [
            'surface' => ToothSurface::class,
            'tooth_number' => 'integer',
        ];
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
