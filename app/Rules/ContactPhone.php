<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Nomor kontak yang boleh berupa telepon rumah: angka, spasi, tanda hubung, dan satu tanda + di depan [D-611].
 * Bukan nomor HP `62…` (tanpa normalisasi); pesan galat tidak memuat nilai yang diketik [D-612].
 */
class ContactPhone implements ValidationRule
{
    public const MAX_LENGTH = 30;

    public const MIN_DIGITS = 8;

    public const MAX_DIGITS = 15;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $value = (string) $value;

        if (mb_strlen($value) > self::MAX_LENGTH) {
            $fail(trans('contact-phone.max', ['max' => self::MAX_LENGTH]));

            return;
        }

        $digits = strlen(preg_replace('/\D/', '', $value) ?? '');

        if (preg_match('/^\+?[0-9 -]+$/D', $value) !== 1 || $digits < self::MIN_DIGITS || $digits > self::MAX_DIGITS) {
            $fail(trans('contact-phone.format', ['min' => self::MIN_DIGITS, 'max' => self::MAX_DIGITS]));
        }
    }
}
