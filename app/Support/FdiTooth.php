<?php

namespace App\Support;

class FdiTooth
{
    private const PERMANENT_NUMBERS = [
        11, 12, 13, 14, 15, 16, 17, 18,
        21, 22, 23, 24, 25, 26, 27, 28,
        31, 32, 33, 34, 35, 36, 37, 38,
        41, 42, 43, 44, 45, 46, 47, 48,
    ];

    private const PRIMARY_NUMBERS = [
        51, 52, 53, 54, 55,
        61, 62, 63, 64, 65,
        71, 72, 73, 74, 75,
        81, 82, 83, 84, 85,
    ];

    /**
     * @return list<int>
     */
    public static function permanentNumbers(): array
    {
        return self::PERMANENT_NUMBERS;
    }

    /**
     * @return list<int>
     */
    public static function primaryNumbers(): array
    {
        return self::PRIMARY_NUMBERS;
    }

    public static function isValid(int $number): bool
    {
        return in_array($number, self::PERMANENT_NUMBERS, true)
            || in_array($number, self::PRIMARY_NUMBERS, true);
    }
}
