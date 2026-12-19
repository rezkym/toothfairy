<?php

namespace App\Http\Controllers\Polling;

use App\Http\Controllers\Auth\OtpPasswordResetController;
use App\Http\Controllers\Controller;
use App\Support\PasswordResetOtpDeliverySession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Cek berkala hasil kirim Kode OTP di halaman Verifikasi kode (D-804, D-811, D-820): tanpa login, hanya membaca sesi pemanggil sendiri,
 * parameter query diabaikan, jawaban hanya `state`. Satu-satunya tulisan: hasil kirim yang sudah pasti dikunci di sesi pemanggil sendiri
 * (`PasswordResetOtpDeliverySession`); tanpa database, cache, atau audit.
 */
class PasswordResetOtpDeliveryController extends Controller
{
    public function show(Request $request, PasswordResetOtpDeliverySession $deliverySession): JsonResponse|RedirectResponse
    {
        $recovery = OtpPasswordResetController::recoveryRequest($request);

        if ($recovery === null) {
            return to_route('password.request');
        }

        $state = $deliverySession->assess($request, $recovery);

        return response()->json(['state' => $state->value]);
    }
}
