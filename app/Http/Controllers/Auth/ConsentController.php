<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Consents\AcceptConsent;
use App\Enums\ConsentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\AcceptConsentRequest;
use App\Models\Consent;
use App\Models\ConsentText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

class ConsentController extends Controller
{
    public function edit(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if ($user->must_change_password) {
            return to_route('temporary-password.edit');
        }

        $consentText = ConsentText::query()
            ->where('consent_type', ConsentType::PrivacyNotice)
            ->where('is_active', true)->firstOrFail();

        if (Consent::query()->where('user_id', $user->id)->where('consent_text_id', $consentText->id)->exists()) {
            return to_route('dashboard');
        }

        return Inertia::render('auth/accept-consent', [
            'consentText' => Arr::only($consentText->attributesToArray(), ['id', 'title', 'body', 'version', 'published_at']),
            'hasPreviousConsent' => Consent::query()->where('user_id', $user->id)->exists(),
        ]);
    }

    public function store(AcceptConsentRequest $request, AcceptConsent $acceptConsent): RedirectResponse
    {
        $consentText = ConsentText::query()->findOrFail($request->integer('consent_text_id'));
        $acceptConsent->handle($request->user(), $consentText, $request->ip());

        Inertia::flash('toast', ['type' => 'success', 'message' => trans('auth.consent_accepted')]);

        return to_route('dashboard');
    }
}
