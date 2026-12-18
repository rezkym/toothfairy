<?php

namespace App\Actions\Otp;

use App\Enums\AccountStatus;
use App\Enums\OtpDeliveryState;
use App\Enums\OtpStatus;
use App\Enums\WhatsappConnectionState;
use App\Enums\WhatsappMessageKind;
use App\Integrations\WhatsappServiceClient;
use App\Integrations\WhatsappServiceUnavailable;
use App\Models\OtpChallenge;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Permintaan OTP pemulihan password (domains/01-auth-account/spec.md §Pemulihan dengan Kode OTP, domains/12-whatsapp-service/spec.md §4.11,
 * D-199, D-805, D-807, D-810). Hasilnya sengaja tidak memberi tahu apakah nomor terdaftar: `null` = cek awal layanan gagal (status global,
 * OPS-08); selain itu hasil kiriman awal yang sama bentuknya untuk semua nomor. Kedua jenis nomor melakukan satu panggilan antrean
 * (enqueue atau cek kesiapan) agar waktu respons seragam. Tidak membaca atau menulis sesi.
 */
class RequestPasswordResetOtp
{
    private const int OTP_LENGTH = 6;

    public function __construct(
        private readonly WhatsappServiceClient $whatsappServiceClient,
    ) {}

    /** @param  string  $requestId  UUID permintaan ini; menjadi `request_id` pesan antrean dan disimpan pemanggil di sesi */
    public function handle(string $phone, string $requestId): ?OtpDeliveryState
    {
        if (! $this->isDeliveryServiceReady()) {
            return null;
        }

        $otp = $this->generateOtp();
        // Hash dibuat juga untuk nomor tak terdaftar agar waktu respons tidak membedakan keduanya.
        $otpHash = Hash::make($otp);

        $challenge = DB::transaction(fn (): ?OtpChallenge => $this->createChallenge($phone, $otpHash));

        return $challenge === null
            ? $this->queueReadiness($requestId)
            : $this->enqueueOtp($requestId, $phone, $otp);
    }

    private function isDeliveryServiceReady(): bool
    {
        try {
            return $this->whatsappServiceClient->health() === WhatsappConnectionState::Connected;
        } catch (WhatsappServiceUnavailable) {
            // Dilaporkan ke pengguna lewat nilai balik null (OPS-08), bukan ditelan.
            return false;
        }
    }

    /** Setelah transaksi selesai: tantangan tetap berlaku walau antrean menolak; peminta melihat gagal kirim (D-807). */
    private function enqueueOtp(string $requestId, string $phone, string $otp): OtpDeliveryState
    {
        try {
            $this->whatsappServiceClient->enqueueMessage(
                $requestId,
                WhatsappServiceClient::MAIN_SESSION,
                WhatsappMessageKind::Otp,
                $phone,
                trans('otp.message', [
                    'clinic' => config('app.name'),
                    'code' => $otp,
                    'minutes' => config()->integer('clinic.otp_valid_minutes'),
                ]),
            );
        } catch (WhatsappServiceUnavailable) {
            return OtpDeliveryState::Failed;
        }

        return OtpDeliveryState::Sending;
    }

    /**
     * Nomor tak terdaftar (D-810): antrean siap bila layanan tidak mengenal `request_id` permintaan ini (404). Apa pun selain itu,
     * termasuk antrean tidak tersedia, berarti nomor utama tidak sanggup mengirim → gagal, sama dengan nomor terdaftar.
     */
    private function queueReadiness(string $requestId): OtpDeliveryState
    {
        try {
            $status = $this->whatsappServiceClient->messageStatus($requestId);
        } catch (WhatsappServiceUnavailable) {
            return OtpDeliveryState::Failed;
        }

        return $status === null ? OtpDeliveryState::Sent : OtpDeliveryState::Failed;
    }

    private function generateOtp(): string
    {
        return str_pad((string) random_int(0, 10 ** self::OTP_LENGTH - 1), self::OTP_LENGTH, '0', STR_PAD_LEFT);
    }

    private function createChallenge(string $phone, string $otpHash): ?OtpChallenge
    {
        $user = User::query()
            ->where('phone', $phone)
            ->where('account_status', AccountStatus::Active)
            ->lockForUpdate()
            ->first();

        if ($user === null) {
            return null;
        }

        OtpChallenge::query()
            ->where('user_id', $user->id)
            ->whereIn('status', [OtpStatus::Pending, OtpStatus::Verified])
            ->update(['status' => OtpStatus::Expired]);

        $challenge = OtpChallenge::query()->create([
            'user_id' => $user->id,
            'phone' => $user->phone,
            'otp_hash' => $otpHash,
            'expires_at' => now()->addMinutes(config()->integer('clinic.otp_valid_minutes')),
            'status' => OtpStatus::Pending,
        ]);

        activity('auth')->causedByAnonymous()->performedOn($user)->withProperties([
            'user_id' => $user->id,
            'result' => 'requested',
            'method' => 'whatsapp_otp',
        ])->log('request_password_reset_otp');

        return $challenge;
    }
}
