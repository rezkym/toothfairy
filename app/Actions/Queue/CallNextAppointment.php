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
        // D-638 (c): baris pasien harus terkunci sebelum bacaan biasa mana pun (snapshot REPEATABLE READ), dan bacaan mengunci pada
        // `appointments` dilarang (gap lock, 04-booking/data.md §3). Kandidat dibaca di luar transaksi lalu diperiksa lagi setelah
        // kunci; bila antrean berubah di antara dua bacaan, putaran diulang dengan kandidat baru.
        do {
            $candidate = $this->firstWaiting($session->id);
            $called = DB::transaction(fn (): ?Appointment => $this->callIfStillNext($session, $candidate, $actor));
        } while ($called === null);

        return $called;
    }

    private function callIfStillNext(AppointmentSession $session, ?Appointment $candidate, User $actor): ?Appointment
    {
        // D-153: pilih setelah kunci agar reorder yang mendahului aksi ini sudah tercermin pada urutan.
        $currentSession = $this->startAppointmentService->lockForCall($session->doctor_id, $session->id, $candidate?->patient_id);
        $currentSession->load(['doctor', 'branch']);
        Gate::forUser($actor)->authorize('callNext', $currentSession);
        $this->ensureSessionAllowsQueueAction->ensureNotCancelled($currentSession);
        $next = $this->firstWaiting($currentSession->id);
        if ($next?->id !== $candidate?->id) {
            return null;
        }
        if ($next === null) {
            throw ValidationException::withMessages(['status' => trans('queue.no_waiting')]);
        }

        return $this->startAppointmentService->handle($next, $actor);
    }

    private function firstWaiting(int $sessionId): ?Appointment
    {
        return Appointment::query()->where('appointment_session_id', $sessionId)->where('status', AppointmentStatus::Waiting)
            ->orderBy('sort_order')->orderBy('id')->first();
    }
}
