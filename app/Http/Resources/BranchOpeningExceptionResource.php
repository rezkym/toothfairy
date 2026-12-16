<?php

namespace App\Http\Resources;

use App\Models\BranchOpeningException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Whitelist satu pengecualian jam buka untuk sheet Cabang; `is_past` menurut tanggal lokal cabang [D-619, D-622].
 *
 * @mixin BranchOpeningException
 */
class BranchOpeningExceptionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'date' => $this->date->toDateString(),
            'is_closed' => $this->is_closed,
            'opens_at' => $this->opens_at,
            'closes_at' => $this->closes_at,
            'reason' => $this->reason,
            'is_past' => $this->isPast(),
        ];
    }
}
