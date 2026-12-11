<?php

namespace App\Actions\Otp;

use App\Enums\AccountStatus;
use App\Enums\OtpStatus;
use App\Enums\WhatsappConnectionState;
use App\Integrations\WhatsappServiceClient;
use App\Integrations\WhatsappServiceUnavailable;
use App\Jobs\SendPasswordResetOtp;
use App\Models\OtpChallenge;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Permintaan OTP pemulihan password (domains/01-auth-account/spec.md §Pemulihan dengan Kode OTP, D-199). Hasilnya sengaja tidak memberi tahu apakah
 * nomor terdaftar: `true` = permintaan diproses, `false` = layanan pengiriman bermasalah (status global, OPS-08).
 */
class RequestPasswordResetOtp
{
    private const int OTP_LENGTH = 6;

    public function __construct(
        private readonly WhatsappServiceClient $whatsappServiceClient,
    ) {}

    public function handle(string $phone): bool
    {
        if (! $this->isDeliveryServiceReady()) {
            return false;
        }

        $otp = $this->generateOtp();
        // Hash dibuat juga untuk nomor tak terdaftar agar waktu respons tidak membedakan keduanya.
        $otpHash = Hash::make($otp);

        $challenge = DB::transaction(fn (): ?OtpChallenge => $this->createChallenge($phone, $otpHash));

        if ($challenge !== null) {
            SendPasswordResetOtp::dispatch($challenge->id, (string) Str::uuid(), $otp);
        }

        return true;
    }

    private function isDeliveryServiceReady(): bool
    {
        try {
            return $this->whatsappServiceClient->health() === WhatsappConnectionState::Connected;
        } catch (WhatsappServiceUnavailable) {
            // Dilaporkan ke pengguna lewat nilai balik false (OPS-08), bukan ditelan.
            return false;
        }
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
