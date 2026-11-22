<?php

namespace App\Actions\Admin;

/** Pola `LIKE` "mengandung kata kunci" dengan `%`, `_`, `\` pada kata kunci dicari apa adanya (pencarian daftar admin, D-255). */
class LikeContains
{
    public static function pattern(string $keyword): string
    {
        return '%'.addcslashes($keyword, '\\%_').'%';
    }
}
