<?php

namespace App\Actions\Admin;

use App\Integrations\WhatsappServiceClient;
use App\Integrations\WhatsappServiceUnavailable;
use App\Models\AppointmentWhatsappMessage;
use App\Models\User;

class SendWhatsappMessageNow
{
    public function __construct(private readonly WhatsappServiceClient $client, private readonly AuditWhatsappMessage $audit) {}

    public function handle(User $actor, AppointmentWhatsappMessage $message): string
    {
        $error = null;
        $result = 'not_found';
        if ($message->sender !== null) {
            try {
                $this->client->sendNow($message->request_id);
                $result = 'success';
            } catch (WhatsappServiceUnavailable $exception) {
                $error = $exception->errorCode;
                $result = match ($error) {
                    WhatsappServiceUnavailable::MESSAGE_NOT_WAITING => 'not_waiting',
                    WhatsappServiceUnavailable::MESSAGE_NOT_FOUND => 'not_found',
                    default => 'failed',
                };
            }
        }
        $this->audit->handle($actor, 'send_whatsapp_message_now', $message->sender, $result, $error);

        return $result;
    }
}
