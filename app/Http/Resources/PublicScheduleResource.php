<?php

namespace App\Http\Resources;

use App\Enums\SessionState;
use App\Http\Requests\PublicScheduleRequest;
use App\Models\AppointmentSession;
use App\Models\Doctor;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

class PublicScheduleResource extends JsonResource
{
    /** @param EloquentCollection<int, AppointmentSession> $sessions */
    public function __construct(private readonly PublicScheduleRequest $scheduleRequest, private readonly EloquentCollection $sessions)
    {
        parent::__construct($sessions);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $filters = $this->scheduleRequest->filters();
        $window = $this->scheduleRequest->bookingWindow();
        $rows = $this->sessionRows($request);
        $byDate = $rows->groupBy(fn (array $row): string => ClinicClock::toBranchTimezone(CarbonImmutable::parse($row['starts_at']), $window['branch_timezone'])->toDateString());
        $onDate = $byDate->get($filters['date'], collect());

        return [
            'branches' => PublicScheduleBranchResource::collection($this->scheduleRequest->branches())->resolve($request),
            'doctors' => $this->scheduleRequest->doctors()->map(fn (Doctor $doctor): array => (new PublicScheduleDoctorResource(
                $doctor, $this->remainingCapacity($onDate->where('doctor_id', $doctor->id)),
            ))->resolve($request))->all(),
            'filters' => $filters, 'bookingWindow' => $window,
            'dates' => $this->dates($byDate, $filters['doctor_id']),
            'sessions' => $onDate->where('doctor_id', $filters['doctor_id'])->values()->all(),
            'server_time' => now('UTC')->toISOString(),
        ];
    }

    /** @return Collection<int, array<string, mixed>> */
    private function sessionRows(Request $request): Collection
    {
        $branch = $this->scheduleRequest->branch();
        if ($branch === null) {
            return collect();
        }

        return $this->sessions->toBase()->map(fn (AppointmentSession $session): array => (new PublicScheduleSessionResource(
            $session, $this->scheduleRequest->doctors()->findOrFail($session->doctor_id), $branch,
        ))->toArray($request));
    }

    /**
     * @param  Collection<string, Collection<int, array<string, mixed>>>  $byDate
     * @return list<array{date: string, has_sessions: bool, remaining_capacity: int}>
     */
    private function dates(Collection $byDate, ?int $doctorId): array
    {
        if ($doctorId === null) {
            return [];
        }

        $window = $this->scheduleRequest->bookingWindow();
        $lastDay = CarbonImmutable::parse($window['max_date'], $window['branch_timezone']);
        $dates = [];
        for ($day = CarbonImmutable::parse($window['min_date'], $window['branch_timezone']); $day <= $lastDay; $day = $day->addDay()) {
            $sessions = $byDate->get($day->toDateString(), collect())->where('doctor_id', $doctorId);
            $dates[] = ['date' => $day->toDateString(), 'has_sessions' => $sessions->isNotEmpty(), 'remaining_capacity' => $this->remainingCapacity($sessions)];
        }

        return $dates;
    }

    /** @param Collection<int, array<string, mixed>> $sessions */
    private function remainingCapacity(Collection $sessions): int
    {
        // D-105: baris pendaftaran dihitung SQL; di sini hanya menjumlahkan hasil agregat sesi.
        return (int) $sessions->where('state', SessionState::Open->value)->where('is_finished', false)->sum('remaining_capacity');
    }
}
