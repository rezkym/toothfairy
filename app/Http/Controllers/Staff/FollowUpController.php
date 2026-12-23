<?php

namespace App\Http\Controllers\Staff;

use App\Actions\MedicalRecords\SaveFollowUp;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StoreFollowUpRequest;
use App\Http\Requests\Staff\UpdateFollowUpRequest;
use App\Models\FollowUp;
use App\Models\Visit;
use App\Support\ClinicalVersion;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class FollowUpController extends Controller
{
    public function store(StoreFollowUpRequest $request, Visit $visit, SaveFollowUp $saveFollowUp): RedirectResponse
    {
        $saved = $saveFollowUp->handle($visit, null, $request->validated(), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('follow-ups.created', ['name' => $saved->patient->name])]);

        return back();
    }

    public function update(UpdateFollowUpRequest $request, FollowUp $followUp, SaveFollowUp $saveFollowUp): RedirectResponse
    {
        $saved = $saveFollowUp->handle($followUp->loadMissing('visit')->visit, $followUp, $request->validated(), $request->user());
        ClinicalVersion::flashSaved('follow_up', $saved->visit_id, $saved->version, followUpId: $saved->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('follow-ups.saved', ['name' => $saved->patient->name])]);

        return back();
    }
}
