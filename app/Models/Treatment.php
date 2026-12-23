<?php

namespace App\Models;

use App\Enums\TreatmentOrigin;
use Database\Factories\TreatmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu nama tindakan pada bank tindakan; `branch_id` kosong berarti berlaku di semua cabang. */
#[Fillable(['code', 'branch_id', 'name', 'sort_order', 'is_active'])]
class Treatment extends Model
{
    /** @use HasFactory<TreatmentFactory> */
    use HasFactory;

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function origin(): TreatmentOrigin
    {
        return match (true) {
            $this->code !== null => TreatmentOrigin::BuiltIn,
            $this->branch_id !== null => TreatmentOrigin::Branch,
            default => TreatmentOrigin::Superadmin,
        };
    }

    /**
     * Nilai yang diaudit (domains/10-reports-audit/spec-audit-aksi.md, `treatments`): hanya field yang dapat diubah klinik;
     * `code` dan `branch_id` ikut sebagai penanda.
     *
     * @return array{name: string, is_active: bool}
     */
    public function auditValues(): array
    {
        return ['name' => $this->name, 'is_active' => $this->is_active];
    }
}
