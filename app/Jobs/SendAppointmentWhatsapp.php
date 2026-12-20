<?php

namespace App\Jobs;

use App\Actions\Whatsapp\NotifyAppointmentWhatsappFailed;
use App\Enums\WhatsappDeliveryState;
use App\Enums\WhatsappMessageKind;
use App\Integrations\WhatsappServiceClient;
use App\Integrations\WhatsappServiceUnavailable;
use App\Models\AppointmentWhatsappMessage;
use App\Models\WhatsappDeliveryAttempt;
use App\Support\PhoneNumber;
use App\Support\WhatsappNotificationSender;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Mengantrekan satu pesan pendaftaran ke layanan WhatsApp (domains/09-notifications/backend.md §6.3, D-842). Nomor lengkap dan teks pesan hanya
 * ada di payload job yang terenkripsi, tidak di tabel. Coba ulang (langsung, +1, +5 menit) dikerjakan layanan, bukan Laravel: job dicoba sekali.
 * Layanan yang menolak antrean dicatat sebagai gagal dan dilonceng, tanpa melempar ulang.
 */
class SendAppointmentWhatsapp implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, SerializesModels;

    public int $tries = 1;

    public function __construct(
        public readonly int $linkId,
        public readonly string $phone,
        public readonly string $message,
    ) {}

    public function handle(
        WhatsappServiceClient $client,
        WhatsappNotificationSender $senders,
        NotifyAppointmentWhatsappFailed $notifyFailed,
    ): void {
        $link = AppointmentWhatsappMessage::query()->with('session.branch')->findOrFail($this->linkId);
        $sender = WhatsappServiceClient::MAIN_SESSION;

        try {
            $sender = $senders->for($link->session->branch, $client->sessions());
            $client->enqueueMessage($link->request_id, $sender, WhatsappMessageKind::Notification, $this->phone, $this->message);
        } catch (WhatsappServiceUnavailable $unavailable) {
            WhatsappDeliveryAttempt::query()->create([
                'otp_challenge_id' => null,
                'kind' => WhatsappMessageKind::Notification,
                'sender' => $sender,
                'destination_masked' => PhoneNumber::mask($this->phone),
                'request_id' => $link->request_id,
                'attempt_number' => 1,
                'delivery_state' => WhatsappDeliveryState::Failed,
                'error_code' => $unavailable->errorCode,
            ]);
            $notifyFailed->handle($link);

            return;
        }

        $link->forceFill(['sender' => $sender])->save();
    }

    public function failed(Throwable $exception): void
    {
        $link = AppointmentWhatsappMessage::query()->find($this->linkId);
        if ($link !== null) {
            app(NotifyAppointmentWhatsappFailed::class)->handle($link);
        }
    }
}
