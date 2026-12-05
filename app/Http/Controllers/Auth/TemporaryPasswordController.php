<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\ChangeTemporaryPassword;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangeTemporaryPasswordRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class TemporaryPasswordController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('auth/change-temporary-password', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function update(ChangeTemporaryPasswordRequest $request, ChangeTemporaryPassword $changeTemporaryPassword): RedirectResponse
    {
        $changeTemporaryPassword->handle(
            $request->user(),
            $request->validated('password'),
            $request->session()->getId(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => trans('auth.password_changed')]);

        return to_route('dashboard');
    }
}
