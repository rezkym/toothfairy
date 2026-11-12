<?php

namespace App\Http\Controllers\Staff;

use App\Actions\MedicalRecords\SaveOdontogram;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\SaveOdontogramRequest;
use App\Models\Visit;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class OdontogramController extends Controller
{
    public function update(SaveOdontogramRequest $request, Visit $visit, SaveOdontogram $saveOdontogram): RedirectResponse
    {
        $saved = $saveOdontogram->handle($visit, $request->validated('entries'), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('medical-records.odontogram_saved', ['name' => $saved->patient->name])]);

        return back();
    }
}
