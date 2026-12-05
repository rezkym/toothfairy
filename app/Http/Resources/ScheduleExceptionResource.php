<?php

namespace App\Http\Resources;

use App\Models\ScheduleException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ScheduleException */
class ScheduleExceptionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'doctor_id' => $this->doctor_id, 'branch_id' => $this->branch_id,
            'date' => $this->date->toDateString(), 'reason' => $this->reason,
        ];
    }
}
