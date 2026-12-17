<?php

namespace App\Actions\Queue;

use App\Enums\SessionDelayAction;
use App\Models\AppointmentSession;
use App\Models\Doctor;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Menghapus jadwal mundur aktif satu sesi (domains/03-schedule-sessions/spec.md §Jadwal mundur; domains/03-schedule-sessions/data.md §1, §3):
 * kelima kolom dikosongkan, satu baris riwayat `removed` berisi menit, alasan, dan catatan yang dihapus, dan `queue_version` naik satu.
 */
class RemoveSessionDelay
{
    public function handle(AppointmentSession $session, User $actor): void
    {
        // Id dokter dibaca sebelum transaksi; bacaan biasa di luar transaksi tidak membuka snapshot.
        $doctorId = AppointmentSession::query()->whereKey($session->id)->valueOrFail('doctor_id');

        DB::transaction(function () use ($session, $actor, $doctorId): void {
            Doctor::query()->whereKey($doctorId)->sharedLock()->firstOrFail();
            $current = AppointmentSession::query()->lockForUpdate()->findOrFail($session->id);
            $current->load(['doctor', 'branch']);
            Gate::forUser($actor)->authorize('manageDelay', $current);
            $hasUnserved = $current->appointments()->whereIn('status', AppointmentSession::UNSERVED_STATUSES)->exists();
            $active = $current->activeDelayMinutes(now('UTC'), $hasUnserved);
            if ($active === null) {
                throw ValidationException::withMessages(['status' => trans('queue.delay.inactive')]);
            }

            $current->delayHistories()->create([
                'action' => SessionDelayAction::Removed, 'old_minutes' => $active, 'new_minutes' => null,
                'reason' => $current->delay_reason, 'note' => $current->delay_note,
                'actor_user_id' => $actor->id, 'applied_to_following_sessions' => false,
            ]);
            $current->forceFill(array_fill_keys(AppointmentSession::DELAY_COLUMNS, null));
            $current->queue_version++;
            $current->save();
        });
    }
}
