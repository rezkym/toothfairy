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
 * Jawaban antrean yang tidak diketahui (waktu habis, jawaban tak dikenal) diulang SEKALI dengan `request_id`, pengirim, nomor, dan teks yang sama;
 * layanan menjawab `request_id` yang sudah ada dengan jawaban pertama, jadi pesan tidak masuk dua kali (D-948). Layanan yang menolak antrean
 * dicatat sebagai gagal dan dilonceng, tanpa melempar ulang; catatannya ditulis dengan sisipan yang tidak melempar bila laporan akhir layanan
 * sudah lebih dulu menulis baris itu, dan lonceng hanya bunyi bila baris itu memang ditulis job.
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
            $this->enqueueWithOneRetry($client, $link, $sender);
        } catch (WhatsappServiceUnavailable $unavailable) {
            $this->recordFailure($link, $sender, $unavailable, $notifyFailed);

            return;
        }

        $link->forceFill(['sender' => $sender])->save();
    }

    /**
     * Pengulangan hanya untuk jawaban yang tidak diketahui; penolakan pasti langsung dilempar. Bila pengulangan juga gagal, yang dilempar galat
     * percobaan PERTAMA: pesan pertama mungkin tersimpan, jadi catatannya harus berkode "tidak diketahui" agar laporan akhir layanan dapat
     * mengoreksinya (domains/12-whatsapp-service/data.md §2).
     *
     * @throws WhatsappServiceUnavailable
     */
    private function enqueueWithOneRetry(WhatsappServiceClient $client, AppointmentWhatsappMessage $link, string $sender): void
    {
        try {
            $this->enqueue($client, $link, $sender);
        } catch (WhatsappServiceUnavailable $first) {
            if (! $first->isOutcomeUnknown()) {
                throw $first;
            }

            try {
                $this->enqueue($client, $link, $sender);
            } catch (WhatsappServiceUnavailable) {
                throw $first;
            }
        }
    }

    /** @throws WhatsappServiceUnavailable */
    private function enqueue(WhatsappServiceClient $client, AppointmentWhatsappMessage $link, string $sender): void
    {
        $client->enqueueMessage($link->request_id, $sender, WhatsappMessageKind::Notification, $this->phone, $this->message);
    }

    private function recordFailure(AppointmentWhatsappMessage $link, string $sender, WhatsappServiceUnavailable $unavailable, NotifyAppointmentWhatsappFailed $notifyFailed): void
    {
        $written = WhatsappDeliveryAttempt::query()->toBase()->insertOrIgnore([[
            'otp_challenge_id' => null,
            'kind' => WhatsappMessageKind::Notification->value,
            'sender' => $sender,
            'destination_masked' => PhoneNumber::mask($this->phone),
            'request_id' => $link->request_id,
            'attempt_number' => 1,
            'delivery_state' => WhatsappDeliveryState::Failed->value,
            'error_code' => $unavailable->errorCode,
            'created_at' => now(),
            'updated_at' => now(),
        ]]);

        if ($written === 1) {
            $notifyFailed->handle($link);
        }
    }

    public function failed(Throwable $exception): void
    {
        $link = AppointmentWhatsappMessage::query()->find($this->linkId);
        if ($link !== null) {
            app(NotifyAppointmentWhatsappFailed::class)->handle($link);
        }
    }
}
