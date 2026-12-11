<?php

namespace Database\Seeders\NearNow;

use App\Actions\Patients\AddFamilyMember;
use App\Actions\Patients\CreatePatient;
use App\Enums\AccountStatus;
use App\Enums\FamilyRelationship;
use App\Enums\Gender;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\Demo\DemoIdentity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Pasien uji [D-274]. D-393 butir 1–2: nama seperti asli dan identitas lengkap; penanda data demo tak terlihat = nomor HP berawalan
 * {@see self::DEMO_PHONE_PREFIX} (pasien tanpa akun bernomor tetap; anggota keluarga dikenali dari HP akun pemiliknya).
 */
class NearNowTestPatients
{
    /** Rentang nomor fixture D-88 (`6280000000…`), bukan tujuan WhatsApp. */
    public const DEMO_PHONE_PREFIX = '628000000';

    /** Akun pasien demo `DemoDataSeeder` (D-88: 6280000000301–0305). */
    private const DEMO_PATIENT_ACCOUNT_PREFIX = '62800000003';

    /** Pasien uji tanpa akun: 6280000000501 … 6280000000513. */
    private const OFFLINE_PHONE_PREFIX = '62800000005';

    private const OFFLINE_TOTAL = 13;

    /** @var list<FamilyRelationship> */
    private const FAMILY_RELATIONSHIPS = [FamilyRelationship::Child, FamilyRelationship::Spouse, FamilyRelationship::Parent];

    /** Umur pasien tanpa akun bergilir: anak, dewasa, lansia. @var list<array{int, int}> */
    private const OFFLINE_AGE_RANGES = [[4, 11], [18, 55], [60, 80]];

    /** Umur keluarga terhadap pemilik akun (domains/03-schedule-sessions/data.md §5, NearNowScheduleSeeder). */
    private const CHILD_AGE_GAP = [22, 38];

    private const MIN_CHILD_AGE = 3;

    private const SPOUSE_AGE_GAP = 5;

    private const ADULT_AGE = 18;

    private const PARENT_AGE_GAP = [22, 35];

    /** Umur pemilik bila pasien self-nya tanpa tanggal lahir. */
    private const OWNER_FALLBACK_AGE = 35;

    public function __construct(
        private readonly CreatePatient $createPatient,
        private readonly AddFamilyMember $addFamilyMember,
        private readonly DemoIdentity $identity,
    ) {}

    /** Akun pasien demo aktif pertama (urut id) yang punya pasien; kosong bila belum ada (DemoDataSeeder belum dijalankan). */
    public function accountOwner(): ?User
    {
        return User::query()->role('patient')->where('account_status', AccountStatus::Active)
            ->where('phone', 'like', self::DEMO_PATIENT_ACCOUNT_PREFIX.'%')
            ->whereIn('id', Patient::query()->select('account_user_id'))->orderBy('id')->first();
    }

    /** Melengkapi anggota keluarga `$owner` (anak, pasangan, orang tua) dan 13 pasien tanpa akun bernomor tetap; mengembalikan jumlah pasien baru. */
    public function topUp(User $owner): int
    {
        return $this->topUpFamily($owner) + $this->topUpOffline();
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
        return Patient::query()->where('phone', 'like', self::OFFLINE_PHONE_PREFIX.'%')->whereNull('account_user_id')->orderBy('id')->get();
    }

    /**
     * Semua pasien bertanda data demo, urut id.
     *
     * @return Collection<int, Patient>
     */
    public function all(): Collection
    {
        return Patient::query()->tap(self::onlyMarked(...))->orderBy('id')->get();
    }

    /** @param Builder<Patient> $query */
    public static function onlyMarked(Builder $query): void
    {
        $query->where(fn (Builder $marked) => $marked->where('phone', 'like', self::DEMO_PHONE_PREFIX.'%')
            ->orWhereHas('accountUser', fn (Builder $account) => $account->where('phone', 'like', self::DEMO_PHONE_PREFIX.'%')));
    }

    private function topUpFamily(User $owner): int
    {
        $self = Patient::query()->where('account_user_id', $owner->id)->where('relationship_to_account', FamilyRelationship::Self)->first();
        $ownerAge = $self?->birth_date === null ? self::OWNER_FALLBACK_AGE : $self->birth_date->age;
        $created = 0;

        foreach (self::FAMILY_RELATIONSHIPS as $relationship) {
            if (Patient::query()->where('account_user_id', $owner->id)->where('relationship_to_account', $relationship)->exists()) {
                continue;
            }

            [$gender, $minimumAge, $maximumAge] = $this->familyMemberProfile($relationship, $ownerAge, $self?->gender);
            $this->addFamilyMember->handle($owner, [
                'name' => $this->identity->name($gender), 'relationship_to_account' => $relationship,
                ...$this->identity->identity($gender, $minimumAge, $maximumAge),
            ]);
            $created++;
        }

        return $created;
    }

    private function topUpOffline(): int
    {
        $created = 0;

        foreach (range(1, self::OFFLINE_TOTAL) as $number) {
            $phone = self::OFFLINE_PHONE_PREFIX.sprintf('%02d', $number);
            if (Patient::query()->where('phone', $phone)->exists()) {
                continue;
            }

            $gender = $this->identity->randomGender();
            [$minimumAge, $maximumAge] = self::OFFLINE_AGE_RANGES[($number - 1) % count(self::OFFLINE_AGE_RANGES)];
            $this->createPatient->handle([
                'name' => $this->identity->name($gender), 'phone' => $phone, 'account_user_id' => null,
                'relationship_to_account' => null, 'created_by_user_id' => null, ...$this->identity->identity($gender, $minimumAge, $maximumAge),
            ]);
            $created++;
        }

        return $created;
    }

    /** @return array{Gender, int, int} Jenis kelamin dan rentang umur anggota keluarga terhadap umur pemilik. */
    private function familyMemberProfile(FamilyRelationship $relationship, int $ownerAge, ?Gender $ownerGender): array
    {
        return match ($relationship) {
            FamilyRelationship::Child => [$this->identity->randomGender(),
                max(self::MIN_CHILD_AGE, $ownerAge - self::CHILD_AGE_GAP[1]), max(self::MIN_CHILD_AGE, $ownerAge - self::CHILD_AGE_GAP[0])],
            FamilyRelationship::Spouse => [$ownerGender === Gender::Female ? Gender::Male : Gender::Female,
                max(self::ADULT_AGE, $ownerAge - self::SPOUSE_AGE_GAP), max(self::ADULT_AGE, $ownerAge + self::SPOUSE_AGE_GAP)],
            default => [$this->identity->randomGender(), $ownerAge + self::PARENT_AGE_GAP[0], $ownerAge + self::PARENT_AGE_GAP[1]],
        };
    }
}
