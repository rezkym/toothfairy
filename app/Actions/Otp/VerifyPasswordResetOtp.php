<?php

namespace App\Actions\Otp;

use App\Enums\AccountStatus;
use App\Enums\OtpStatus;
use App\Models\OtpChallenge;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Verifikasi OTP pemulihan password (domains/01-auth-account/spec.md §Pemulihan dengan Kode OTP, D-200). Berhasil → mengembalikan token reset asli
 * (hanya hash SHA-256 yang disimpan). Semua kegagalan memakai satu pesan netral; perubahan status/percobaan
 * di-commit dulu baru exception dilempar agar `attempt_count` tidak ikut rollback.
 */
class VerifyPasswordResetOtp
{
    private const int TOKEN_BYTES = 32;

    /** Hash bcrypt tetap (cost 12) agar nomor tak terdaftar tetap menjalankan `Hash::check` (pemerataan waktu). */
    private const string DUMMY_HASH = '$2y$12$pIUdLzofJ/YncJE6//ME7.Dv8zw19xZ8Ub6G7iapLEa1N68sTGlQe';

    public function handle(string $phone, string $code): string
    {
        $token = DB::transaction(fn (): ?string => $this->verify($phone, $code));

        return $token ?? throw ValidationException::withMessages(['code' => trans('otp.code_invalid')]);
    }

    private function verify(string $phone, string $code): ?string
    {
        $challenge = OtpChallenge::query()
            ->where('phone', $phone)
            ->where('status', OtpStatus::Pending)
            ->whereHas('user', fn ($query) => $query->where('account_status', AccountStatus::Active))
            ->latest('id')
            ->lockForUpdate()
            ->first();

        if ($challenge === null) {
            Hash::check($code, self::DUMMY_HASH);

            return null;
        }

        if ($challenge->expires_at->lte(now())) {
            $challenge->update(['status' => OtpStatus::Expired]);
            $this->audit($challenge, 'expired');

            return null;
        }

        if (! Hash::check($code, $challenge->otp_hash)) {
            $attempts = $challenge->attempt_count + 1;
            $locked = $attempts >= config()->integer('clinic.otp_max_attempts');
            $challenge->update(['attempt_count' => $attempts, 'status' => $locked ? OtpStatus::Locked : OtpStatus::Pending]);
            $this->audit($challenge, $locked ? 'locked' : 'failed');

            return null;
        }

        $token = bin2hex(random_bytes(self::TOKEN_BYTES));
        $challenge->update([
            'status' => OtpStatus::Verified,
            'verified_at' => now(),
            'reset_token_hash' => hash('sha256', $token),
            'reset_token_expires_at' => now()->addMinutes(config()->integer('clinic.otp_reset_token_valid_minutes')),
        ]);
        $this->audit($challenge, 'success');

        return $token;
    }

    private function audit(OtpChallenge $challenge, string $result): void
    {
        activity('auth')->causedByAnonymous()->performedOn($challenge->user)->withProperties([
            'user_id' => $challenge->user_id,
            'result' => $result,
            'method' => 'whatsapp_otp',
        ])->log('verify_password_reset_otp');
    }
}
