<?php

namespace App\Http\Controllers\Polling;

use App\Actions\Queue\MarkLateAppointments;
use App\Http\Controllers\Controller;
use App\Http\Resources\SessionSummaryResource;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SessionSummaryController extends Controller
{
    public function show(Request $request, AppointmentSession $session, MarkLateAppointments $markLateAppointments): JsonResponse
    {
        $markLateAppointments->handle($session);
        $session->refresh()->load('currentAppointment');
        $session->loadCount(['appointments as filled_capacity' => $this->filterConsumingCapacity(...)]);

        return response()->json((new SessionSummaryResource($session))->resolve($request));
    }

    /** @param Builder<Appointment> $query */
    private function filterConsumingCapacity(Builder $query): void
    {
        $query->consumingCapacity();
    }
}
