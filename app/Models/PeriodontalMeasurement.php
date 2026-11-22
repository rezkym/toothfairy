<?php

namespace App\Models;

use App\Enums\PeriodontalSite;
use Database\Factories\PeriodontalMeasurementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'visit_id', 'patient_id', 'tooth_number', 'site', 'probing_depth_mm', 'recession_mm',
    'bleeding', 'plaque', 'pus', 'tartar', 'recorded_by_user_id', 'superseded_at',
])]
class PeriodontalMeasurement extends Model
{
    /** @use HasFactory<PeriodontalMeasurementFactory> */
    use HasFactory;

    /**
     * @return array{
     *     site: PeriodontalSite::class, tooth_number: 'integer', probing_depth_mm: 'integer', recession_mm: 'integer',
     *     bleeding: 'boolean', plaque: 'boolean', pus: 'boolean', tartar: 'boolean', superseded_at: 'datetime'
     * }
     */
    protected function casts(): array
    {
        return [
            'site' => PeriodontalSite::class,
            'tooth_number' => 'integer',
            'probing_depth_mm' => 'integer',
            'recession_mm' => 'integer',
            'bleeding' => 'boolean',
            'plaque' => 'boolean',
            'pus' => 'boolean',
            'tartar' => 'boolean',
            'superseded_at' => 'datetime',
        ];
    }

    /** @param Builder<PeriodontalMeasurement> $query */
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

    /** @return BelongsTo<User, $this> */
    public function recordedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }
}
