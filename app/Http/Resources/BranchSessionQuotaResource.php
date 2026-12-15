<?php

namespace App\Http\Resources;

use App\Models\Branch;
use App\Support\BranchSessionQuotas;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Satu baris tabel kuota per cabang di Pengaturan sistem [D-624, D-625]; butuh relasi `sessionQuota.updatedBy` sudah dimuat.
 * Cabang tanpa baris (atau belum pernah diubah lewat aplikasi) dikirim tanpa pengubah dan waktu.
 *
 * @mixin Branch
 */
class BranchSessionQuotaResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $quota = $this->sessionQuota;
        $changed = $quota?->updatedBy !== null;

        return [
            'branch_id' => $this->id,
            'branch_name' => $this->name,
            'timezone' => $this->timezone,
            ...BranchSessionQuotas::resolve($quota),
            'updated_by_name' => $changed ? $quota->updatedBy->name : null,
            'updated_at' => $changed ? $quota->updated_at->toISOString() : null,
        ];
    }
}
