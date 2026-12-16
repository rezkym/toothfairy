<?php

namespace App\Models;

use App\Enums\FamilyRelationship;
use App\Enums\Gender;
use App\Support\ListSearch;
use Database\Factories\PatientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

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

    /**
     * Anggota keluarga: punya akun dan bukan "Diri sendiri". Hanya anggota yang punya nomor HP sendiri; "Diri sendiri" mengikuti HP akun
     * (domains/01-auth-account/spec.md §HP anggota dan penerima pemberitahuan, D-667).
     */
    public function isFamilyMember(): bool
    {
        return $this->account_user_id !== null && $this->relationship_to_account !== FamilyRelationship::Self;
    }

    /**
     * Pencarian identitas seluruh klinik (nama, No. RM, NIK, HP pasien atau HP pemilik akun) [D-128, D-132].
     *
     * @param  Builder<Patient>  $query
     */
    public function scopeSearchIdentity(Builder $query, string $term, ?string $phone): void
    {
        $query->where(function (Builder $match) use ($term, $phone): void {
            $match->where('name', 'like', ListSearch::pattern($term))->orWhere('medical_record_number', $term)->orWhere('nik', $term);
            if ($phone !== null) {
                $match->orWhere('phone', $phone)->orWhereHas('accountUser', fn (Builder $accounts) => $accounts->where('phone', $phone));
            }
        });
    }

    /**
     * Pasien yang boleh dibuka/diubah identitasnya oleh petugas: dibuat petugas itu atau pernah terdaftar
     * (status apa pun) di praktik yang dapat dioperasikannya; Superadmin berizin semua [D-132].
     *
     * @param  Builder<Patient>  $query
     */
    public function scopeVisibleToStaff(Builder $query, User $user): void
    {
        if (! $user->can('patients.manage')) {
            $query->whereRaw('1 = 0');

            return;
        }
        if ($user->hasRole('superadmin')) {
            return;
        }

        $query->where(function (Builder $scope) use ($user): void {
            $scope->where('patients.created_by_user_id', $user->id)
                ->orWhereHas('appointments', fn (Builder $appointments) => $appointments->operableBy($user, 'patients.manage'));
        });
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

    /** @return HasOne<PatientDentitionPreference, $this> */
    public function dentitionPreference(): HasOne
    {
        return $this->hasOne(PatientDentitionPreference::class);
    }
}
