<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\VerifyManualResetCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\VerifyManualResetCodeRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ManualResetCodeController extends Controller
{
    /** Id reset manual yang sudah terverifikasi; hanya di session server, tidak pernah di URL/props/flash [D-204]. */
    public const string SESSION_KEY = OtpPasswordResetController::SESSION_KEY.'.manual_id';

    public function show(): Response
    {
        return Inertia::render('auth/reset-code');
    }

    public function store(VerifyManualResetCodeRequest $request, VerifyManualResetCode $verifyManualResetCode): RedirectResponse
    {
        $resetId = $verifyManualResetCode->handle($request->validated('phone'), $request->validated('code'));

        // Tepat satu sumber reset di session: sumber OTP (jika ada) dibuang.
        $request->session()->forget(OtpPasswordResetController::SESSION_KEY);
        $request->session()->regenerate();
        $request->session()->put(self::SESSION_KEY, $resetId);

        return to_route('password.new');
    }
}
