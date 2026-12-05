<?php

namespace App\Models;

use App\Enums\Dentition;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['patient_id', 'dentition', 'set_by_user_id'])]
class PatientDentitionPreference extends Model
{
    /** @return array{dentition: Dentition::class} */
    protected function casts(): array
    {
        return ['dentition' => Dentition::class];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
