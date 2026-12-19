<?php

namespace App\Support;

use App\Actions\Otp\CheckPasswordResetOtpDelivery;
use App\Enums\OtpDeliveryState;
use App\Http\Controllers\Auth\OtpPasswordResetController;
use Illuminate\Http\Request;

/**
 * Penilaian hasil kirim Kode OTP untuk props Verifikasi kode dan rute cek berkala, dengan hasil yang sudah pasti dikunci di sesi pemulihan
 * pemanggil sendiri (domains/12-whatsapp-service/spec.md §4.11 butir 4–6, D-820). Penilaiannya milik `CheckPasswordResetOtpDelivery`
 * (hanya membaca); kelas ini yang menulis sesi karena Action tidak boleh memakai `session()`. Hasil beku tidak pernah dikirim ke browser.
 */
class PasswordResetOtpDeliverySession
{
    public function __construct(
        private readonly CheckPasswordResetOtpDelivery $checkPasswordResetOtpDelivery,
    ) {}

    /** @param  array{phone: string, requestedAt: int, requestId: string, delivery: OtpDeliveryState, deliveryResult: OtpDeliveryState|null}  $recovery isi `OtpPasswordResetController::recoveryRequest` */
    public function assess(Request $request, array $recovery): OtpDeliveryState
    {
        $state = $this->checkPasswordResetOtpDelivery->handle(
            $recovery['requestId'],
            $recovery['delivery'],
            $recovery['requestedAt'],
            $recovery['deliveryResult'],
        );

        // `sending` belum pasti dan tidak pernah dibekukan; notasi titik menjaga `phone`, `requested_at`, `request_id`, dan `delivery`.
        if ($recovery['deliveryResult'] === null && $state !== OtpDeliveryState::Sending) {
            $request->session()->put(
                OtpPasswordResetController::SESSION_KEY.'.'.OtpPasswordResetController::DELIVERY_RESULT_KEY,
                $state->value,
            );
        }

        return $state;
    }
}
