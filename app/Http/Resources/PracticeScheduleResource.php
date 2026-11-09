<?php

namespace App\Http\Resources;

use App\Models\PracticeSchedule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PracticeSchedule */
class PracticeScheduleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'doctor_id' => $this->doctor_id, 'branch_id' => $this->branch_id,
            'day_of_week' => $this->day_of_week, 'start_time' => substr($this->start_time, 0, 5), 'end_time' => substr($this->end_time, 0, 5),
            'session_duration_minutes' => $this->session_duration_minutes, 'default_capacity' => $this->default_capacity, 'is_active' => $this->is_active,
        ];
    }
}
