<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Schedules\CreateManualSession;
use App\Actions\Schedules\UpdateSession;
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
use App\Models\SystemSetting;
use App\Support\ClinicClock;
use App\Support\ListPagination;
use App\Support\ListSearch;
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
            ->paginate(ListPagination::PER_PAGE)->withQueryString();
        $this->loadAffectedAppointments($sessionPage->getCollection());

        return Inertia::render('staff/sessions/index', [
            'sessions' => SessionResource::collection($sessionPage),
            'doctors' => $practices->groupBy('doctor_id')->map(fn (Collection $pairs) => (new SessionDoctorResource($pairs))->resolve($request))->values()->all(),
            'filters' => $filters,
            'sessionSettings' => ['default_session_capacity' => SystemSetting::query()->findOrFail('default_session_capacity')->value],
            'sessionStates' => EnumOptionResource::collection(SessionState::cases())->resolve($request),
        ]);
    }

    public function store(StoreManualSessionRequest $request, CreateManualSession $createManualSession): RedirectResponse
    {
        $createManualSession->handle($request->validated(), $request->user());

        return $this->saved('created');
    }

    public function update(UpdateSessionRequest $request, AppointmentSession $session, UpdateSession $updateSession): RedirectResponse
    {
        $updateSession->handle($session, $request->validated(), $request->user());

        return $this->saved('updated');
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

    private function saved(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('sessions.'.$message)]);

        return to_route('staff.sessions.index');
    }

    /** @param EloquentCollection<int, AppointmentSession> $sessions */
    private function loadAffectedAppointments(EloquentCollection $sessions): void
    {
        $idsBySession = Activity::query()->where('log_name', 'schedules')->where('description', 'update_session')
            ->where('subject_type', AppointmentSession::class)->whereIn('subject_id', $sessions->modelKeys())
            ->get(['subject_id', 'properties'])->groupBy('subject_id')->map(fn (Collection $changes): Collection => $changes
            ->flatMap(fn (Activity $change): array => $change->properties->get('affected_appointment_ids', []))->unique()->values());
        $appointmentsBySession = Appointment::query()->with('patient')->consumingCapacity()
            ->whereIn('id', $idsBySession->flatten(1))->whereIn('appointment_session_id', $sessions->modelKeys())
            ->orderBy('id')->get()->groupBy('appointment_session_id');
        foreach ($sessions as $session) {
            $appointments = $appointmentsBySession->get($session->id, new EloquentCollection);
            $session->setRelation('affectedAppointments', $appointments->whereIn('id', $idsBySession->get($session->id, collect()))->values());
        }
    }

    /** @param Builder<Appointment> $query */
    private function filterConsumingCapacity(Builder $query): void
    {
        $query->consumingCapacity();
    }
}
