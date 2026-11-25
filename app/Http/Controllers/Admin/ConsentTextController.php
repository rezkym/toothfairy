<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\ListConsentTexts;
use App\Actions\Consents\CreateConsentTextVersion;
use App\Actions\Consents\PublishConsentText;
use App\Enums\ConsentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\IndexConsentTextRequest;
use App\Http\Requests\Admin\StoreConsentTextRequest;
use App\Http\Resources\ConsentTextDetailResource;
use App\Http\Resources\ConsentTextResource;
use App\Http\Resources\EnumOptionResource;
use App\Models\ConsentText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ConsentTextController extends Controller
{
    public function index(IndexConsentTextRequest $request, ListConsentTexts $listConsentTexts): Response
    {
        return Inertia::render('admin/consent-texts/index', [
            'consentTexts' => ConsentTextResource::collection($listConsentTexts->handle($request->validated('q'), $request->perPage())),
            'filters' => ['q' => $request->validated('q')],
            'new_version_target_id' => $listConsentTexts->newVersionTargetId(),
            'consentTypes' => EnumOptionResource::collection(ConsentType::cases())->resolve($request),
        ]);
    }

    public function show(Request $request, ConsentText $consentText): Response
    {
        Gate::authorize('view', $consentText);

        return Inertia::render('admin/consent-texts/show', [
            'consentText' => (new ConsentTextDetailResource($consentText))->resolve($request),
            'consentTypes' => EnumOptionResource::collection(ConsentType::cases())->resolve($request),
        ]);
    }

    public function store(StoreConsentTextRequest $request, CreateConsentTextVersion $createConsentTextVersion): RedirectResponse
    {
        $consentText = $createConsentTextVersion->handle(
            ConsentType::from($request->validated('consent_type')),
            $request->validated('title'),
            $request->validated('body'),
            $request->user(),
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('consent-texts.created', ['version' => $consentText->version])]);

        return to_route('admin.consent-texts.show', $consentText);
    }

    public function activate(Request $request, ConsentText $consentText, PublishConsentText $publishConsentText): RedirectResponse
    {
        Gate::authorize('publish', $consentText);

        // Dibaca sebelum handle(): Action menimpa published_at. Versi yang pernah diterbitkan (rollback) tidak meminta ulang
        // pengguna yang sudah menyetujuinya, jadi kalimatnya berbeda [D-220 (2), D-223].
        $previouslyPublished = $consentText->published_at !== null;

        $consentText = $publishConsentText->handle($consentText, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => trans(
            $previouslyPublished ? 'consent-texts.published_again' : 'consent-texts.published',
            ['version' => $consentText->version],
        )]);

        return to_route('admin.consent-texts.index');
    }
}
