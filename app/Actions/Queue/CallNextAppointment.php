<?php

namespace App\Actions\Queue;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CallNextAppointment
{
    public function __construct(
        private readonly StartAppointmentService $startAppointmentService,
        private readonly EnsureSessionAllowsQueueAction $ensureSessionAllowsQueueAction,
    ) {}

    public function handle(AppointmentSession $session, User $actor): Appointment
    {
        return DB::transaction(function () use ($session, $actor): Appointment {
            // D-153: pilih setelah kunci agar reorder yang mendahului aksi ini sudah tercermin pada urutan.
            $currentSession = AppointmentSession::query()->with(['doctor', 'branch'])->lockForUpdate()->findOrFail($session->id);
            Gate::forUser($actor)->authorize('callNext', $currentSession);
            $this->ensureSessionAllowsQueueAction->ensureNotCancelled($currentSession);
            $next = $currentSession->appointments()->where('status', AppointmentStatus::Waiting)->orderBy('sort_order')->orderBy('id')->first();
            if ($next === null) {
                throw ValidationException::withMessages(['status' => trans('queue.no_waiting')]);
            }

            return $this->startAppointmentService->handle($next, $actor);
        });

    }
}
