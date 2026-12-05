<?php

namespace App\Http\Resources;

use App\Models\Patient;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Patient */
class BookingPatientResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'medical_record_number' => $this->medical_record_number,
            'relationship_to_account' => $this->relationship_to_account?->value,
            'relationship_label' => $this->relationship_to_account?->label(),
        ];
    }
}
