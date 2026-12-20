<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Appointments\ApplyToSelectedAppointments;
use App\Actions\Queue\CallNextAppointment;
use App\Actions\Queue\CheckInAppointment;
use App\Actions\Queue\CompleteAppointment;
use App\Actions\Queue\MarkAppointmentNoShow;
use App\Actions\Queue\ReorderQueue;
use App\Actions\Queue\RestoreAppointmentToQueue;
use App\Actions\Queue\StartAppointmentService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\CallNextAppointmentRequest;
use App\Http\Requests\Staff\CheckInAppointmentRequest;
use App\Http\Requests\Staff\CompleteAppointmentRequest;
use App\Http\Requests\Staff\MarkAppointmentNoShowRequest;
use App\Http\Requests\Staff\MarkSelectedAppointmentsNoShowRequest;
use App\Http\Requests\Staff\QueueShowRequest;
use App\Http\Requests\Staff\ReorderQueueRequest;
use App\Http\Requests\Staff\RestoreAppointmentToQueueRequest;
use App\Http\Requests\Staff\StartAppointmentServiceRequest;
use App\Http\Resources\QueueSessionOptionResource;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\User;
use App\Support\StaffQueueData;
use App\Support\WhatsappSendChoice;
use Illuminate\Http\RedirectResponse;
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
            'delayForm' => $queueData->delayForm($request, $session),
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
        return $this->done('marked_no_show', $markAppointmentNoShow->handle($appointment, $request->user(), WhatsappSendChoice::fromRequest($request)));
    }

    public function markSelectedNoShow(MarkSelectedAppointmentsNoShowRequest $request, ApplyToSelectedAppointments $applyToSelected, MarkAppointmentNoShow $markAppointmentNoShow): RedirectResponse
    {
        $result = $applyToSelected->handle($request->ids(), $request->user(), 'queue.manage',
            fn (Appointment $row, User $actor): Appointment => $markAppointmentNoShow->handle($row, $actor, WhatsappSendChoice::forSelected($request, $row->id)));
        Inertia::flash('toast', $result->toast('queue.marked_no_show_selected'));

        return back();
    }

    public function restore(RestoreAppointmentToQueueRequest $request, Appointment $appointment, RestoreAppointmentToQueue $restoreAppointmentToQueue): RedirectResponse
    {
        return $this->done('restored', $restoreAppointmentToQueue->handle($appointment, $request->user(), $request->afterAppointmentId(), $request->confirmFullSession()));
    }

    public function callNext(CallNextAppointmentRequest $request, AppointmentSession $session, CallNextAppointment $callNextAppointment): RedirectResponse
    {
        $called = $callNextAppointment->handle($session, $request->user());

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
