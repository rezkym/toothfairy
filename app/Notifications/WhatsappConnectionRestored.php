<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Branch;
use Illuminate\Notifications\Notification;

/** Lonceng pulih tanpa identitas akun (09-notifications/backend.md §6.4, D-921). */
class WhatsappConnectionRestored extends Notification
{
    /** @var array{message:string} */
    private readonly array $data;

    public function __construct(?Branch $branch)
    {

        $this->data = [
            'message' => $branch === null
                ? trans('whatsapp-connection-alerts.main_restored', ['utama' => trans('whatsapp.main_number_name')])
                : trans('whatsapp-connection-alerts.branch_restored', ['cabang' => $branch->name]),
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
