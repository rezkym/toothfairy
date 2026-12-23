<?php

namespace App\Jobs;

use App\Actions\Whatsapp\NotifyAppointmentWhatsappFailed;
use App\Actions\Whatsapp\RecordAppointmentWhatsappFailure;
use App\Enums\WhatsappMessageKind;
use App\Integrations\WhatsappServiceClient;
use App\Integrations\WhatsappServiceUnavailable;
use App\Models\AppointmentWhatsappMessage;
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
 * layanan menjawab `request_id` yang sudah ada dengan jawaban pertama, jadi pesan tidak masuk dua kali (D-948). Bila pengulangan itu juga tidak
 * berhasil, pesan BELUM dicatat gagal dan belum dilonceng: `ConfirmAppointmentWhatsappQueued` menanyakan lagi sesudah 1 dan 5 menit (D-976).
 * Layanan yang menolak antrean pada percobaan pertama, atau kegagalan `sessions()`, langsung dicatat sebagai gagal dan dilonceng lewat
 * `RecordAppointmentWhatsappFailure`, tanpa melempar ulang.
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
        RecordAppointmentWhatsappFailure $recordFailure,
    ): void {
        $link = AppointmentWhatsappMessage::query()->with('session.branch')->findOrFail($this->linkId);
        $sender = WhatsappServiceClient::MAIN_SESSION;

        try {
            $sender = $senders->for($link->session->branch, $client->sessions());
            $unconfirmed = $this->enqueueWithOneRetry($client, $link, $sender);
        } catch (WhatsappServiceUnavailable $unavailable) {
            $recordFailure->handle($link, $sender, $this->phone, $unavailable->errorCode);

            return;
        }

        if ($unconfirmed !== null) {
            ConfirmAppointmentWhatsappQueued::schedule($this->linkId, $this->phone, $this->message, $sender, $unconfirmed->errorCode, ConfirmAppointmentWhatsappQueued::FIRST_CHECK);

            return;
        }

        $link->forceFill(['sender' => $sender])->save();
    }

    /**
     * Pengulangan hanya untuk jawaban yang tidak diketahui; penolakan pasti langsung dilempar. Mengembalikan null bila antrean menerima pesan, atau
     * galat percobaan PERTAMA bila pengulangan juga tidak berhasil: pesan pertama mungkin tersimpan, jadi pemanggil mendaftarkan pengecekan lanjutan dan
     * membawa kode galat itu supaya catatan gagalnya, bila akhirnya ditulis, berkode "tidak diketahui" dan laporan akhir layanan dapat mengoreksinya
     * (domains/12-whatsapp-service/data.md §2).
     *
     * @throws WhatsappServiceUnavailable
     */
    private function enqueueWithOneRetry(WhatsappServiceClient $client, AppointmentWhatsappMessage $link, string $sender): ?WhatsappServiceUnavailable
    {
        try {
            $this->enqueue($client, $link, $sender);

            return null;
        } catch (WhatsappServiceUnavailable $first) {
            if (! $first->isOutcomeUnknown()) {
                throw $first;
            }

            try {
                $this->enqueue($client, $link, $sender);

                return null;
            } catch (WhatsappServiceUnavailable) {
                return $first;
            }
        }
    }

    /** @throws WhatsappServiceUnavailable */
    private function enqueue(WhatsappServiceClient $client, AppointmentWhatsappMessage $link, string $sender): void
    {
        $client->enqueueMessage($link->request_id, $sender, WhatsappMessageKind::Notification, $this->phone, $this->message);
    }

    public function failed(Throwable $exception): void
    {
        $link = AppointmentWhatsappMessage::query()->find($this->linkId);
        if ($link !== null) {
            app(NotifyAppointmentWhatsappFailed::class)->handle($link);
        }
    }
}
