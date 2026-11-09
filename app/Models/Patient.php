<?php

namespace App\Models;

use App\Enums\FamilyRelationship;
use App\Enums\Gender;
use Database\Factories\PatientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['account_user_id', 'medical_record_number', 'name', 'phone', 'relationship_to_account', 'nik', 'birth_date', 'gender', 'address', 'created_by_user_id'])]
class Patient extends Model
{
    /** @use HasFactory<PatientFactory> */
    use HasFactory;

    /**
     * @return array{
     *     relationship_to_account: FamilyRelationship::class,
     *     birth_date: 'date',
     *     gender: Gender::class
     * }
     */
    protected function casts(): array
    {
        return [
            'relationship_to_account' => FamilyRelationship::class,
            'birth_date' => 'date',
            'gender' => Gender::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function accountUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'account_user_id');
    }

    /** @return HasMany<Appointment, $this> */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }
}
