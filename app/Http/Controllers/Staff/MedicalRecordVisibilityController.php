<?php

namespace App\Http\Controllers\Staff;

use App\Actions\MedicalRecords\UpdateMedicalRecordVisibility;
use App\Enums\MedicalRecordField;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\UpdateMedicalRecordVisibilityRequest;
use App\Models\Visit;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class MedicalRecordVisibilityController extends Controller
{
    public function update(UpdateMedicalRecordVisibilityRequest $request, Visit $visit, UpdateMedicalRecordVisibility $updateVisibility): RedirectResponse
    {
        $field = MedicalRecordField::from($request->validated('field'));
        $visible = $request->boolean('is_visible_to_patient');
        $updated = $updateVisibility->handle($visit, $field, $visible, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => trans($visible ? 'medical-records.visibility_shown' : 'medical-records.visibility_hidden', [
            'field' => $field->label(), 'name' => $updated->patient->name,
        ])]);

        return back();
    }
}
