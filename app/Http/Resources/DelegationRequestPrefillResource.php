<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DelegationRequestPrefillResource extends JsonResource
{
    /** @return array{prefill: array{doctor_id: int, branch_id: int, can_manage_visibility: bool}|null} */
    public function toArray(Request $request): array
    {
        $doctorId = $request->query('request_doctor_id');
        $branchId = $request->query('request_branch_id');
        $visibility = $request->query('request_can_manage_visibility', '0');
        if (! $this->isPositiveInteger($doctorId) || ! $this->isPositiveInteger($branchId) || ! in_array($visibility, ['0', '1'], true)) {
            return ['prefill' => null];
        }

        /** @var list<array{doctor_id: int, branch_id: int}> $options */
        $options = $this->resource;
        foreach ($options as $option) {
            if ($option['doctor_id'] === (int) $doctorId && $option['branch_id'] === (int) $branchId) {
                return ['prefill' => ['doctor_id' => (int) $doctorId, 'branch_id' => (int) $branchId, 'can_manage_visibility' => $visibility === '1']];
            }
        }

        return ['prefill' => null];
    }

    private function isPositiveInteger(mixed $value): bool
    {
        return is_string($value) && ctype_digit($value) && filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false;
    }
}
