<?php

namespace App\Actions\Queue;

use App\Actions\Appointments\RecordAppointmentEvent;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** D-153, QUEUE-02: daftar lengkap antrean yang boleh dipindah, tanpa mengubah posisi milik status lain. */
class ReorderQueue
{
    public const REORDERABLE_STATUSES = [AppointmentStatus::Registered, AppointmentStatus::Waiting, AppointmentStatus::Late];

    public const MIN_APPOINTMENTS = 2;

    /** Batas unsignedSmallInteger appointments.sort_order (domains/04-booking/data.md §1.1). */
    private const MAX_SORT_ORDER = 65535;

    public function __construct(
        private readonly RecordAppointmentEvent $recordAppointmentEvent,
        private readonly EnsureSessionAllowsQueueAction $ensureSessionAllowsQueueAction,
    ) {}

    /** @param list<int> $orderedAppointmentIds */
    public function handle(AppointmentSession $session, array $orderedAppointmentIds, User $actor, string $reason): AppointmentSession
    {
        return DB::transaction(function () use ($session, $orderedAppointmentIds, $actor, $reason): AppointmentSession {
            $currentSession = AppointmentSession::query()->with(['doctor', 'branch'])->lockForUpdate()->findOrFail($session->id);
            Gate::forUser($actor)->authorize('reorder', $currentSession);
            $this->ensureSessionAllowsQueueAction->ensureNotCancelled($currentSession);
            $appointments = $currentSession->appointments()->whereIn('status', self::REORDERABLE_STATUSES)->get();
            $this->ensureCompleteOrder($orderedAppointmentIds, $appointments);
            $sortOrders = $this->availableSortOrders($currentSession, count($orderedAppointmentIds));
            $appointmentsById = $appointments->keyBy('id')->all();

            foreach ($orderedAppointmentIds as $index => $id) {
                $appointment = $appointmentsById[$id];
                $fromSortOrder = $appointment->sort_order;
                if ($fromSortOrder === $sortOrders[$index]) {
                    continue;
                }

                $appointment->update(['sort_order' => $sortOrders[$index]]);
                $this->recordAppointmentEvent->reordered($appointment, fromSortOrder: $fromSortOrder, actor: $actor, reason: $reason);
            }
            $currentSession->increment('queue_version');

            return $currentSession;
        });
    }

    /**
     * @param  list<int>  $orderedAppointmentIds
     * @param  Collection<int, Appointment>  $appointments
     */
    private function ensureCompleteOrder(array $orderedAppointmentIds, Collection $appointments): void
    {
        $expectedIds = $appointments->modelKeys();
        sort($expectedIds);
        sort($orderedAppointmentIds);
        if (count($orderedAppointmentIds) < self::MIN_APPOINTMENTS || $orderedAppointmentIds !== $expectedIds) {
            throw ValidationException::withMessages(['ordered_appointment_ids' => trans('queue.invalid_order')]);
        }
    }

    /** @return list<int> */
    private function availableSortOrders(AppointmentSession $session, int $count): array
    {
        $occupied = array_fill_keys($session->appointments()->whereNotIn('status', self::REORDERABLE_STATUSES)
            ->whereNotNull('sort_order')->pluck('sort_order')->all(), true);
        $sortOrders = [];
        for ($candidate = 1; count($sortOrders) < $count; $candidate++) {
            if ($candidate > self::MAX_SORT_ORDER) {
                throw ValidationException::withMessages(['ordered_appointment_ids' => trans('queue.order_unavailable')]);
            }
            if (! isset($occupied[$candidate])) {
                $sortOrders[] = $candidate;
            }
        }

        return $sortOrders;
    }
}
