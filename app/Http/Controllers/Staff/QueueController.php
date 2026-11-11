<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Queue\CheckInAppointment;
use App\Actions\Queue\CompleteAppointment;
use App\Actions\Queue\MarkAppointmentNoShow;
use App\Actions\Queue\MarkLateAppointments;
use App\Actions\Queue\ReorderQueue;
use App\Actions\Queue\RestoreAppointmentToQueue;
use App\Actions\Queue\StartAppointmentService;
use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\CallNextAppointmentRequest;
use App\Http\Requests\Staff\CheckInAppointmentRequest;
use App\Http\Requests\Staff\CompleteAppointmentRequest;
use App\Http\Requests\Staff\MarkAppointmentNoShowRequest;
use App\Http\Requests\Staff\QueueShowRequest;
use App\Http\Requests\Staff\ReorderQueueRequest;
use App\Http\Requests\Staff\RestoreAppointmentToQueueRequest;
use App\Http\Requests\Staff\StartAppointmentServiceRequest;
use App\Http\Resources\QueueAppointmentResource;
use App\Http\Resources\QueueSessionOptionResource;
use App\Http\Resources\QueueSessionResource;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Halaman dan aksi antrean petugas [D-148]; aturan transisi ada di Action D-147. */
class QueueController extends Controller
{
    /** Status yang tampil sebagai baris antrean; pending_approval, rejected, dan cancelled bukan bagian antrean. */
    private const ROW_STATUSES = [
        AppointmentStatus::Registered, AppointmentStatus::Waiting, AppointmentStatus::InService,
        AppointmentStatus::Late, AppointmentStatus::Completed, AppointmentStatus::NoShow,
    ];

    public function show(QueueShowRequest $request, MarkLateAppointments $markLateAppointments): Response
    {
        $options = $this->optionSessions($request->user())->get();
        $session = $request->sessionId() === null ? $this->defaultSession($options) : $options->firstWhere('id', $request->sessionId());
        abort_if($session === null && $request->sessionId() !== null, 404);
        if ($session !== null) {
            // D-150 (PRD §7.5): evaluasi Terlambat sebelum baris dan props disusun; refresh agar queue_version mutakhir.
            $markLateAppointments->handle($session);
            $session->refresh();
        }

        $rows = $session === null ? new Collection : Appointment::query()->with('patient')
            ->where('appointment_session_id', $session->id)->whereIn('status', self::ROW_STATUSES)
            ->orderBy('sort_order')->orderBy('id')->get();
        $serving = $rows->where('status', AppointmentStatus::InService)->sortBy('id')->first();
        $someoneInService = $serving !== null;
        $reorderIds = $rows->whereIn('status', ReorderQueue::REORDERABLE_STATUSES)->values()->modelKeys();

        return Inertia::render('staff/queue/show', [
            'session' => $session === null ? null : (new QueueSessionResource($session, $serving?->queue_number))->resolve($request),
            'sessions' => QueueSessionOptionResource::collection($options)->resolve($request),
            'counts' => [
                'registered' => $rows->where('status', AppointmentStatus::Registered)->count(),
                'waiting' => $rows->where('status', AppointmentStatus::Waiting)->count(),
                'late' => $rows->where('status', AppointmentStatus::Late)->count(),
                'completed' => $rows->where('status', AppointmentStatus::Completed)->count(),
            ],
            'appointments' => $rows->map(fn (Appointment $row): array => (new QueueAppointmentResource($row, $someoneInService))->resolve($request))->all(),
            'call_next' => $this->callNextState($session, $rows, $serving),
            'reorder' => ['enabled' => count($reorderIds) >= ReorderQueue::MIN_APPOINTMENTS, 'appointment_ids' => $reorderIds],
            'filters' => ['session_id' => $session?->id],
        ]);
    }

    public function checkIn(CheckInAppointmentRequest $request, Appointment $appointment, CheckInAppointment $checkInAppointment): RedirectResponse
    {
        return $this->done('checked_in', $checkInAppointment->handle($appointment, $request->user()));
    }

    public function startService(StartAppointmentServiceRequest $request, Appointment $appointment, StartAppointmentService $startAppointmentService): RedirectResponse
    {
        return $this->done('called', $startAppointmentService->handle($appointment, $request->user()));
    }

    public function complete(CompleteAppointmentRequest $request, Appointment $appointment, CompleteAppointment $completeAppointment): RedirectResponse
    {
        return $this->done('completed', $completeAppointment->handle($appointment, $request->user()));
    }

    public function markNoShow(MarkAppointmentNoShowRequest $request, Appointment $appointment, MarkAppointmentNoShow $markAppointmentNoShow): RedirectResponse
    {
        return $this->done('marked_no_show', $markAppointmentNoShow->handle($appointment, $request->user()));
    }

