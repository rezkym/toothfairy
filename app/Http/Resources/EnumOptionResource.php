<?php

namespace App\Http\Resources;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\ConsentType;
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
        /** @var AppointmentSource|AppointmentStatus|ConsentType|FamilyRelationship|Gender|MedicalRecordField|SessionState $option */
        $option = $this->resource;

        return ['value' => $option->value, 'label' => $option->label()];
    }
}
