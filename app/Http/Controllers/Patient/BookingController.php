<?php

namespace App\Http\Controllers\Patient;

use App\Enums\FamilyRelationship;
use App\Http\Controllers\Controller;
use App\Http\Requests\Patient\BookingCreateRequest;
use App\Http\Requests\PublicScheduleRequest;
use App\Http\Resources\BookingActiveAppointmentResource;
use App\Http\Resources\BookingPatientResource;
use App\Http\Resources\PublicScheduleResource;
use App\Http\Resources\RescheduleAppointmentResource;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Resources\Json\JsonResource;
use Inertia\Inertia;
use Inertia\Response;

class BookingController extends Controller
{
    public function create(BookingCreateRequest $request): Response
    {
        $schedule = (new PublicScheduleResource($request, $this->sessions($request)))->resolve($request);
        $familyMembers = Patient::query()->where('account_user_id', $request->user()->id)
            ->orderByRaw('CASE WHEN relationship_to_account = ? THEN 0 ELSE 1 END', [FamilyRelationship::Self->value])->orderBy('id')->get();
        $activeAppointments = Appointment::query()->occupyingSameSession()->whereIn('patient_id', $familyMembers->modelKeys())
            ->whereIn('appointment_session_id', array_column($schedule['sessions'], 'id'))->orderBy('id')
            ->get(['id', 'patient_id', 'appointment_session_id', 'status']);

        return Inertia::render('patient/booking/create', array_merge($schedule, [
            'familyMembers' => BookingPatientResource::collection($familyMembers)->resolve($request),
            'rescheduleAppointment' => $request->rescheduleAppointment() === null ? null
                : (new RescheduleAppointmentResource($request->rescheduleAppointment(), selfService: true))->resolve($request),
            'defaultPatientId' => $familyMembers->first()?->id,
            'activeAppointments' => BookingActiveAppointmentResource::collection($activeAppointments)->resolve($request),
            'bookingRules' => (new JsonResource([
                'self_cancellation_cutoff_minutes' => (int) config('clinic.self_cancellation_cutoff_minutes'),
            ]))->resolve($request),
        ]));
    }

    /** @return Collection<int, AppointmentSession> */
    private function sessions(PublicScheduleRequest $request): Collection
    {
        $branch = $request->branch();
        if ($branch === null || $request->doctors()->isEmpty()) {
            return new Collection;
        }

        return AppointmentSession::query()->forBookingWindow($branch, $request->doctors(), $request->bookingWindow())->get();
    }
}
