<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Appointments\CreateWalkInAppointment;
use App\Enums\AccountStatus;
use App\Enums\FamilyRelationship;
use App\Exceptions\AppointmentCapacityExceeded;
use App\Exceptions\SimilarPatientsFound;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\SearchWalkInAccountsRequest;
use App\Http\Requests\Staff\SearchWalkInPatientsRequest;
use App\Http\Requests\Staff\StoreWalkInAppointmentRequest;
use App\Http\Requests\Staff\WalkInCreateRequest;
use App\Http\Resources\BookingActiveAppointmentResource;
use App\Http\Resources\EnumOptionResource;
use App\Http\Resources\PublicScheduleResource;
use App\Http\Resources\RescheduleAppointmentResource;
use App\Http\Resources\WalkInAccountResource;
use App\Http\Resources\WalkInAlternativeSessionResource;
use App\Http\Resources\WalkInBookingResource;
use App\Http\Resources\WalkInPatientResource;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Patient;
use App\Models\User;
use App\Support\ClinicClock;
use App\Support\ListSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Inertia\Inertia;
use Inertia\Response;

class WalkInController extends Controller
{
    public function create(WalkInCreateRequest $request): Response
    {
        $schedule = (new PublicScheduleResource($request, $this->sessions($request)))->resolve($request);
        $patient = $request->selectedPatient();
        $appointments = $patient === null ? new Collection : Appointment::query()->occupyingSameSession()
            ->where('patient_id', $patient->id)->whereIn('appointment_session_id', array_column($schedule['sessions'], 'id'))->orderBy('id')
            ->get(['id', 'patient_id', 'appointment_session_id', 'status']);

        return Inertia::render('staff/walk-in/create', [...$schedule,
            'rescheduleAppointment' => $this->rescheduleAppointment($request),
            'selectedPatient' => $patient === null ? null : (new WalkInPatientResource($patient))->resolve($request),
            'activeAppointments' => BookingActiveAppointmentResource::collection($appointments)->resolve($request),
            'bookingRules' => (new JsonResource(['self_cancellation_cutoff_minutes' => (int) config('clinic.self_cancellation_cutoff_minutes')]))->resolve($request),
            // D-129 butir 2d: opsi "Hubungan keluarga" mode tambah ke akun keluarga, bentuk sama FamilyMemberController (tanpa Self).
            'familyRelationships' => EnumOptionResource::collection(collect(FamilyRelationship::cases())
                ->reject(fn (FamilyRelationship $relationship): bool => $relationship === FamilyRelationship::Self)
                ->values())->resolve($request),
        ]);
    }

    /** @return array<string, mixed>|null */
    private function rescheduleAppointment(WalkInCreateRequest $request): ?array
    {
        $appointment = $request->rescheduleAppointment();

        return $appointment === null ? null : (new RescheduleAppointmentResource($appointment, selfService: false))->resolve($request);
    }

    public function searchPatients(SearchWalkInPatientsRequest $request): AnonymousResourceCollection
    {
        if (! $request->canSearchDirectory()) {
            return WalkInPatientResource::collection(new Collection);
        }
        $patients = Patient::query()->with('accountUser')
            ->searchIdentity($request->validated('q'), $request->normalizedPhone())
            ->orderBy('name')->orderBy('id')->limit(SearchWalkInPatientsRequest::RESULT_LIMIT)->get();

        return WalkInPatientResource::collection($patients);
    }

    public function searchAccounts(SearchWalkInAccountsRequest $request): AnonymousResourceCollection
    {
        if (! $request->canSearchDirectory()) {
            return WalkInAccountResource::collection(new Collection);
        }
        $phone = $request->normalizedPhone();
        $accounts = User::query()->role('patient')->where('account_status', AccountStatus::Active)
            ->where(function (Builder $query) use ($request, $phone): void {
                $query->where('name', 'like', ListSearch::pattern($request->validated('q')));
                if ($phone !== null) {
                    $query->orWhere('phone', $phone);
                }
            })->orderBy('name')->orderBy('id')->limit(SearchWalkInAccountsRequest::RESULT_LIMIT)->get(['id', 'name', 'phone']);

        return WalkInAccountResource::collection($accounts);
    }

    public function store(StoreWalkInAppointmentRequest $request, CreateWalkInAppointment $createWalkInAppointment): RedirectResponse|JsonResponse
    {
        try {
            $appointment = $createWalkInAppointment->handle($request->user(), $request->appointmentSession(), $request->patientMode(), $request->validated());
        } catch (AppointmentCapacityExceeded $exception) {
            return $this->capacityExceeded($request, $exception);
        } catch (SimilarPatientsFound $exception) {
            return $this->similarPatients($request, $exception);
        }
        $booking = $this->bookingSummary($request, $appointment);
        if ($request->expectsJson()) {
            return response()->json(['booking' => $booking], 201);
        }
        Inertia::flash('walkInBooking', $booking);

        return to_route('staff.walk-in.create', [
            'branch_id' => $appointment->session->branch_id, 'doctor_id' => $appointment->session->doctor_id,
            'date' => ClinicClock::toBranchTimezone($appointment->session->starts_at, $appointment->session->branch->timezone)->toDateString(),
            'patient_id' => $appointment->patient_id,
        ]);
    }

    /** @return array<string, mixed> */
    private function bookingSummary(StoreWalkInAppointmentRequest $request, Appointment $appointment): array
    {
        $appointment->load(['patient', 'session.doctor', 'session.branch',
            'session.appointments' => fn ($query) => $query->whereNotNull('queue_number')->with('patient')->orderBy('sort_order')->orderBy('id')]);
        $appointment->session->loadCount(['appointments as filled_capacity' => $this->filterConsumingCapacity(...)]);

        return (new WalkInBookingResource($appointment, $request->patientMode() === 'temporary_account'))->resolve($request);
    }

    /** @param Builder<Appointment> $query */
    private function filterConsumingCapacity(Builder $query): void
    {
        $query->consumingCapacity();
    }

    private function capacityExceeded(StoreWalkInAppointmentRequest $request, AppointmentCapacityExceeded $exception): RedirectResponse|JsonResponse
    {
        $exception->alternativeSessions->load(['doctor', 'branch']);
        $alternatives = WalkInAlternativeSessionResource::collection($exception->alternativeSessions)->resolve($request);
        if ($request->expectsJson()) {
            return response()->json(['message' => $exception->getMessage(), 'errors' => $exception->errors(), 'alternativeSessions' => $alternatives], 422);
        }
        Inertia::flash('walkInAlternatives', $alternatives);

        return back()->withErrors($exception->errors())->withInput($request->safe()->all());
    }

    private function similarPatients(StoreWalkInAppointmentRequest $request, SimilarPatientsFound $exception): RedirectResponse|JsonResponse
    {
        $similar = [
            'similar_patients' => WalkInPatientResource::collection($exception->patients)->resolve($request),
            'similar_reason' => $exception->matchedByNik ? 'nik' : 'identity',
        ];
        if ($request->expectsJson()) {
            return response()->json(['message' => $exception->getMessage(), ...$similar], 409);
        }
        Inertia::flash($similar);

        return back()->withErrors($exception->errors())->withInput($request->safe()->all());
    }

    /** @return Collection<int, AppointmentSession> */
    private function sessions(WalkInCreateRequest $request): Collection
    {
        $branch = $request->branch();
        if ($branch === null || $request->doctors()->isEmpty()) {
            return new Collection;
        }

        return AppointmentSession::query()->forBookingWindow($branch, $request->doctors(), $request->bookingWindow())->get();
    }
}
