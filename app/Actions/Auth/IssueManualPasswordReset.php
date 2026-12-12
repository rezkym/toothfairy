<?php

namespace App\Actions\Auth;

use App\Enums\AccountStatus;
use App\Models\ManualPasswordReset;
use App\Models\User;
use App\Notifications\ManualPasswordResetIssued;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Membuat kode reset manual untuk satu akun (domains/01-auth-account/spec.md §Pemulihan dengan kode reset dari klinik, D-24, D-36, D-204).
 * Hanya hash SHA-256 yang disimpan; kode asli dikembalikan sekali ke pemanggil. Kode lama yang belum dipakai dibatalkan
 * lewat `revoked_at` (UPDATE, tanpa hapus). Otorisasi diperiksa pemanggil (Policy).
 */
class IssueManualPasswordReset
{
    /** Huruf besar + angka tanpa karakter mirip (0/O, 1/I/L) — 04-security-privacy.md §Privasi (OTP). */
    public const string CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const int CODE_LENGTH = 8;

    public function handle(User $target, User $actor, string $verificationMethod, string $reason): string
    {
        $code = $this->generateCode();

        DB::transaction(function () use ($target, $actor, $verificationMethod, $reason, $code): void {
            $owner = User::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();

            if ($owner->account_status !== AccountStatus::Active) {
                throw ValidationException::withMessages(['account' => trans('manual-reset.account_inactive')]);
            }

            ManualPasswordReset::query()->where('user_id', $owner->id)
                ->whereNull('used_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);
            ManualPasswordReset::query()->create([
                'user_id' => $owner->id,
                'issued_by_user_id' => $actor->id,
                'code_hash' => hash('sha256', $code),
                'expires_at' => now()->addMinutes(config()->integer('clinic.manual_reset_valid_minutes')),
            ]);

            // Isian bebas hanya di activitylog (D-24); kode, hash, nomor HP, dan IP tidak pernah dicatat (D-36).
            activity('auth')->causedBy($actor)->performedOn($owner)->withProperties([
                'user_id' => $owner->id,
                'result' => 'issued',
                'method' => 'manual_code',
                'verification_method' => $verificationMethod,
                'reason' => $reason,
            ])->log('issue_manual_password_reset');

            $notification = new ManualPasswordResetIssued($actor);
            DB::afterCommit(fn () => $owner->notify($notification));
        });

        return $code;
    }

    private function generateCode(): string
    {
        $code = '';

        foreach (range(1, self::CODE_LENGTH) as $position) {
            $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
        }

        return $code;
    }
}
