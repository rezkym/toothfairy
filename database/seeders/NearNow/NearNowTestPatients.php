<?php

namespace Database\Seeders\NearNow;

use App\Actions\Patients\AddFamilyMember;
use App\Actions\Patients\CreatePatient;
use App\Enums\AccountStatus;
use App\Enums\FamilyRelationship;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** Pasien uji [D-274]; penanda data uji = nama berawalan {@see self::NAME_PREFIX} (tanpa kolom baru). */
class NearNowTestPatients
{
    public const NAME_PREFIX = 'Uji Fiktif ';

    public const NAME_PATTERN = self::NAME_PREFIX.'%';

    private const TOTAL = 16;

    /** @var list<FamilyRelationship> */
    private const FAMILY_RELATIONSHIPS = [FamilyRelationship::Child, FamilyRelationship::Spouse, FamilyRelationship::Parent];

    public function __construct(
        private readonly CreatePatient $createPatient,
        private readonly AddFamilyMember $addFamilyMember,
    ) {}

    /** Akun pasien aktif pertama (urut id) yang punya pasien; kosong bila belum ada (DemoDataSeeder belum dijalankan). */
    public function accountOwner(): ?User
    {
        return User::query()->role('patient')->where('account_status', AccountStatus::Active)
            ->whereIn('id', Patient::query()->select('account_user_id'))->orderBy('id')->first();
    }

    /** Melengkapi pasien uji sampai TOTAL: anggota keluarga `$owner` lebih dulu, sisanya tanpa akun; mengembalikan jumlah pasien baru. */
    public function topUp(User $owner): int
    {
        $familyMissing = count(self::FAMILY_RELATIONSHIPS) - $this->marked()->where('account_user_id', $owner->id)->count();
        $offlineMissing = self::TOTAL - count(self::FAMILY_RELATIONSHIPS) - $this->marked()->whereNull('account_user_id')->count();

        for ($index = 0; $index < $familyMissing; $index++) {
            $this->addFamilyMember->handle($owner, ['name' => $this->fictionalName(), 'relationship_to_account' => self::FAMILY_RELATIONSHIPS[$index]]);
        }
        for ($index = 0; $index < $offlineMissing; $index++) {
            $this->createPatient->handle([
                'name' => $this->fictionalName(), 'phone' => fake('id_ID')->numerify('628##########'), 'account_user_id' => null,
                'relationship_to_account' => null, 'nik' => null, 'birth_date' => null, 'gender' => null, 'address' => null, 'created_by_user_id' => null,
            ]);
        }

        return max($familyMissing, 0) + max($offlineMissing, 0);
    }

    /**
     * Pasien milik akun `$owner` (dipakai pendaftaran online), urut id.
     *
     * @return Collection<int, Patient>
     */
    public function online(User $owner): Collection
    {
        return Patient::query()->where('account_user_id', $owner->id)->orderBy('id')->get();
    }

    /**
     * Pasien uji tanpa akun (didaftarkan petugas), urut id.
     *
     * @return Collection<int, Patient>
     */
    public function offline(): Collection
    {
        return $this->marked()->whereNull('account_user_id')->orderBy('id')->get();
    }

    /**
     * Semua pasien uji, urut id.
     *
     * @return Collection<int, Patient>
     */
    public function all(): Collection
    {
        return $this->marked()->orderBy('id')->get();
    }

    /** @param Builder<Patient> $query */
    public static function onlyMarked(Builder $query): void
    {
        $query->where('name', 'like', self::NAME_PATTERN);
    }

    /** @return Builder<Patient> */
    private function marked(): Builder
    {
        return Patient::query()->tap(self::onlyMarked(...));
    }

    private function fictionalName(): string
    {
        return self::NAME_PREFIX.fake('id_ID')->name();
    }
}
