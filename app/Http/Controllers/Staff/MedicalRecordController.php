<?php

namespace App\Http\Controllers\Staff;

use App\Actions\MedicalRecords\SaveMedicalRecord;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\SaveMedicalRecordRequest;
use App\Models\Visit;
use App\Support\ClinicalVersion;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class MedicalRecordController extends Controller
{
    public function update(SaveMedicalRecordRequest $request, Visit $visit, SaveMedicalRecord $saveMedicalRecord): RedirectResponse
    {
        $record = $saveMedicalRecord->handle($visit, $request->validated(), $request->user(), (int) $request->validated('base_version'));
        ClinicalVersion::flashSaved('medical_record', $record->visit_id, $record->version);
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('medical-records.saved', ['name' => $record->visit->patient->name])]);

        return back();
    }
}
