<?php

namespace App\Http\Resources;

use App\Enums\FamilyRelationship;
use App\Enums\Gender;
use App\Enums\MedicalRecordField;
use App\Enums\SessionState;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EnumOptionResource extends JsonResource
{
    /** @return array{value: string, label: string} */
    public function toArray(Request $request): array
    {
        /** @var FamilyRelationship|Gender|MedicalRecordField|SessionState $option */
        $option = $this->resource;

        return ['value' => $option->value, 'label' => $option->label()];
    }
}
