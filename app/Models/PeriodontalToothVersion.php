<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Versi simpanan ukuran periodontal satu gigi pada satu kunjungan (domains/07-odontogram/data.md §1.5); tanpa baris = versi 0.
 * Dipisah dari `periodontal_measurements` karena gigi yang dikosongkan tidak punya baris aktif tetapi versinya tetap naik.
 */
#[Fillable(['visit_id', 'tooth_number', 'version'])]
class PeriodontalToothVersion extends Model
{
    /** @return array{tooth_number: 'integer', version: 'integer'} */
    protected function casts(): array
    {
        return [
            'tooth_number' => 'integer',
            'version' => 'integer',
        ];
    }
}
