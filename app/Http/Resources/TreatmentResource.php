<?php

namespace App\Http\Resources;

use App\Enums\TreatmentOrigin;
use App\Models\Treatment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Satu baris halaman Bank tindakan (domains/06-clinical-records/backend.md §9.5).
 *
 * @mixin Treatment
 */
class TreatmentResource extends JsonResource
{
    /** @return array{id: int, name: string, origin: string, branch: array{id: int, name: string}|null, is_active: bool, can_rename: bool, can_update: bool} */
    public function toArray(Request $request): array
    {
        $origin = $this->origin();
        $canUpdate = $request->user()->can('update', $this->resource);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'origin' => $origin->value,
            'branch' => $this->branch === null ? null : ['id' => $this->branch->id, 'name' => $this->branch->name],
            'is_active' => $this->is_active,
            'can_rename' => $canUpdate && $origin !== TreatmentOrigin::BuiltIn,
            'can_update' => $canUpdate,
        ];
    }
}
