<?php

namespace App\Notifications;

use App\Enums\DelegationRequestStatus;
use App\Models\MedicalEditDelegationRequest;
use Illuminate\Notifications\Notification;
use LogicException;

class DelegationRequestReviewed extends Notification
{
    /** @var array<string, mixed> */
    private readonly array $data;

    public function __construct(MedicalEditDelegationRequest $request)
    {
        $messageKey = match ($request->status) {
            DelegationRequestStatus::Pending => throw new LogicException('A pending delegation request has not been reviewed.'),
            DelegationRequestStatus::Approved => 'delegations.request_approved_notification',
            DelegationRequestStatus::Rejected => 'delegations.request_rejected_notification',
        };
        $this->data = [
            'delegation_request_id' => $request->id, 'assistant_name' => $request->assistantUser->name,
            'status' => $request->status->value,
            'message' => trans($messageKey, ['name' => $request->assistantUser->name]),
        ];
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return $this->data;
    }
}
