<?php

namespace App\Notifications;

use App\Enums\FollowUpStatus;
use App\Models\FollowUp;
use Illuminate\Notifications\Notification;

class FollowUpScheduled extends Notification
{
    /** @var array<string, mixed> */
    private readonly array $data;

    /** Pemanggil memuat relasi `patient`; payload dibekukan saat aksi [D-188]. */
    public function __construct(FollowUp $followUp, bool $created)
    {
        $name = $followUp->patient->name;
        $event = match (true) {
            $created => 'created',
            $followUp->status === FollowUpStatus::Cancelled => 'cancelled',
            default => 'updated',
        };
        $this->data = [
            'follow_up_id' => $followUp->id, 'patient_name' => $name, 'status' => $followUp->status->value,
            'message' => trans('follow-ups.'.$event.'_notification', ['name' => $name]),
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
