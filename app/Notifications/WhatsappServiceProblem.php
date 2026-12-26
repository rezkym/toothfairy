<?php

namespace App\Notifications;

use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Notification;

class WhatsappServiceProblem extends Notification
{
    /** @var array{message: string} */
    private readonly array $data;

    public function __construct(CarbonImmutable $since)
    {
        $time = ClinicClock::toBranchTimezone($since, config('clinic.timezone'))->format('H.i T');
        $this->data = ['message' => trans('whatsapp-connection-alerts.service_problem', ['jam' => $time])];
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
