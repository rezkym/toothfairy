<?php

namespace App\Actions\Auth;

use App\Enums\AccountStatus;
use App\Models\ManualPasswordReset;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Verifikasi kode reset manual (domains/01-auth-account/spec.md §Pemulihan dengan kode reset dari klinik, D-36, D-204). Berhasil → id reset
 * (disimpan pemanggil di session). Semua kegagalan memakai satu pesan netral; perubahan percobaan di-commit dulu baru
 * exception dilempar agar `attempt_count` tidak ikut rollback (pola D-200).
 */
class VerifyManualResetCode
{
    /** Pembanding tetap agar nomor tak terdaftar tetap menjalankan hash + `hash_equals` (pemerataan waktu). */
    private const string DUMMY_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    public function handle(string $phone, string $code): int
    {
        $resetId = DB::transaction(fn (): ?int => $this->verify($phone, $code));

        return $resetId ?? throw ValidationException::withMessages(['code' => trans('manual-reset.code_invalid')]);
    }

    private function verify(string $phone, string $code): ?int
    {
        $user = User::query()->where('phone', $phone)->where('account_status', AccountStatus::Active)->first();
        $reset = $user === null ? null : ManualPasswordReset::query()
            ->where('user_id', $user->id)->whereNull('used_at')->whereNull('revoked_at')
            ->latest('id')->lockForUpdate()->first();

        if ($user === null || $reset === null) {
            hash_equals(self::DUMMY_HASH, hash('sha256', $code));

            return null;
        }

        if ($reset->expires_at->lte(now())) {
            $this->audit($user, 'expired');

            return null;
        }

        // Kesalahan ke-5 mengunci kode; percobaan berikutnya, termasuk kode benar, ditolak tanpa audit (D-200).
        if ($reset->attempt_count >= config()->integer('clinic.manual_reset_max_attempts')) {
            return null;
        }

        if (! hash_equals($reset->code_hash, hash('sha256', $code))) {
            $reset->increment('attempt_count');
            $this->audit($user, $reset->attempt_count >= config()->integer('clinic.manual_reset_max_attempts') ? 'locked' : 'failed');

            return null;
        }

        $this->audit($user, 'success');

        return $reset->id;
    }

    private function audit(User $user, string $result): void
    {
        activity('auth')->causedByAnonymous()->performedOn($user)->withProperties([
            'user_id' => $user->id,
            'result' => $result,
            'method' => 'manual_code',
        ])->log('verify_manual_reset_code');
    }
}
