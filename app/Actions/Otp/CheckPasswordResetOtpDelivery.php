<?php

namespace App\Actions\Otp;

use App\Enums\OtpDeliveryState;
use App\Enums\WhatsappDeliveryState;
use App\Integrations\WhatsappServiceClient;
use App\Integrations\WhatsappServiceUnavailable;

/**
 * Hasil kirim Kode OTP yang ditampilkan di halaman Verifikasi kode (domains/12-whatsapp-service/spec.md §4.11 butir 4–5, D-809):
 * satu penilaian untuk props awal halaman dan rute cek berkala, sehingga muat ulang memberi hasil yang sama. Hanya membaca.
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

        // Hasil yang sudah pasti saat permintaan (gagal antre, atau nomor tak terdaftar) tidak memanggil layanan lagi.
        if ($delivery !== OtpDeliveryState::Sending) {
            return $delivery;
        }

        $stillWaiting = $elapsedSeconds < config()->integer('clinic.otp_delivery_wait_seconds');

        try {
            $status = $this->whatsappServiceClient->messageStatus($requestId);
        } catch (WhatsappServiceUnavailable) {
            // Layanan sementara tak terjangkau: tetap menunggu sampai batas, lalu dinyatakan gagal (bukan ditelan).
            return $stillWaiting ? OtpDeliveryState::Sending : OtpDeliveryState::Failed;
        }

        return match ($status?->state) {
            WhatsappDeliveryState::AcceptedByClient => OtpDeliveryState::Sent,
            WhatsappDeliveryState::Queued, WhatsappDeliveryState::Attempted => $stillWaiting ? OtpDeliveryState::Sending : OtpDeliveryState::Failed,
            // Gagal final, sambungan terputus, atau pesan tidak dikenal layanan (404).
            WhatsappDeliveryState::Failed, WhatsappDeliveryState::ConnectionDisconnected, null => OtpDeliveryState::Failed,
        };
    }
}
