<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\ListFailedWhatsappMessages;
use App\Actions\Admin\ListWhatsappQueue;
use App\Actions\Admin\ResendAppointmentWhatsapp;
use App\Actions\Admin\SendWhatsappMessageNow;
use App\Enums\WhatsappSendNowResult;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ManageWhatsappMessageRequest;
use App\Http\Requests\Admin\ShowWhatsappQueueRequest;
use App\Http\Resources\WhatsappFailedMessageResource;
use App\Integrations\WhatsappServiceClient;
use App\Integrations\WhatsappServiceUnavailable;
use App\Models\AppointmentWhatsappMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class WhatsappQueueController extends Controller
{
    public function show(ShowWhatsappQueueRequest $request, WhatsappServiceClient $client, ListWhatsappQueue $queue, ListFailedWhatsappMessages $failed): Response
    {
        $superadmin = Gate::allows('manage-whatsapp-main');
        $waiting = null;
        $error = null;
        try {
            $waiting = $queue->handle($request->user(), $superadmin, $client->sessions());
        } catch (WhatsappServiceUnavailable $exception) {
            $error = ['code' => $exception->errorCode, 'message' => $exception->getMessage()];
        }
        $response = Inertia::render('admin/whatsapp-queue', [
            'waiting' => $waiting,
            'failed' => WhatsappFailedMessageResource::collection($failed->handle($request->user(), $superadmin, $request->perPage())),
            'serviceError' => $error,
            'checkedAt' => now()->toISOString(),
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    public function sendNow(ManageWhatsappMessageRequest $request, AppointmentWhatsappMessage $message, SendWhatsappMessageNow $action): RedirectResponse
    {
        $result = $action->handle($request->user(), $message);
        $type = match ($result) {
            WhatsappSendNowResult::Success => 'success',
            WhatsappSendNowResult::Failed => 'error',
            default => 'warning',
        };

        return $this->toast($message, $type, 'whatsapp.send_now.'.$result->value);
    }

    public function resend(ManageWhatsappMessageRequest $request, AppointmentWhatsappMessage $message, ResendAppointmentWhatsapp $action): RedirectResponse
    {
        $blocked = $action->handle($request->user(), $message);

        return $this->toast($message, $blocked === null ? 'success' : 'warning', 'whatsapp.resend.'.($blocked->value ?? 'success'));
    }

    private function toast(AppointmentWhatsappMessage $message, string $type, string $key): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => __($key, ['name' => $message->appointment->patient->name])]);

        return to_route('admin.whatsapp.queue');
    }
}
