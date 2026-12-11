<?php

namespace App\Jobs;

use App\Enums\OtpStatus;
use App\Enums\WhatsappDeliveryState;
use App\Integrations\WhatsappSendResult;
use App\Integrations\WhatsappServiceClient;
use App\Integrations\WhatsappServiceUnavailable;
use App\Models\OtpChallenge;
use App\Models\WhatsappDeliveryAttempt;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Kirim OTP pemulihan password lewat whatsapp-service (domains/01-auth-account/spec.md §Pemulihan dengan Kode OTP dan domains/12-whatsapp-service/backend.md §6; D-199).
 * Kode OTP hanya ada di payload job yang terenkripsi (ShouldBeEncrypted); tidak di database lain, log, atau error_code.
 * `request_id` dibuat sekali oleh Action dan sama untuk semua percobaan. Satu baris percobaan ditulis setelah tiap
 * panggilan. Kegagalan sementara di-release dengan backoff; kegagalan permanen atau percobaan terakhir berhenti
 * tanpa fail() agar payload tidak tertinggal di failed_jobs.
 */
#[Queue('otp')]
class SendPasswordResetOtp implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    private const int TRIES = 3;

    /** @var list<int> Jeda detik sebelum percobaan ke-2 dan ke-3 (domains/12-whatsapp-service/backend.md §6: maks 2 retry). */
    private const array BACKOFF_SECONDS = [10, 30];

    /** Kegagalan klien yang sementara (di luar `retryable` dari jawaban service, D-199). */
    private const array TRANSIENT_UNAVAILABLE_CODES = [WhatsappServiceUnavailable::CONNECTION_FAILED];

    public function __construct(
        public readonly int $otpChallengeId,
        public readonly string $requestId,
        public readonly string $otp,
    ) {}

    public function tries(): int
    {
        return self::TRIES;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return self::BACKOFF_SECONDS;
    }

    public function handle(WhatsappServiceClient $whatsappServiceClient): void
    {
        $challenge = OtpChallenge::query()->findOrFail($this->otpChallengeId);

        if ($challenge->status !== OtpStatus::Pending || $challenge->expires_at->lessThanOrEqualTo(now())) {
            return;
        }

        try {
            $result = $whatsappServiceClient->sendOtp($this->requestId, $challenge->phone, $this->message());
        } catch (WhatsappServiceUnavailable $unavailable) {
            $result = new WhatsappSendResult(
                WhatsappDeliveryState::Failed,
                $unavailable->errorCode,
                in_array($unavailable->errorCode, self::TRANSIENT_UNAVAILABLE_CODES, true),
            );
        }

        $this->recordAttempt($challenge, $result);

        if ($result->retryable && $this->attempts() < self::TRIES) {
            $this->release(self::BACKOFF_SECONDS[$this->attempts() - 1]);
        }
    }

    private function message(): string
    {
        return trans('otp.message', [
            'clinic' => config('app.name'),
            'code' => $this->otp,
            'minutes' => config()->integer('clinic.otp_valid_minutes'),
        ]);
    }

    private function recordAttempt(OtpChallenge $challenge, WhatsappSendResult $result): void
    {
        WhatsappDeliveryAttempt::query()->create([
            'otp_challenge_id' => $challenge->id,
            'request_id' => $this->requestId,
            'attempt_number' => $this->attempts(),
            'delivery_state' => $result->state,
            'error_code' => $result->errorCode,
        ]);
    }
}
