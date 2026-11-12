<?php

namespace App\Models;

use Database\Factories\VisitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

#[Fillable(['appointment_id', 'patient_id', 'doctor_id', 'branch_id', 'started_at', 'finished_at'])]
class Visit extends Model implements HasMedia
{
    /** @use HasFactory<VisitFactory> */
    use HasFactory;

    use InteractsWithMedia;

    /** Lampiran medis kunjungan; disk `medical` [DL-18, schema §4.8.9]. */
    public const MEDICAL_FILES_COLLECTION = 'medical_files';

    /** @return array{started_at: 'datetime', finished_at: 'datetime'} */
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<Doctor, $this> */
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Hanya entri aktif; entri yang sudah diganti adalah riwayat dan tidak dimuat relasi ini [D-179].
     *
     * @return HasMany<OdontogramEntry, $this>
     */
    public function odontogramEntries(): HasMany
    {
        return $this->hasMany(OdontogramEntry::class)->active();
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::MEDICAL_FILES_COLLECTION)->useDisk('medical');
    }
}
