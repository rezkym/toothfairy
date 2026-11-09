<?php

namespace App\Http\Resources;

use App\Models\DoctorAssistantAssignment;
use App\Models\PracticeSchedule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

class AssignmentOnboardingResource extends JsonResource
{
    /** @param Collection<int, PracticeSchedule> $practiceSchedules */
    public function __construct(private readonly ?DoctorAssistantAssignment $assignment, private readonly Collection $practiceSchedules)
    {
        parent::__construct($assignment);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $assignment = $this->assignment;

        return [
            'assignment' => $assignment === null ? null : [
                'id' => $assignment->id, 'status' => $assignment->status->value, 'status_label' => $assignment->status->label(),
            ],
            'doctor' => $assignment === null ? null : $assignment->doctor->only(['id', 'display_name', 'late_after_minutes']),
            'branch' => $assignment === null ? null : $assignment->branch->only(['id', 'name', 'timezone']),
            'practice_schedules' => PracticeScheduleResource::collection($this->practiceSchedules)->resolve($request),
            'steps' => ['invitation' => ['completed' => $assignment !== null], 'late_tolerance' => ['completed' => false], 'practice_schedules' => ['completed' => false]],
        ];
    }
}
