<?php

namespace App\Notifications;

use App\Models\MedicalEditDelegationRequest;
use Illuminate\Notifications\Notification;

class DelegationRequestSubmitted extends Notification
{
    /** @var array<string, mixed> */
    private readonly array $data;

    public function __construct(MedicalEditDelegationRequest $request)
    {
        $this->data = [
            'delegation_request_id' => $request->id, 'assistant_name' => $request->assistantUser->name,
            'status' => $request->status->value,
            'message' => trans('delegations.request_submitted_notification', ['name' => $request->assistantUser->name]),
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
