<?php

namespace App\Models;

use Database\Factories\MedicalRecordTreatmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** Satu tindakan yang dipilih pada catatan medis, dengan salinan namanya saat dipilih; `superseded_at` terisi = sudah dilepas. */
#[Fillable(['medical_record_id', 'treatment_id', 'treatment_name', 'recorded_by_user_id', 'superseded_at'])]
class MedicalRecordTreatment extends Model
{
    /** @use HasFactory<MedicalRecordTreatmentFactory> */
    use HasFactory;

    /** @return array{treatment_id: 'integer', superseded_at: 'datetime'} */
    protected function casts(): array
    {
        return ['treatment_id' => 'integer', 'superseded_at' => 'datetime'];
    }
}
