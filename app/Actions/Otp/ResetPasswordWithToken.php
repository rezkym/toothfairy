<?php

namespace App\Actions\Otp;

use App\Actions\Auth\InvalidateOtherSessions;
use App\Enums\AccountStatus;
use App\Enums\OtpStatus;
use App\Models\OtpChallenge;
use App\Models\User;
use App\Support\TemporaryPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Password baru lewat token reset sekali pakai (domains/01-auth-account/spec.md §Pemulihan dengan Kode OTP, D-200). Mengembalikan pemilik akun,
 * atau null bila token tidak berlaku (salah, kedaluwarsa, sudah dipakai, diganti permintaan baru, akun nonaktif)
 * — satu hasil netral tanpa menulis apa pun.
 */
class ResetPasswordWithToken
{
    public function __construct(
        private readonly InvalidateOtherSessions $invalidateOtherSessions,
    ) {}

    public function handle(string $token, string $password, string $currentSessionId): ?User
    {
        if ($password === TemporaryPassword::VALUE) {
            throw ValidationException::withMessages([
                'password' => trans('auth.temporary_password_rejected'),
            ]);
        }

        return DB::transaction(function () use ($token, $password, $currentSessionId): ?User {
            $challenge = OtpChallenge::query()
                ->where('reset_token_hash', hash('sha256', $token))
                ->where('status', OtpStatus::Verified)
                ->lockForUpdate()
                ->first();

            if ($challenge === null || $challenge->reset_token_expires_at === null || $challenge->reset_token_expires_at->lte(now())) {
                return null;
            }

            $user = User::query()
                ->whereKey($challenge->user_id)
                ->where('account_status', AccountStatus::Active)
                ->lockForUpdate()
                ->first();

            if ($user === null) {
                return null;
            }

            // remember_token tidak ada di #[Fillable]; dirotasi agar cookie "ingat saya" di perangkat lain tidak berlaku lagi.
            $user->forceFill([
                'password' => $password,
                'must_change_password' => false,
                'remember_token' => Str::random(60),
            ])->save();
            $challenge->update(['status' => OtpStatus::Used, 'used_at' => now()]);
            $this->invalidateOtherSessions->handle($user, $currentSessionId);

            activity('auth')->causedBy($user)->performedOn($user)->withProperties([
                'user_id' => $user->id,
                'result' => 'success',
                'method' => 'whatsapp_otp',
            ])->log('reset_password');

            return $user;
        });
    }
}