    public function restore(RestoreAppointmentToQueueRequest $request, Appointment $appointment, RestoreAppointmentToQueue $restoreAppointmentToQueue): RedirectResponse
    {
        return $this->done('restored', $restoreAppointmentToQueue->handle($appointment, $request->user(), $request->afterAppointmentId()));
    }

    public function callNext(CallNextAppointmentRequest $request, AppointmentSession $session, StartAppointmentService $startAppointmentService): RedirectResponse
    {
        $called = DB::transaction(function () use ($request, $session, $startAppointmentService): Appointment {
            // D-153: pilih setelah kunci agar reorder yang mendahului aksi ini sudah tercermin pada urutan.
            $currentSession = AppointmentSession::query()->with(['doctor', 'branch'])->lockForUpdate()->findOrFail($session->id);
            Gate::forUser($request->user())->authorize('callNext', $currentSession);
            $next = $currentSession->appointments()->where('status', AppointmentStatus::Waiting)->orderBy('sort_order')->orderBy('id')->first();
            if ($next === null) {
                throw ValidationException::withMessages(['status' => trans('queue.no_waiting')]);
            }

            return $startAppointmentService->handle($next, $request->user());
        });

        return $this->done('called', $called);
    }

    public function reorder(ReorderQueueRequest $request, AppointmentSession $session, ReorderQueue $reorderQueue): RedirectResponse
    {
        $reorderQueue->handle($session, $request->orderedAppointmentIds(), $request->user(), $request->validated('reason'));
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('queue.reordered')]);

        return back();
    }

    private function done(string $message, Appointment $appointment): RedirectResponse
    {
        $appointment->loadMissing('patient');
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('queue.'.$message, [
            'name' => $appointment->patient->name, 'number' => $appointment->queue_number,
        ])]);

        return back();
    }

    /**
     * Sesi dalam scope `queue.manage` pada tanggal lokal cabang hari ini atau sedang berjalan, tanpa cancelled (D-148).
     *
     * @return Builder<AppointmentSession>
     */
    private function optionSessions(User $user): Builder
    {
        $now = now('UTC');
        $timezones = Branch::query()->distinct()->pluck('timezone');
        $sessions = AppointmentSession::query()->with(['doctor', 'branch'])->where('state', '!=', SessionState::Cancelled)
            ->where(function (Builder $day) use ($now, $timezones): void {
                $day->where(fn (Builder $running) => $running->where('starts_at', '<=', $now)->where('ends_at', '>', $now));
                foreach ($timezones as $timezone) {
                    $midnight = ClinicClock::toBranchTimezone($now, $timezone)->startOfDay();
                    $day->orWhere(fn (Builder $local) => $local->whereHas('branch', fn (Builder $branch) => $branch->where('timezone', $timezone))
                        ->where('starts_at', '>=', ClinicClock::toUtc($midnight))->where('starts_at', '<', ClinicClock::toUtc($midnight->addDay())));
                }
            });
        if (! $user->hasRole('superadmin')) {
            $sessions->whereExists(DoctorBranch::query()->operableBy($user, 'queue.manage')->selectRaw('1')
                ->whereColumn('doctor_branches.doctor_id', 'appointment_sessions.doctor_id')
                ->whereColumn('doctor_branches.branch_id', 'appointment_sessions.branch_id'));
        }

        return $sessions->orderBy('starts_at')->orderBy('id');
    }

    /**
     * Berjalan (starts_at terkecil) → berikutnya (starts_at terkecil) → yang terakhir selesai (starts_at terbesar).
     *
     * @param  Collection<int, AppointmentSession>  $options
     */
    private function defaultSession(Collection $options): ?AppointmentSession
    {
        $now = CarbonImmutable::now('UTC');

        return $options->first(fn (AppointmentSession $session): bool => $session->starts_at <= $now && $session->ends_at > $now)
            ?? $options->first(fn (AppointmentSession $session): bool => $session->starts_at > $now)
            ?? $options->last();
    }

    /**
     * @param  Collection<int, Appointment>  $rows
     * @return array{enabled: bool, reason: string|null}
     */
    private function callNextState(?AppointmentSession $session, Collection $rows, ?Appointment $serving): array
    {
        if ($session === null) {
            return ['enabled' => false, 'reason' => null];
        }
        if ($serving !== null) {
            return ['enabled' => false, 'reason' => trans('queue.another_in_service', ['number' => $serving->queue_number])];
        }
        if ($rows->where('status', AppointmentStatus::Waiting)->isEmpty()) {
            return ['enabled' => false, 'reason' => trans('queue.no_waiting')];
        }

        return ['enabled' => true, 'reason' => null];
    }
}
