<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class WhatsappServiceRestored extends Notification
{
    /** @var array{message: string} */
    private readonly array $data;

    public function __construct()
    {
        $this->data = ['message' => trans('whatsapp-connection-alerts.service_restored')];
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{message: string} */
    public function toArray(object $notifiable): array
    {
        return $this->data;
    }
}
