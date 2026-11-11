<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Queue\CheckInAppointment;
use App\Actions\Queue\CompleteAppointment;
use App\Actions\Queue\MarkAppointmentNoShow;
use App\Actions\Queue\ReorderQueue;
use App\Actions\Queue\RestoreAppointmentToQueue;
use App\Actions\Queue\StartAppointmentService;
use App\Enums\AppointmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\CallNextAppointmentRequest;
use App\Http\Requests\Staff\CheckInAppointmentRequest;
use App\Http\Requests\Staff\CompleteAppointmentRequest;
use App\Http\Requests\Staff\MarkAppointmentNoShowRequest;
use App\Http\Requests\Staff\QueueShowRequest;
use App\Http\Requests\Staff\ReorderQueueRequest;
use App\Http\Requests\Staff\RestoreAppointmentToQueueRequest;
use App\Http\Requests\Staff\StartAppointmentServiceRequest;
use App\Http\Resources\QueueSessionOptionResource;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Support\StaffQueueData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Halaman dan aksi antrean petugas [D-148]; aturan transisi ada di Action D-147. */
class QueueController extends Controller
{
    public function show(QueueShowRequest $request, StaffQueueData $queueData): Response
    {
        $options = $queueData->optionSessions($request->user())->get();
        $session = $request->sessionId() === null ? $queueData->defaultSession($options) : $options->firstWhere('id', $request->sessionId());
        abort_if($session === null && $request->sessionId() !== null, 404);

        return Inertia::render('staff/queue/show', [
            ...$queueData->buildProps($request, $session),
            'sessions' => QueueSessionOptionResource::collection($options)->resolve($request),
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
}
