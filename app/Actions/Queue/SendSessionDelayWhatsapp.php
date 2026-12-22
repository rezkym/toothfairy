<?php

namespace App\Actions\Queue;

use App\Actions\Whatsapp\QueueAppointmentWhatsapp;
use App\Enums\AppointmentWhatsappType;
use App\Enums\WhatsappRecipientChoice;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\AppointmentWhatsappMessage as MessageLink;
use App\Models\Doctor;
use App\Models\SessionDelayHistory;
use App\Models\User;
use App\Support\AppointmentWhatsappMessage;
use App\Support\AppointmentWhatsappRecipients;
use App\Support\ClinicClock;
use App\Support\SessionDelayNotice;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Kirim jadwal mundur (09-notifications/spec §4.11, D-930–D-935). Kunci bersama dokter, lalu kunci tulis semua sesi
 * urut id sebelum bacaan biasa agar permintaan kedua melihat kaitan dan perubahan terakhir setelah menunggu.
 *
 * @phpstan-type Result array{queued: int, missing: int, no_recipient?: bool}
 */
class SendSessionDelayWhatsapp
{
    public function __construct(
        private readonly AppointmentWhatsappRecipients $recipients,
        private readonly AppointmentWhatsappMessage $message,
        private readonly QueueAppointmentWhatsapp $queue,
    ) {}

    /**
     * @param  list<int>  $historyIds
     * @return Result
     */
    public function handle(AppointmentSession $session, array $historyIds, User $actor): array
    {
        $requested = SessionDelayHistory::query()->whereKey($historyIds)->get(['id', 'appointment_session_id']);
        abort_unless($requested->count() === count($historyIds), 404);

        // Dokter sesi tidak berubah. Jangan mengunci sesi dokter lain di bawah kunci dokter asal.
        $ids = $requested->pluck('appointment_session_id')->push($session->id)->unique()->values();
        $doctors = AppointmentSession::query()->whereKey($ids->all())->pluck('doctor_id', 'id');
        abort_unless($doctors->count() === $ids->count() && $doctors->unique()->count() === 1, 404);
        $doctorId = $doctors->get($session->id);

        return DB::transaction(function () use ($doctorId, $ids, $session, $actor, $historyIds): array {
            Doctor::query()->whereKey($doctorId)->sharedLock()->firstOrFail();
            $sessions = AppointmentSession::query()->whereKey($ids->all())->orderBy('id')->lockForUpdate()->get();
            $sessions->load(['doctor', 'branch'])->loadCount(AppointmentSession::unservedCount());
            $histories = SessionDelayHistory::query()->whereKey($historyIds)->get();
            $origin = $sessions->findOrFail($session->id);
            Gate::forUser($actor)->inspect('manageDelay', $origin)->authorize();
            foreach ($sessions as $candidate) {
                if ($candidate->is($origin)) {
                    continue;
                }
                abort_unless($candidate->starts_at->greaterThan($origin->starts_at)
                    && $this->localDate($candidate) === $this->localDate($origin)
                    && Gate::forUser($actor)->inspect('manageDelay', $candidate)->allowed(), 404);
            }
            abort_unless($histories->count() === count($historyIds) && $histories->every(SessionDelayNotice::isMinuteChanging(...)), 404);
            $current = SessionDelayNotice::currentHistoryIds($histories, $sessions, now('UTC'));
            if ($current === []) {
                throw ValidationException::withMessages(['status' => trans('queue.delay.whatsapp_stale')]);
            }

            return $this->enqueue($histories->only($current)->keyBy('appointment_session_id'), $sessions->keyBy('id'), $actor);
        });
    }

    private function localDate(AppointmentSession $session): string
    {
        return ClinicClock::toBranchTimezone($session->starts_at, $session->branch->timezone)->toDateString();
    }

    /**
     * @param  Collection<int, SessionDelayHistory>  $histories  berkunci id sesi
     * @param  Collection<int, AppointmentSession>  $sessions  berkunci id sesi
     * @return Result
     */
    private function enqueue(Collection $histories, Collection $sessions, User $actor): array
    {
        $appointments = Appointment::query()->whereIn('appointment_session_id', $histories->keys())
            ->whereIn('status', AppointmentSession::DELAY_NOTICE_STATUSES)->with('patient.accountUser')
            ->orderBy('sort_order')->orderBy('id')->get();
        if ($appointments->isEmpty()) {
            return ['queued' => 0, 'missing' => 0, 'no_recipient' => true];
        }

        $sent = [];
        $links = MessageLink::query()->whereIn('session_delay_history_id', $histories->modelKeys())
            ->whereIn('appointment_id', $appointments->modelKeys())->get(['appointment_id', 'session_delay_history_id', 'recipient_role']);
        foreach ($links as $link) {
            $sent[$link->appointment_id][$link->getAttribute('session_delay_history_id')][] = $link->recipient_role;
        }

        $queued = $missing = 0;
        $choice = WhatsappRecipientChoice::MemberAndAccount;
        $type = AppointmentWhatsappType::SessionDelayed;
        foreach ($appointments as $appointment) {
            $sessionId = $appointment->appointment_session_id;
            $appointment->setRelation('session', $sessions[$sessionId]);
            $history = $histories[$sessionId];
            $targets = $this->recipients->resolve($appointment->patient, $choice, false);
            if ($targets === []) {
                $missing++;

                continue;
            }
            $skipRoles = $sent[$appointment->id][$history->id] ?? [];
            if (! array_any($targets, fn (array $target): bool => ! in_array($target['role'], $skipRoles, true))) {
                continue;
            }
            $text = $this->message->compose($type, $appointment, null, $history->new_minutes);
            if ($this->queue->handle($appointment, $type, $text, $actor, $choice, null, $history->new_minutes, $history->id, $skipRoles) > 0) {
                $queued++;
            }
        }
        if ($queued === 0 && $appointments->count() > $missing) {
            throw ValidationException::withMessages(['status' => trans('queue.delay.whatsapp_already_sent')]);
        }

        return ['queued' => $queued, 'missing' => $missing];
    }
}
