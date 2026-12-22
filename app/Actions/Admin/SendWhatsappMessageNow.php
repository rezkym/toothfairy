<?php

namespace App\Actions\Admin;

use App\Enums\WhatsappSendNowResult;
use App\Integrations\WhatsappServiceClient;
use App\Integrations\WhatsappServiceUnavailable;
use App\Models\AppointmentWhatsappMessage;
use App\Models\User;

class SendWhatsappMessageNow
{
    public function __construct(private readonly WhatsappServiceClient $client, private readonly AuditWhatsappMessage $audit) {}

    public function handle(User $actor, AppointmentWhatsappMessage $message): WhatsappSendNowResult
    {
        $error = null;
        $result = WhatsappSendNowResult::NotFound;
        if ($message->sender !== null) {
            try {
                $this->client->sendNow($message->request_id);
                $result = WhatsappSendNowResult::Success;
            } catch (WhatsappServiceUnavailable $exception) {
                $error = $exception->errorCode;
                $result = match ($error) {
                    WhatsappServiceUnavailable::MESSAGE_NOT_WAITING => WhatsappSendNowResult::NotWaiting,
                    WhatsappServiceUnavailable::MESSAGE_NOT_FOUND => WhatsappSendNowResult::NotFound,
                    default => WhatsappSendNowResult::Failed,
                };
            }
        }
        $this->audit->handle($actor, 'send_whatsapp_message_now', $message->sender, $result->value, $error);

        return $result;
    }
}
