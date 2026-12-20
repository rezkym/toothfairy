<?php

namespace App\Actions\Admin;

use App\Enums\WhatsappDeliveryState;
use App\Enums\WhatsappMessageKind;
use App\Integrations\WhatsappServiceClient;
use App\Integrations\WhatsappServiceStatus;
use App\Integrations\WhatsappServiceUnavailable;
use App\Models\AppointmentWhatsappMessage;
use App\Models\User;
use InvalidArgumentException;

class ListWhatsappQueue
{
    public function __construct(private readonly WhatsappServiceClient $client) {}

    /**
     * @param  array<string,WhatsappServiceStatus>  $sessions
     * @return list<array<string,mixed>>
     */
    public function handle(User $user, bool $isSuperadmin, array $sessions): array
    {
        $main = WhatsappServiceClient::MAIN_SESSION;
        if (! isset($sessions[$main])) {
            throw WhatsappServiceUnavailable::unexpectedResponse();
        }
        $senders = [$main => $sessions[$main]] + $sessions;
        if (! $isSuperadmin) {
            $allowed = [$main];
            foreach ($user->loadMissing('adminBranches')->adminBranches as $branch) {
                $allowed[] = $this->client->branchSession($branch->id);
            }
            $senders = array_intersect_key($senders, array_flip($allowed));
        }
        $messages = [];
        foreach (array_keys($senders) as $sender) {
            try {
                $messages = [...$messages, ...$this->client->queue($sender)];
            } catch (InvalidArgumentException) {
                throw WhatsappServiceUnavailable::unexpectedResponse();
            }
        }
        $links = AppointmentWhatsappMessage::query()->with(['appointment.patient', 'session.branch'])
            ->whereIn('request_id', array_column($messages, 'requestId'))->get()->keyBy(fn (AppointmentWhatsappMessage $link) => strtolower($link->request_id));
        $rows = [];
        foreach ($messages as $message) {
            $link = $message->kind === WhatsappMessageKind::Notification ? $links->get(strtolower($message->requestId)) : null;
            if (! $isSuperadmin && ($link === null || ! $user->administersBranch($link->session->branch_id))) {
                continue;
            }
            $rows[] = [
                'request_id' => $link?->request_id,
                'kind' => $message->kind->value,
                'kind_label' => __('whatsapp.queue_kind.'.($link?->type->value ?? $message->kind->value)),
                'patient_name' => $link?->appointment->patient->name,
                'phone_masked' => $link?->destination_masked,
                'branch_name' => $link?->session->branch->name,
                'sender_state' => $sessions[$message->sender]->state->value,
                'state' => $message->state->value, 'state_label' => $message->state->label(),
                'attempt' => $message->attempt, 'scheduled_at' => $message->scheduledAt->toISOString(),
                'can_send_now' => $link !== null && $message->state === WhatsappDeliveryState::Queued,
            ];
        }

        return $rows;
    }
}
