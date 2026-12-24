<?php

namespace App\Models;

use Database\Factories\MedicalRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['visit_id', 'complaint', 'findings', 'diagnosis', 'treatment', 'medication', 'summary', 'recommendation', 'internal_note', 'version', 'updated_by_user_id'])]
class MedicalRecord extends Model
{
    /** @use HasFactory<MedicalRecordFactory> */
    use HasFactory;

    /** @return array{version: 'integer'} */
    protected function casts(): array
    {
        return ['version' => 'integer'];
    }

    /** @return BelongsTo<Visit, $this> */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    /** @return BelongsTo<User, $this> */
    public function updatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    /**
     * Pilihan tindakan berlaku (yang dilepas tidak ikut), urut dipilih.
     *
     * @return HasMany<MedicalRecordTreatment, $this>
     */
    public function currentTreatments(): HasMany
    {
        return $this->hasMany(MedicalRecordTreatment::class)->whereNull('superseded_at')->orderBy('id');
    }

    /** @return HasMany<MedicalRecordVisibility, $this> */
    public function visibilities(): HasMany
    {
        return $this->hasMany(MedicalRecordVisibility::class);
    }
}
