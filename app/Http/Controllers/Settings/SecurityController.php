<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Auth\ChangePassword;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class SecurityController extends Controller
{
    /**
     * Show the user's security settings page.
     */
    public function edit(): Response
    {
        return Inertia::render('settings/security', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    /**
     * Update the user's password.
     */
    public function update(PasswordUpdateRequest $request, ChangePassword $changePassword): RedirectResponse
    {
        $changePassword->handle(
            $request->user(),
            $request->validated('password'),
            $request->session()->getId(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => trans('auth.password_changed')]);

        return back();
    }
}
