<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Appointments\ApplyToSelectedAppointments;
use App\Actions\Appointments\ApproveAppointment;
use App\Actions\Appointments\RejectAppointment;
use App\Enums\AppointmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\AppointmentApprovalIndexRequest;
use App\Http\Requests\Staff\ApproveAppointmentRequest;
use App\Http\Requests\Staff\ApproveSelectedAppointmentsRequest;
use App\Http\Requests\Staff\RejectAppointmentRequest;
use App\Http\Resources\AppointmentApprovalResource;
use App\Http\Resources\SessionDoctorResource;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Support\ClinicClock;
use App\Support\ListSearch;
use App\Support\WhatsappSendChoice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class AppointmentApprovalController extends Controller
{
    public function index(AppointmentApprovalIndexRequest $request): Response
    {
        $filters = $request->filters();
        $practices = DoctorBranch::query()->operableBy($request->user(), 'appointments.manage')
            ->with(['doctor', 'branch'])->orderBy('doctor_id')->orderBy('branch_id')->get();
        $appointments = Appointment::query()->operableBy($request->user())->where('status', AppointmentStatus::PendingApproval)
            ->whereHas('session', function (Builder $sessions) use ($filters): void {
                $sessions->when($filters['doctor_id'] !== null, fn (Builder $query) => $query->where('doctor_id', $filters['doctor_id']))
                    ->when($filters['branch_id'] !== null, fn (Builder $query) => $query->where('branch_id', $filters['branch_id']));
                if ($filters['date'] !== null) {
                    $this->onLocalDate($sessions, $filters['date']);
                }
            });
        ListSearch::apply($appointments, $filters['q'], ['patient' => ['name', 'medical_record_number']]);
        $appointments->addSelect(['is_priority' => $this->prioritySessions()])->withAggregate('session', 'starts_at')
            ->orderByDesc('is_priority');
        $request->listSort()->apply($appointments, $request->validated());
        $appointments->with(['patient', 'rescheduledFromAppointment:id,status', 'events' => fn ($events) => $events->orderBy('occurred_at')->orderBy('id'),
            'session' => fn ($sessions) => $sessions->with(['doctor', 'branch'])
                ->withCount(['appointments as filled_capacity' => fn ($appointments) => $appointments->consumingCapacity()])]);

        return Inertia::render('staff/approvals/index', [
            'approvals' => AppointmentApprovalResource::collection($appointments->paginate($request->perPage())->withQueryString()),
            'doctors' => $practices->groupBy('doctor_id')->map(fn (Collection $pairs) => SessionDoctorResource::make($pairs)->resolve($request))->values()->all(),
            'filters' => $filters,
        ]);
    }

    /** @return Builder<AppointmentSession> */
    private function prioritySessions(): Builder
    {
        return AppointmentSession::query()->selectRaw('count(*)')
            ->whereColumn('appointment_sessions.id', 'appointments.appointment_session_id')
            ->whereIn('appointment_sessions.id', Appointment::query()->prioritySessions()->select('appointment_session_id'));
    }

    /** @param Builder<AppointmentSession> $sessions */
    private function onLocalDate(Builder $sessions, string $date): void
    {
        $timezones = Branch::query()->distinct()->pluck('timezone');
        $sessions->where(function (Builder $day) use ($timezones, $date): void {
            foreach ($timezones as $timezone) {
                $midnight = CarbonImmutable::parse($date, $timezone)->startOfDay();
                $day->orWhere(fn (Builder $local) => $local->whereHas('branch', fn (Builder $branch) => $branch->where('timezone', $timezone))
                    ->where('starts_at', '>=', ClinicClock::toUtc($midnight))->where('starts_at', '<', ClinicClock::toUtc($midnight->addDay())));
            }
        });
    }

    public function approve(ApproveAppointmentRequest $request, Appointment $appointment, ApproveAppointment $approveAppointment): RedirectResponse
    {
        $approved = $approveAppointment->handle($appointment, $request->user(), WhatsappSendChoice::fromRequest($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('appointments.approved', [
            'name' => $approved->patient->name, 'number' => $approved->queue_number,
        ])]);

        return back();
    }

    public function approveSelected(ApproveSelectedAppointmentsRequest $request, ApplyToSelectedAppointments $applyToSelected, ApproveAppointment $approveAppointment): RedirectResponse
    {
        $result = $applyToSelected->handle($request->ids(), $request->user(), 'appointments.manage',
            fn (Appointment $row, User $actor): Appointment => $approveAppointment->handle($row, $actor, WhatsappSendChoice::forSelected($request, $row->id)));
        Inertia::flash('toast', $result->toast('appointments.approved_selected'));

        return back();
    }

    public function reject(RejectAppointmentRequest $request, Appointment $appointment, RejectAppointment $rejectAppointment): RedirectResponse
    {
        $rejected = $rejectAppointment->handle($appointment, $request->user(), $request->validated('rejection_reason'), WhatsappSendChoice::fromRequest($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('appointments.rejected', ['name' => $rejected->patient->name])]);

        return back();
    }
}
