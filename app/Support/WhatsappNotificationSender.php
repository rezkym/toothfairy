<?php

namespace App\Support;

use App\Integrations\WhatsappServiceClient;
use App\Integrations\WhatsappServiceStatus;
use App\Models\Branch;

/**
 * Pengirim pesan pemberitahuan pendaftaran (domains/09-notifications/spec.md §4.7, D-481): nomor cabang pendaftaran bila layanan punya
 * sesinya, apa pun keadaan sambungannya (cabang terputus tetap mengantre di nomornya); selain itu nomor utama.
 */
class WhatsappNotificationSender
{
    /** @param  array<string, WhatsappServiceStatus>  $sessions  hasil `WhatsappServiceClient::sessions()`, berkunci kunci sesi */
    public function for(Branch $branch, array $sessions): string
    {
        $branchSession = 'branch:'.$branch->id;

        return array_key_exists($branchSession, $sessions) ? $branchSession : WhatsappServiceClient::MAIN_SESSION;
    }
}
