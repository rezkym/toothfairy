<?php

namespace App\Http\Resources;

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\DoctorBranch;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;
use stdClass;

class StaffDashboardResource extends JsonResource
{
    /** @param array{counts: stdClass, sessions: EloquentCollection<int, AppointmentSession>, practices: EloquentCollection<int, DoctorBranch>, next_session_id: int|null, needs_attention: array{sessions: array{rows: list<AppointmentSession>, total: int}|null, appointments: array{rows: list<Appointment>, total: int, canReschedule: bool}|null}} $data */
    public function __construct(private readonly array $data)
    {
        parent::__construct($data);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...DashboardPendingApprovalsResource::make($this->data['counts']->reminder_count)->resolve($request),
            'dashboardCounts' => DashboardCountsResource::make($this->data['counts'])->resolve($request),
            'todaySessions' => DashboardSessionResource::collection($this->data['sessions'])->resolve($request),
            'handledDoctors' => $this->data['practices']->groupBy('doctor_id')
                ->map(fn (Collection $pairs): array => SessionDoctorResource::make($pairs)->resolve($request))->values()->all(),
            'nextQueueSessionId' => $this->data['next_session_id'],
            ...NeedsAttentionResource::props($this->data['needs_attention']['sessions'], $this->data['needs_attention']['appointments'], $request),
        ];
    }
}
