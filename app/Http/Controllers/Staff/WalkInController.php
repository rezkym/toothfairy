<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Appointments\CreateStaffAppointment;
use App\Actions\Patients\AddFamilyMember;
use App\Actions\Patients\CreatePatient;
use App\Actions\Patients\CreateTemporaryAccount;
use App\Enums\AccountStatus;
use App\Enums\FamilyRelationship;
use App\Exceptions\AppointmentCapacityExceeded;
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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class WalkInController extends Controller
{
    public function __construct(
        private readonly CreateStaffAppointment $createStaffAppointment,
        private readonly CreateTemporaryAccount $createTemporaryAccount,
        private readonly CreatePatient $createPatient,
        private readonly AddFamilyMember $addFamilyMember,
    ) {}

    public function create(WalkInCreateRequest $request): Response
    {
        $schedule = (new PublicScheduleResource($request, $this->sessions($request)))->resolve($request);
        $patient = $request->selectedPatient();
        $appointments = $patient === null ? new Collection : Appointment::query()->consumingCapacity()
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
        $phone = $request->normalizedPhone();
        $patients = Patient::query()->with('accountUser')->where(function (Builder $query) use ($request, $phone): void {
            $query->where('name', 'like', $request->namePattern())->orWhere('medical_record_number', $request->validated('q'))
                ->orWhere('nik', $request->validated('q'));
            if ($phone !== null) {
                $query->orWhere('phone', $phone)->orWhereHas('accountUser', fn (Builder $accounts) => $accounts->where('phone', $phone));
            }
        })->orderBy('name')->orderBy('id')->limit(SearchWalkInPatientsRequest::RESULT_LIMIT)->get();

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
                $query->where('name', 'like', $request->namePattern());
                if ($phone !== null) {
                    $query->orWhere('phone', $phone);
                }
            })->orderBy('name')->orderBy('id')->limit(SearchWalkInAccountsRequest::RESULT_LIMIT)->get(['id', 'name', 'phone']);

        return WalkInAccountResource::collection($accounts);
    }

    public function store(StoreWalkInAppointmentRequest $request): RedirectResponse|JsonResponse
    {
        try {
            $appointment = $this->createAppointment($request);
        } catch (AppointmentCapacityExceeded $exception) {
            return $this->capacityExceeded($request, $exception);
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

    private function createAppointment(StoreWalkInAppointmentRequest $request): Appointment
    {
        return DB::transaction(function () use ($request): Appointment {
            // Kunci sesi sebelum lookup pasien/pemilik agar seluruh jalur memakai urutan kunci yang sama.
            $session = AppointmentSession::query()->lockForUpdate()->findOrFail($request->appointmentSession()->id);
            $actor = $request->user();
            $attributes = $request->validated();
            $patient = match ($request->patientMode()) {
                'existing' => $request->patient(),
                'temporary_account' => Patient::query()->where('account_user_id', $this->createTemporaryAccount->handle($attributes, $actor, $session)->id)->sole(),
                'offline' => $this->createPatient->handle($attributes, $actor, $session),
                'family_member' => $this->addFamilyMember->handle($request->owner(), $attributes, $actor, $session),
            };

            return $this->createStaffAppointment->handle($actor, $patient, $session);
        });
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
