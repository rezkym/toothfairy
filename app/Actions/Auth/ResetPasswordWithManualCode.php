<?php

namespace App\Actions\Auth;

use App\Enums\AccountStatus;
use App\Models\ManualPasswordReset;
use App\Models\User;
use App\Support\TemporaryPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Password baru setelah kode reset manual terverifikasi (domains/01-auth-account/spec.md §Pemulihan dengan kode reset dari klinik, D-36, D-204).
 * Mengembalikan pemilik akun, atau null bila kode tidak berlaku lagi (dipakai, dibatalkan, kedaluwarsa, terkunci,
 * akun nonaktif) — satu hasil netral tanpa menulis apa pun.
 */
class ResetPasswordWithManualCode
{
    public function __construct(
        private readonly InvalidateOtherSessions $invalidateOtherSessions,
    ) {}

    public function handle(int $resetId, string $password, string $currentSessionId): ?User
    {
        if ($password === TemporaryPassword::VALUE) {
            throw ValidationException::withMessages([
                'password' => trans('auth.temporary_password_rejected'),
            ]);
        }

        return DB::transaction(function () use ($resetId, $password, $currentSessionId): ?User {
            $reset = ManualPasswordReset::query()->whereKey($resetId)->lockForUpdate()->first();

            if ($reset === null || $reset->used_at !== null || $reset->revoked_at !== null || $reset->expires_at->lte(now())
                || $reset->attempt_count >= config()->integer('clinic.manual_reset_max_attempts')) {
                return null;
            }

            $user = User::query()
                ->whereKey($reset->user_id)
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
            $reset->update(['used_at' => now()]);
            $this->invalidateOtherSessions->handle($user, $currentSessionId);

            activity('auth')->causedBy($user)->performedOn($user)->withProperties([
                'user_id' => $user->id,
                'result' => 'success',
                'method' => 'manual_code',
            ])->log('reset_password');

            return $user;
        });
    }
}
