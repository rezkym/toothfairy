<?php

namespace App\Http\Controllers\Polling;

use App\Actions\Queue\MarkLateAppointments;
use App\Http\Controllers\Controller;
use App\Http\Resources\MyAppointmentStatusResource;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MyAppointmentStatusController extends Controller
{
    /** D-155: Policy view di route berjalan sebelum evaluasi yang dapat menulis status. */
    public function show(Request $request, Appointment $appointment, MarkLateAppointments $markLateAppointments): JsonResponse
    {
        $appointment->load('session');
        $session = $appointment->session;
        $markLateAppointments->handle($session);
        $appointment->refresh();
        $session->refresh()->load('currentAppointment');
        $session->loadCount(['appointments as filled_capacity' => $this->filterConsumingCapacity(...), ...AppointmentSession::unservedCount()]);

        return response()->json((new MyAppointmentStatusResource($appointment, $session))->resolve($request));
    }

    /** @param Builder<Appointment> $query */
    private function filterConsumingCapacity(Builder $query): void
    {
        $query->consumingCapacity();
    }
}
