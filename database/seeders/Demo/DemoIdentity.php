<?php

namespace Database\Seeders\Demo;

use App\Enums\Gender;
use App\Models\Patient;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;

/**
 * Identitas fiktif data demo [D-393 butir 1–2]: nama Faker `id_ID` sesuai jenis kelamin dan NIK 16 digit berformat benar
 * (kode wilayah, tanggal lahir dengan +40 untuk perempuan, nomor urut). Hanya dipakai seeder local/testing/staging [D-206, D-394].
 */
class DemoIdentity
{
    /** Pemilik akun pasien demo berumur dewasa [D-393 butir 2]. */
    public const ACCOUNT_OWNER_MIN_AGE = 25;

    public const ACCOUNT_OWNER_MAX_AGE = 60;

    /** Kode wilayah berformat NIK (provinsi 13, Kota Padang 71, kecamatan 01–11); hanya format, bukan data kependudukan. */
    private const REGION_CODES = ['137101', '137102', '137103', '137104', '137105', '137106', '137107', '137108', '137109', '137110', '137111'];

    /** Aturan format NIK: tanggal lahir perempuan ditambah 40. */
    private const FEMALE_BIRTH_DAY_OFFSET = 40;

    private const MAX_SERIAL_NUMBER = 9999;

    public function name(?Gender $gender): string
    {
        return fake('id_ID')->name($gender?->value);
    }

    public function randomGender(): Gender
    {
        return fake('id_ID')->randomElement(Gender::cases());
    }

    /** @return array{nik: string, birth_date: string, gender: Gender, address: string} */
    public function identity(Gender $gender, int $minimumAge, int $maximumAge): array
    {
        $birthDate = $this->birthDateForAge($minimumAge, $maximumAge);

        return [
            'nik' => $this->uniqueNik($birthDate, $gender),
            'birth_date' => $birthDate->toDateString(),
            'gender' => $gender,
            'address' => fake('id_ID')->address(),
        ];
    }

    /** Tanggal lahir dengan umur genap di antara batas; tambahan 1–364 hari agar umur tetap sama walau tanggal UTC tertinggal sehari. */
    private function birthDateForAge(int $minimumAge, int $maximumAge): CarbonImmutable
    {
        $today = ClinicClock::toBranchTimezone(CarbonImmutable::now('UTC'), config()->string('clinic.timezone'))->startOfDay();

        return $today->subYears(fake('id_ID')->numberBetween($minimumAge, $maximumAge))->subDays(fake('id_ID')->numberBetween(1, 364));
    }

    /** Kolom `nik` tidak unik di skema, tetapi NIK demo dibuat tidak bentrok dengan pasien mana pun. */
    private function uniqueNik(CarbonImmutable $birthDate, Gender $gender): string
    {
        do {
            $birthDay = $birthDate->day + ($gender === Gender::Female ? self::FEMALE_BIRTH_DAY_OFFSET : 0);
            $nik = fake('id_ID')->randomElement(self::REGION_CODES).sprintf('%02d', $birthDay).$birthDate->format('my')
                .sprintf('%04d', fake('id_ID')->numberBetween(1, self::MAX_SERIAL_NUMBER));
        } while (Patient::query()->where('nik', $nik)->exists());

        return $nik;
    }
}
