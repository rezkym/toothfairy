<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Queue\RemoveSessionDelay;
use App\Actions\Queue\SaveSessionDelay;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\SaveSessionDelayRequest;
use App\Models\AppointmentSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Pasang, ubah, dan hapus jadwal mundur dari halaman antrean (domains/05-queue/backend.md §1, §7). */
class SessionDelayController extends Controller
{
    public function update(SaveSessionDelayRequest $request, AppointmentSession $session, SaveSessionDelay $saveSessionDelay): RedirectResponse
    {
        $delay = $request->delay();
        $result = $saveSessionDelay->handle($session, $delay, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => $this->savedMessage($result, $delay['minutes'])]);

        if ($result['notice_recipient_count'] > 0) {
            Inertia::flash('delayWhatsapp', [
                'session_id' => $session->id, 'history_ids' => $result['notice_history_ids'], 'recipient_count' => $result['notice_recipient_count'],
            ]);
        }

        return back();
    }

    public function destroy(Request $request, AppointmentSession $session, RemoveSessionDelay $removeSessionDelay): RedirectResponse
    {
        $removeSessionDelay->handle($session, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('queue.delay.removed')]);

        return back();
    }

    /** @param array{saved_following: int, skipped_following: int} $result */
    private function savedMessage(array $result, int $minutes): string
    {
        $message = $result['saved_following'] > 0
            ? trans('queue.delay.saved_with_following', ['count' => $result['saved_following']])
            : trans('queue.delay.saved');
        if ($result['skipped_following'] > 0) {
            $message .= trans('queue.delay.following_skipped', ['skipped' => $result['skipped_following'], 'minutes' => $minutes]);
        }

        return $message;
    }
}
