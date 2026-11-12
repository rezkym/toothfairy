<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Otp\RequestPasswordResetOtp;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RequestPasswordResetOtpRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OtpPasswordResetController extends Controller
{
    private const string SESSION_KEY = 'password_reset';

    public function create(): Response
    {
        return Inertia::render('auth/forgot-password');
    }

    public function store(RequestPasswordResetOtpRequest $request, RequestPasswordResetOtp $requestPasswordResetOtp): RedirectResponse
    {
        $phone = $request->validated('phone');

        if (! $requestPasswordResetOtp->handle($phone)) {
            Inertia::flash('deliveryProblem', true);

            return to_route('password.request');
        }

        $request->session()->put(self::SESSION_KEY, [
            'phone' => $phone,
            'requested_at' => now()->getTimestamp(),
        ]);
        Inertia::flash('toast', ['type' => 'info', 'message' => trans('otp.request_neutral')]);

        return to_route('password.otp.verify');
    }

    public function verifyForm(Request $request): Response|RedirectResponse
    {
        $phone = $request->session()->get(self::SESSION_KEY.'.phone');
        $requestedAt = $request->session()->get(self::SESSION_KEY.'.requested_at');

        if (! is_string($phone) || ! is_int($requestedAt)) {
            return to_route('password.request');
        }

        return Inertia::render('auth/verify-otp', [
            'maskedPhone' => $this->maskPhone($phone),
            'resendAfterSeconds' => max(0, config()->integer('clinic.otp_resend_seconds') - (now()->getTimestamp() - $requestedAt)),
        ]);
    }

    /** Nomor tersamar (design/07 §3): 4 digit awal + "••••" + 4 digit akhir, dalam bentuk lokal yang diawali 0. */
    private function maskPhone(string $normalizedPhone): string
    {
        $localPhone = '0'.substr($normalizedPhone, 2);

        return substr($localPhone, 0, 4).'••••'.substr($localPhone, -4);
    }
}
