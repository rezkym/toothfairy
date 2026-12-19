<?php

namespace App\Actions\Otp;

use App\Enums\OtpDeliveryState;
use App\Enums\WhatsappDeliveryState;
use App\Integrations\WhatsappMessageStatus;
use App\Integrations\WhatsappServiceClient;
use App\Integrations\WhatsappServiceUnavailable;

/**
 * Hasil kirim Kode OTP yang ditampilkan di halaman Verifikasi kode (domains/12-whatsapp-service/spec.md §4.11 butir 4–6, D-809, D-820, D-821):
 * satu penilaian untuk props awal halaman dan rute cek berkala, sehingga muat ulang memberi hasil yang sama. Hanya membaca; hasil yang sudah
 * pasti (terkirim atau gagal) dikunci pemanggil di sesi dan diberikan kembali ke sini sebagai `$frozenResult` (`PasswordResetOtpDeliverySession`).
 * Sesudah jeda ungkap, nomor terdaftar (sesi `sending`) dan tak terdaftar (sesi `sent`) menjalankan dua panggilan yang sama dengan
 * urutan yang sama (status `request_id`, lalu status nomor utama), juga bila hasil sudah beku (jawabannya diabaikan), supaya jumlah dan
 * waktu jawabannya tidak membedakan keduanya saat salah satunya membeku lebih lambat.
 */
class CheckPasswordResetOtpDelivery
{
    public function __construct(
        private readonly WhatsappServiceClient $whatsappServiceClient,
    ) {}

    public function handle(string $requestId, OtpDeliveryState $delivery, int $requestedAt, ?OtpDeliveryState $frozenResult = null): OtpDeliveryState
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

        $waiting = $elapsedSeconds < config()->integer('clinic.otp_delivery_wait_seconds')
            ? OtpDeliveryState::Sending
            : OtpDeliveryState::Failed;

        try {
            $status = $this->whatsappServiceClient->messageStatus($requestId);
        } catch (WhatsappServiceUnavailable) {
            // Galat status pesan berbeda dari jawaban 404. Tunggu sampai batas bila hasil belum dikunci.
            return $frozenResult ?? $waiting;
        } finally {
            $this->checkMainSessionForParity();
        }

        if ($frozenResult !== null) {
            return $frozenResult;
        }

        // Untuk nomor tak terdaftar, hanya jawaban 404 yang berarti terkirim.
        if ($delivery === OtpDeliveryState::Sent) {
            return $status === null ? OtpDeliveryState::Sent : $waiting;
        }

        return $this->registered($status, $waiting);
    }

    private function registered(?WhatsappMessageStatus $status, OtpDeliveryState $waiting): OtpDeliveryState
    {
        return match ($status?->state) {
            WhatsappDeliveryState::AcceptedByClient => OtpDeliveryState::Sent,
            WhatsappDeliveryState::Queued, WhatsappDeliveryState::Attempted => $waiting,
            // Gagal final, sambungan terputus, atau pesan tidak dikenal layanan (404).
            WhatsappDeliveryState::Failed, WhatsappDeliveryState::ConnectionDisconnected, null => OtpDeliveryState::Failed,
        };
    }

    /** D-821: sesudah permintaan, panggilan ini hanya menyamakan urutan dan waktu pemeriksaan kedua jenis nomor. */
    private function checkMainSessionForParity(): void
    {
        try {
            $this->whatsappServiceClient->health();
        } catch (WhatsappServiceUnavailable) {
            // Status nomor utama hanya menentukan hasil saat cek awal. Galat di sini tidak membatalkan hasil pesan.
            return;
        }
    }
}
