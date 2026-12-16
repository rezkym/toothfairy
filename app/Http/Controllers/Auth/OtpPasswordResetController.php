<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\ResetPasswordWithManualCode;
use App\Actions\Otp\RequestPasswordResetOtp;
use App\Actions\Otp\ResetPasswordWithToken;
use App\Actions\Otp\VerifyPasswordResetOtp;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RequestPasswordResetOtpRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Requests\Auth\VerifyPasswordResetOtpRequest;
use App\Http\Resources\HelpContactResource;
use App\Support\OtpResendCooldown;
use App\Support\PhoneNumber;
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

    public function create(Request $request): Response
    {
        return Inertia::render('auth/forgot-password', [
            'helpContact' => HelpContactResource::current()->resolve($request),
        ]);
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

    public function showVerify(Request $request): Response|RedirectResponse
    {
        $phone = $request->session()->get(self::SESSION_KEY.'.phone');
        $requestedAt = $request->session()->get(self::SESSION_KEY.'.requested_at');

        if (! is_string($phone) || ! is_int($requestedAt)) {
            return to_route('password.request');
        }

        $elapsedSeconds = now()->getTimestamp() - $requestedAt;
        $codeExpired = $elapsedSeconds >= config()->integer('clinic.otp_valid_minutes') * 60;

        return Inertia::render('auth/verify-otp', [
            'maskedPhone' => PhoneNumber::mask($phone),
            'resendAfterSeconds' => OtpResendCooldown::remainingSeconds($phone),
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

    public function showReset(Request $request): Response|RedirectResponse
    {
        // Dua sumber yang boleh membuat password baru: token OTP, atau kode reset manual yang sudah terverifikasi [D-204].
        if (! is_string($request->session()->get(self::SESSION_KEY.'.token'))
            && ! is_int($request->session()->get(ManualResetCodeController::SESSION_KEY))) {
            return to_route('password.request');
        }

        return Inertia::render('auth/reset-password', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function reset(
        ResetPasswordRequest $request,
        ResetPasswordWithToken $resetPasswordWithToken,
        ResetPasswordWithManualCode $resetPasswordWithManualCode,
    ): RedirectResponse {
        $manualResetId = $request->session()->get(ManualResetCodeController::SESSION_KEY);
        $token = $request->session()->get(self::SESSION_KEY.'.token');
        $password = $request->validated('password');
        $sessionId = $request->session()->getId();

        if (is_int($manualResetId)) {
            $user = $resetPasswordWithManualCode->handle($manualResetId, $password, $sessionId);
            $expiredRoute = 'password.manual-code';
        } elseif (is_string($token)) {
            $user = $resetPasswordWithToken->handle($token, $password, $sessionId);
            $expiredRoute = 'password.request';
        } else {
            return to_route('password.request');
        }

        $request->session()->forget(self::SESSION_KEY);

        if ($user === null) {
            Inertia::flash('resetExpired', true);

            return to_route($expiredRoute);
        }

        Auth::login($user);
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('auth.password_changed')]);

        return to_route('dashboard');
    }
}
