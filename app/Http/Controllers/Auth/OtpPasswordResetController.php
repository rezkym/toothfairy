<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Otp\RequestPasswordResetOtp;
use App\Actions\Otp\ResetPasswordWithToken;
use App\Actions\Otp\VerifyPasswordResetOtp;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RequestPasswordResetOtpRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Requests\Auth\VerifyPasswordResetOtpRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class OtpPasswordResetController extends Controller
{
    public const string SESSION_KEY = 'password_reset';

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

        $elapsedSeconds = now()->getTimestamp() - $requestedAt;
        $codeExpired = $elapsedSeconds >= config()->integer('clinic.otp_valid_minutes') * 60;

        return Inertia::render('auth/verify-otp', [
            'maskedPhone' => $this->maskPhone($phone),
            'resendAfterSeconds' => max(0, config()->integer('clinic.otp_resend_seconds') - $elapsedSeconds),
            // Dihitung dari cache dan session untuk SEMUA nomor (D-200), bukan dari challenge → tidak membocorkan akun.
            'remainingAttempts' => $codeExpired ? 0 : RateLimiter::remaining(
                VerifyPasswordResetOtpRequest::throttleKey($phone, $requestedAt),
                config()->integer('clinic.otp_max_attempts'),
            ),
            'codeExpired' => $codeExpired,
        ]);
    }

    public function verify(VerifyPasswordResetOtpRequest $request, VerifyPasswordResetOtp $verifyPasswordResetOtp): RedirectResponse
    {
        $phone = $request->session()->get(self::SESSION_KEY.'.phone');

        if (! is_string($phone)) {
            return to_route('password.request');
        }

        $token = $verifyPasswordResetOtp->handle($phone, $request->validated('code'));

        $request->session()->regenerate();
        $request->session()->put(self::SESSION_KEY.'.token', $token);

        return to_route('password.new');
    }

    public function resetForm(Request $request): Response|RedirectResponse
    {
        if (! is_string($request->session()->get(self::SESSION_KEY.'.token'))) {
            return to_route('password.request');
        }

        return Inertia::render('auth/reset-password', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function reset(ResetPasswordRequest $request, ResetPasswordWithToken $resetPasswordWithToken): RedirectResponse
    {
        $token = $request->session()->get(self::SESSION_KEY.'.token');

        if (! is_string($token)) {
            return to_route('password.request');
        }

        $user = $resetPasswordWithToken->handle($token, $request->validated('password'), $request->session()->getId());
        $request->session()->forget(self::SESSION_KEY);

        if ($user === null) {
            Inertia::flash('resetExpired', true);

            return to_route('password.request');
        }

        Auth::login($user);
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('auth.password_changed')]);

        return to_route('dashboard');
    }

    /** Nomor tersamar (design/07 §3): 4 digit awal + "••••" + 4 digit akhir, dalam bentuk lokal yang diawali 0. */
    private function maskPhone(string $normalizedPhone): string
    {
        $localPhone = '0'.substr($normalizedPhone, 2);

        return substr($localPhone, 0, 4).'••••'.substr($localPhone, -4);
    }
}
