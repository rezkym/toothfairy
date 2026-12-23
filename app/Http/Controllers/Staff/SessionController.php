<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Appointments\CancelSessionAppointments;
use App\Actions\Schedules\CreateManualSession;
use App\Actions\Schedules\UpdateSession;
use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\SessionIndexRequest;
use App\Http\Requests\Staff\StoreManualSessionRequest;
use App\Http\Requests\Staff\UpdateSessionRequest;
use App\Http\Resources\EnumOptionResource;
use App\Http\Resources\SessionDoctorResource;
use App\Http\Resources\SessionResource;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Support\AssistantClashWarning;
use App\Support\BranchSessionQuotas;
use App\Support\ClinicClock;
use App\Support\ListSearch;
use App\Support\WhatsappSendChoice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

class SessionController extends Controller
{
    public function index(SessionIndexRequest $request): Response
    {
        $filters = $request->filters();
        $practices = DoctorBranch::query()->operableBy($request->user())->with(['doctor', 'branch'])->orderBy('doctor_id')->orderBy('branch_id')->get();
        $sessions = $this->withinScope(AppointmentSession::query(), $request);
        $this->onLocalDate($sessions, $filters['date']);
        $sessions->when($filters['doctor_id'] !== null, fn (Builder $query) => $query->where('doctor_id', $filters['doctor_id']))
            ->when($filters['branch_id'] !== null, fn (Builder $query) => $query->where('branch_id', $filters['branch_id']));

        ListSearch::apply($sessions, $filters['q'], ['doctor' => 'display_name', 'branch' => 'name']);

        $request->listSort()->apply($sessions, $request->validated());

        $sessionPage = $sessions->with('branch')
            ->withCount(['appointments as filled_capacity' => $this->filterConsumingCapacity(...)])
            ->paginate($request->perPage())->withQueryString();
        $this->loadAffectedAppointments($sessionPage->getCollection());

        return Inertia::render('staff/sessions/index', [
            'sessions' => SessionResource::collection($sessionPage),
            'doctors' => $practices->groupBy('doctor_id')->map(fn (Collection $pairs) => (new SessionDoctorResource($pairs, withLateTolerance: true))->resolve($request))->values()->all(),
            'filters' => $filters,
            'branchQuotas' => BranchSessionQuotas::forBranches($practices->map(fn (DoctorBranch $practice): int => $practice->branch_id)->all()),
            'sessionStates' => EnumOptionResource::collection(SessionState::cases())->resolve($request),
        ]);
    }

    public function store(StoreManualSessionRequest $request, CreateManualSession $createManualSession, AssistantClashWarning $assistantClashWarning): RedirectResponse
    {
        $created = $createManualSession->handle($request->validated(), $request->user());

        return $this->saved('created', $assistantClashWarning->forSession($created, $request->user()));
    }

    public function update(UpdateSessionRequest $request, AppointmentSession $session, UpdateSession $updateSession, AssistantClashWarning $assistantClashWarning): RedirectResponse
    {
        $updated = $updateSession->handle($session, $request->validated(), $request->user(), $request->has('whatsapp_send')
            ? fn (int $appointmentId): WhatsappSendChoice => WhatsappSendChoice::forSession($request, $appointmentId) : null);

        return $this->saved('updated', $assistantClashWarning->forSession($updated, $request->user()));
    }

    /**
     * @param  Builder<AppointmentSession>  $query
     * @return Builder<AppointmentSession>
     */
    private function withinScope(Builder $query, SessionIndexRequest $request): Builder
    {
        if ($request->user()->hasRole('superadmin')) {
            return $query;
        }

        return $query->whereExists(DoctorBranch::query()->operableBy($request->user())->selectRaw('1')
            ->whereColumn('doctor_branches.doctor_id', 'appointment_sessions.doctor_id')->whereColumn('doctor_branches.branch_id', 'appointment_sessions.branch_id'));
    }

    /** @param Builder<AppointmentSession> $query */
    private function onLocalDate(Builder $query, string $date): void
    {
        $timezones = Branch::query()->distinct()->pluck('timezone');
        $query->where(function (Builder $day) use ($timezones, $date): void {
            foreach ($timezones as $timezone) {
                $midnight = CarbonImmutable::parse($date, $timezone)->startOfDay();
                $day->orWhere(fn (Builder $local) => $local->whereHas('branch', fn (Builder $branch) => $branch->where('timezone', $timezone))
                    ->where('starts_at', '>=', ClinicClock::toUtc($midnight))->where('starts_at', '<', ClinicClock::toUtc($midnight->addDay())));
            }
        });
    }

    private function saved(string $message, ?string $warning = null): RedirectResponse
    {
        Inertia::flash('toast', AssistantClashWarning::toast(trans('sessions.'.$message), $warning));

        return to_route('staff.sessions.index');
    }

    /** @param EloquentCollection<int, AppointmentSession> $sessions */
    private function loadAffectedAppointments(EloquentCollection $sessions): void
    {
        $idsBySession = Activity::query()->where('log_name', 'schedules')->where('description', 'update_session')
            ->where('subject_type', AppointmentSession::class)->whereIn('subject_id', $sessions->modelKeys())
            ->get(['subject_id', 'properties'])->groupBy('subject_id')->map(fn (Collection $changes): Collection => $changes
            ->flatMap(fn (Activity $change): array => $change->properties->get('affected_appointment_ids', []))->unique()->values());
        $cancelledIdsBySession = $this->appointmentIdsCancelledWithSession($sessions);
        $appointmentsBySession = Appointment::query()->with('patient.accountUser')->whereIn('appointment_session_id', $sessions->modelKeys())
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $affected) => $affected->consumingCapacity()->whereIn('id', $idsBySession->flatten(1)))
                ->orWhere(fn (Builder $cancelled) => $cancelled->where('status', AppointmentStatus::Cancelled)->whereIn('id', $cancelledIdsBySession->flatten(1))))
            ->orderBy('id')->get()->groupBy('appointment_session_id');
        foreach ($sessions as $session) {
            $appointments = $appointmentsBySession->get($session->id, new EloquentCollection);
            $session->setRelation('affectedAppointments', $appointments->whereIn('id', $idsBySession->get($session->id, collect())
                ->merge($cancelledIdsBySession->get($session->id, [])))->values());
        }
    }

    /**
     * Pendaftaran yang batal karena sesinya dibatalkan, per sesi; pembatalan oleh pasien atau petugas sendiri tidak termasuk [D-645].
     *
     * @param  EloquentCollection<int, AppointmentSession>  $sessions
     * @return Collection<int, Collection<int, int>>
     */
    private function appointmentIdsCancelledWithSession(EloquentCollection $sessions): Collection
    {
        return Activity::query()->where('log_name', 'appointments')->where('description', 'cancel_appointment')
            ->where('subject_type', Appointment::class)
            ->whereIn('subject_id', Appointment::query()->select('id')->whereIn('appointment_session_id', $sessions->modelKeys())->where('status', AppointmentStatus::Cancelled))
            ->where('properties->method', CancelSessionAppointments::AUDIT_METHOD)
            ->get(['subject_id', 'properties'])
            ->groupBy(fn (Activity $cancellation): int => $cancellation->properties->get('appointment_session_id'))
            ->map(fn (Collection $cancellations): Collection => $cancellations->map(fn (Activity $cancellation): int => $cancellation->subject_id)->values());
    }

    /** @param Builder<Appointment> $query */
    private function filterConsumingCapacity(Builder $query): void
    {
        $query->consumingCapacity();
    }
}
