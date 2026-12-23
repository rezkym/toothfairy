<?php

namespace App\Jobs;

use App\Actions\Whatsapp\RecordAppointmentWhatsappFailure;
use App\Enums\WhatsappMessageKind;
use App\Integrations\WhatsappServiceClient;
use App\Integrations\WhatsappServiceUnavailable;
use App\Models\AppointmentWhatsappMessage;
use App\Models\WhatsappDeliveryAttempt;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Pengecekan lanjutan atas jawaban antrean yang tetap tidak diketahui sesudah pengulangan langsung `SendAppointmentWhatsapp`
 * (domains/09-notifications/spec.md §4.8 butir 6, backend.md §6.3): menanyakan lagi dengan `request_id`, pengirim, nomor, dan teks yang sama sesudah
 * 1 menit, dan bila masih tidak diketahui sekali lagi 5 menit kemudian. Layanan menjawab `request_id` yang sudah ada dengan jawaban pertama dan
 * menanyakan "masih berlaku?" sebelum mengirim, jadi pengecekan tidak membuka jalur kirim baru. Pesan baru dinyatakan gagal (satu catatan berkode
 * percobaan PERTAMA dan satu lonceng) bila pengecekan pertama ditolak pasti atau pengecekan terakhir tetap tidak berhasil. Dicoba sekali oleh Laravel
 * (`$tries = 1`, tanpa `release()` dan tanpa `sleep`); galat tak terduga ditutup `failed()` lewat pembantu yang sama.
 */
class ConfirmAppointmentWhatsappQueued implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, Queueable;

    public const int FIRST_CHECK = 1;

    public const int SECOND_CHECK = 2;

    /** Tundaan tiap pengecekan dalam menit: 1 menit sesudah percobaan pertama, lalu 5 menit sesudah pengecekan pertama. */
    private const array DELAY_MINUTES = [self::FIRST_CHECK => 1, self::SECOND_CHECK => 5];

    public int $tries = 1;

    public function __construct(
        public readonly int $linkId,
        public readonly string $phone,
        public readonly string $message,
        public readonly string $sender,
        public readonly string $firstErrorCode,
        public readonly int $check,
    ) {}

    public static function schedule(int $linkId, string $phone, string $message, string $sender, string $firstErrorCode, int $check): void
    {
        self::dispatch($linkId, $phone, $message, $sender, $firstErrorCode, $check)->delay(now()->addMinutes(self::DELAY_MINUTES[$check]));
    }

    public function handle(WhatsappServiceClient $client, RecordAppointmentWhatsappFailure $recordFailure): void
    {
        $link = AppointmentWhatsappMessage::query()->findOrFail($this->linkId);
        if (WhatsappDeliveryAttempt::query()->where('request_id', $link->request_id)->exists()) {
            return;
        }

        try {
            $client->enqueueMessage($link->request_id, $this->sender, WhatsappMessageKind::Notification, $this->phone, $this->message);
        } catch (WhatsappServiceUnavailable $unavailable) {
            if ($this->check === self::FIRST_CHECK && ! $unavailable->isDefiniteRejection()) {
                self::schedule($this->linkId, $this->phone, $this->message, $this->sender, $this->firstErrorCode, self::SECOND_CHECK);

                return;
            }

            $recordFailure->handle($link, $this->sender, $this->phone, $this->firstErrorCode);

            return;
        }

        $link->forceFill(['sender' => $this->sender])->save();
    }

    public function failed(Throwable $exception): void
    {
        $link = AppointmentWhatsappMessage::query()->find($this->linkId);
        if ($link !== null) {
            app(RecordAppointmentWhatsappFailure::class)->handle($link, $this->sender, $this->phone, $this->firstErrorCode);
        }
    }
}
