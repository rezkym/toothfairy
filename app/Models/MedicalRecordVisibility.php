<?php

namespace App\Models;

use App\Enums\MedicalRecordField;
use Database\Factories\MedicalRecordVisibilityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['medical_record_id', 'field_key', 'is_visible_to_patient', 'changed_by_user_id'])]
class MedicalRecordVisibility extends Model
{
    /** @use HasFactory<MedicalRecordVisibilityFactory> */
    use HasFactory;

    /** @return array{field_key: MedicalRecordField::class, is_visible_to_patient: 'boolean'} */
    protected function casts(): array
    {
        return [
            'field_key' => MedicalRecordField::class,
            'is_visible_to_patient' => 'boolean',
        ];
    }

    /** @return BelongsTo<MedicalRecord, $this> */
    public function medicalRecord(): BelongsTo
    {
        return $this->belongsTo(MedicalRecord::class);
    }

    /** @return BelongsTo<User, $this> */
    public function changedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_user_id');
    }
}
