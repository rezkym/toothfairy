<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Branch;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Notification;

/** Lonceng gangguan tanpa identitas akun (09-notifications/backend.md §6.4, D-921). */
class WhatsappConnectionProblem extends Notification
{
    /** @var array{message:string} */
    private readonly array $data;

    public function __construct(?Branch $branch, CarbonImmutable $since)
    {
        $time = ClinicClock::toBranchTimezone($since, $branch->timezone ?? config('clinic.timezone'))->format('H.i T');
        $this->data = [
            'message' => $branch === null
                ? trans('whatsapp-connection-alerts.main_problem', ['utama' => trans('whatsapp.main_number_name'), 'jam' => $time])
                : trans('whatsapp-connection-alerts.branch_problem', ['cabang' => $branch->name, 'jam' => $time]),
        ];
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{message:string} */
    public function toArray(object $notifiable): array
    {
        return $this->data;
    }
}
