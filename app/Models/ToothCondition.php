<?php

namespace App\Models;

use Database\Factories\ToothConditionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'label', 'symbol', 'color', 'sort_order', 'is_active'])]
class ToothCondition extends Model
{
    /** @use HasFactory<ToothConditionFactory> */
    use HasFactory;

    /** Format `color` yang diterima pengaturan klinik: hanya `#RRGGBB` [D-215]; dipakai server dan (regex sama) klien. */
    public const COLOR_PATTERN = '/^#[0-9A-Fa-f]{6}$/';

    /** @return array{sort_order: 'integer', is_active: 'boolean'} */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Nilai yang diaudit (domains/10-reports-audit/spec-audit-aksi.md §4.3, `tooth-conditions`): hanya field yang dapat diubah klinik; `code` ikut sebagai penanda.
     *
     * @return array{label: string, symbol: string|null, color: string|null, is_active: bool}
     */
    public function auditValues(): array
    {
        return [
            'label' => $this->label,
            'symbol' => $this->symbol,
            'color' => $this->color,
            'is_active' => $this->is_active,
        ];
    }
}
