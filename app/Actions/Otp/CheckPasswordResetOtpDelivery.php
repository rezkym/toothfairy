<?php

namespace App\Actions\Otp;

use App\Enums\OtpDeliveryState;
use App\Enums\WhatsappConnectionState;
use App\Enums\WhatsappDeliveryState;
use App\Integrations\WhatsappMessageStatus;
use App\Integrations\WhatsappServiceClient;
use App\Integrations\WhatsappServiceUnavailable;

/**
 * Hasil kirim Kode OTP yang ditampilkan di halaman Verifikasi kode (domains/12-whatsapp-service/spec.md §4.11 butir 4–6, D-809, D-817):
 * satu penilaian untuk props awal halaman dan rute cek berkala, sehingga muat ulang memberi hasil yang sama. Hanya membaca.
 * Sesudah jeda ungkap, nomor terdaftar (sesi `sending`) dan tak terdaftar (sesi `sent`) menjalankan dua panggilan yang sama dengan
 * urutan yang sama (status `request_id`, lalu status nomor utama) supaya waktu jawabannya tidak membedakan keduanya.
 */
class CheckPasswordResetOtpDelivery
{
    public function __construct(
        private readonly WhatsappServiceClient $whatsappServiceClient,
    ) {}

    public function handle(string $requestId, OtpDeliveryState $delivery, int $requestedAt): OtpDeliveryState
    {
        $elapsedSeconds = now()->getTimestamp() - $requestedAt;

        // Sebelum jeda ungkap semua nomor sama-sama "sedang mengirim", tanpa memanggil layanan (waktu seragam).
        if ($elapsedSeconds < config()->integer('clinic.otp_delivery_reveal_seconds')) {
            return OtpDeliveryState::Sending;
        }

        // Gagal saat permintaan (antrean menolak, atau cek kesiapan gagal) sudah pasti untuk kedua jenis nomor.
        if ($delivery === OtpDeliveryState::Failed) {
            return OtpDeliveryState::Failed;
        }

        $stillWaiting = $elapsedSeconds < config()->integer('clinic.otp_delivery_wait_seconds');
        $waiting = $stillWaiting ? OtpDeliveryState::Sending : OtpDeliveryState::Failed;

        // Dua panggilan selalu dijalankan, masing-masing menangkap galatnya sendiri, agar jumlah dan jenis panggilan sama.
        $queueAnswered = true;
        $messageStatus = null;

        try {
            $messageStatus = $this->whatsappServiceClient->messageStatus($requestId);
        } catch (WhatsappServiceUnavailable) {
            // Layanan sementara tak terjangkau: tetap menunggu sampai batas, lalu dinyatakan gagal (bukan ditelan).
            $queueAnswered = false;
        }

        $mainSession = $this->mainSessionState();

        return $delivery === OtpDeliveryState::Sending
            ? $this->registered($queueAnswered, $messageStatus, $waiting)
            : $this->unregistered($queueAnswered, $messageStatus, $mainSession, $waiting);
    }

    /** Nomor terdaftar: hasil dari status pesan di antrean; status nomor utama hanya penyama panggilan dan tidak memengaruhi hasil. */
    private function registered(bool $queueAnswered, ?WhatsappMessageStatus $status, OtpDeliveryState $waiting): OtpDeliveryState
    {
        if (! $queueAnswered) {
            return $waiting;
        }

        return match ($status?->state) {
            WhatsappDeliveryState::AcceptedByClient => OtpDeliveryState::Sent,
            WhatsappDeliveryState::Queued, WhatsappDeliveryState::Attempted => $waiting,
            // Gagal final, sambungan terputus, atau pesan tidak dikenal layanan (404).
            WhatsappDeliveryState::Failed, WhatsappDeliveryState::ConnectionDisconnected, null => OtpDeliveryState::Failed,
        };
    }

    /**
     * Nomor tak terdaftar (D-817): terkirim hanya bila layanan tidak mengenal `request_id` dan nomor utama tersambung; nomor utama yang
     * terbukti tidak tersambung langsung gagal; galat layanan atau pesan yang dikenal layanan menunggu sampai batas lalu gagal.
     */
    private function unregistered(bool $queueAnswered, ?WhatsappMessageStatus $status, ?WhatsappConnectionState $mainSession, OtpDeliveryState $waiting): OtpDeliveryState
    {
        if ($mainSession !== null && $mainSession !== WhatsappConnectionState::Connected) {
            return OtpDeliveryState::Failed;
        }

        return $queueAnswered && $status === null && $mainSession === WhatsappConnectionState::Connected
            ? OtpDeliveryState::Sent
            : $waiting;
    }

    /** `null` bila layanan tidak menjawab; pemanggil menilai itu sebagai belum terbukti putus. */
    private function mainSessionState(): ?WhatsappConnectionState
    {
        try {
            return $this->whatsappServiceClient->health();
        } catch (WhatsappServiceUnavailable) {
            return null;
        }
    }
}
