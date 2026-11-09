<?php

namespace App\Http\Controllers;

use App\Http\Requests\PublicScheduleRequest;
use App\Http\Resources\PublicScheduleResource;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Inertia\Inertia;
use Inertia\Response;

class PublicScheduleController extends Controller
{
    public function index(PublicScheduleRequest $request): Response
    {
        return Inertia::render('public/schedule', (new PublicScheduleResource($request, $this->sessions($request)))->resolve($request));
    }

    /** @return Collection<int, AppointmentSession> */
    private function sessions(PublicScheduleRequest $request): Collection
    {
        if ($request->branch() === null || $request->doctors()->isEmpty()) {
            return new Collection;
        }

        $window = $request->bookingWindow();
        $firstDay = CarbonImmutable::parse($window['min_date'], $window['branch_timezone']);
        $afterLastDay = CarbonImmutable::parse($window['max_date'], $window['branch_timezone'])->addDay();

        return AppointmentSession::query()
            ->select(['id', 'doctor_id', 'branch_id', 'starts_at', 'ends_at', 'capacity', 'state', 'queue_version'])
            ->where('branch_id', $request->branch()->id)->whereIn('doctor_id', $request->doctors()->modelKeys())
            ->where('starts_at', '>=', ClinicClock::toUtc($firstDay))->where('starts_at', '<', ClinicClock::toUtc($afterLastDay))
            ->withCount(['appointments as filled_capacity' => $this->filterConsumingCapacity(...)])
            ->orderBy('starts_at')->orderBy('id')->get();
    }

    /** @param Builder<Appointment> $query */
    private function filterConsumingCapacity(Builder $query): void
    {
        $query->consumingCapacity();
    }
}
