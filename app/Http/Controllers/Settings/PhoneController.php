<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Auth\ChangePhone;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PhoneUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class PhoneController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('settings/phone');
    }

    public function update(PhoneUpdateRequest $request, ChangePhone $changePhone): RedirectResponse
    {
        $changePhone->handle($request->user(), $request->validated('phone'));

        Inertia::flash('toast', ['type' => 'success', 'message' => trans('auth.phone_changed')]);

        return to_route('profile.edit');
    }
}
