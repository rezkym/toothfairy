<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Queue\SendSessionDelayWhatsapp;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\SendSessionDelayWhatsappRequest;
use App\Models\AppointmentSession;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class SessionDelayWhatsappController extends Controller
{
    public function store(SendSessionDelayWhatsappRequest $request, AppointmentSession $session, SendSessionDelayWhatsapp $send): RedirectResponse
    {
        $result = $send->handle($session, $request->historyIds(), $request->user());
        $queued = $result['queued'];
        $missing = $result['missing'];
        if ($queued > 0) {
            $message = trans('queue.delay.whatsapp_queued', ['count' => $queued]);
            if ($missing > 0) {
                $message .= trans('queue.delay.whatsapp_missing', ['missing' => $missing]);
            }
        } else {
            $message = ($result['no_recipient'] ?? false)
                ? trans('queue.delay.whatsapp_no_recipient')
                : trans('queue.delay.whatsapp_all_missing', ['count' => $missing]);
        }
        Inertia::flash('toast', ['type' => $queued > 0 ? 'success' : 'warning', 'message' => $message]);

        return back();
    }
}
