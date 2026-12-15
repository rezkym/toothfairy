<?php

namespace App\Models;

use Database\Factories\BranchSessionQuotaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kuota awal dan batas maksimal pasien per sesi satu cabang; `updated_by_user_id` kosong = belum pernah diubah lewat aplikasi [D-624]. */
#[Fillable(['branch_id', 'initial_capacity', 'max_capacity', 'updated_by_user_id'])]
class BranchSessionQuota extends Model
{
    /** @use HasFactory<BranchSessionQuotaFactory> */
    use HasFactory;

    /** @return array{initial_capacity: 'integer', max_capacity: 'integer'} */
    protected function casts(): array
    {
        return ['initial_capacity' => 'integer', 'max_capacity' => 'integer'];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }
}
