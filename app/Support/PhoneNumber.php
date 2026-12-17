<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

class PhoneNumber
{
    private const NORMALIZED_PATTERN = '/^62\d{8,13}$/D';

    public static function normalize(string $phone): string
    {
        $withoutSeparators = str_replace([' ', '-', '(', ')'], '', $phone);

        $normalized = match (true) {
            str_starts_with($withoutSeparators, '+62') => substr($withoutSeparators, 1),
            str_starts_with($withoutSeparators, '0') => '62'.substr($withoutSeparators, 1),
            str_starts_with($withoutSeparators, '8') => '62'.$withoutSeparators,
            default => $withoutSeparators,
        };

        if (preg_match(self::NORMALIZED_PATTERN, $normalized) !== 1) {
            throw ValidationException::withMessages([
                'phone' => 'Nomor HP tidak valid. Contoh: 0812 3456 7890.',
            ]);
        }

        return $normalized;
    }

    /** Nomor HP opsional: kosong atau hanya spasi menjadi null, selain itu dinormalkan (galat `phone` bila bentuknya tidak sah). */
    public static function normalizeOptional(?string $phone): ?string
    {
        return $phone === null || trim($phone) === '' ? null : self::normalize($phone);
    }

    /** Nomor tersamar (design/05-ux-writing.md §15.3): 4 digit awal + "••••" + 4 digit akhir, dalam bentuk lokal yang diawali 0. */
    public static function mask(string $normalizedPhone): string
    {
        $localPhone = '0'.substr($normalizedPhone, 2);

        return substr($localPhone, 0, 4).'••••'.substr($localPhone, -4);
    }
}
