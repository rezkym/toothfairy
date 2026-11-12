<?php

namespace App\Http\Controllers\Staff;

use App\Actions\MedicalRecords\ApproveMedicalChangeRequest;
use App\Actions\MedicalRecords\RejectMedicalChangeRequest;
use App\Actions\MedicalRecords\RequestMedicalRecordChange;
use App\Enums\ChangeRequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\ApproveMedicalChangeRequest as ApproveChangeRequest;
use App\Http\Requests\Staff\RejectMedicalChangeRequest as RejectChangeRequest;
use App\Http\Requests\Staff\RequestMedicalRecordChangeRequest;
use App\Models\MedicalChangeRequest;
use App\Models\Visit;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class MedicalChangeRequestController extends Controller
{
    public function store(RequestMedicalRecordChangeRequest $request, Visit $visit, RequestMedicalRecordChange $requestMedicalRecordChange): RedirectResponse
    {
        $submitted = $requestMedicalRecordChange->handle($visit, [
            'proposed_values' => $request->validated('proposed_values'), 'reason' => $request->string('reason')->toString(),
        ], $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('medical-records.change_request_submitted', [
            'name' => $submitted->medicalRecord->visit->patient->name,
        ])]);

        return back();
    }

    public function approve(ApproveChangeRequest $request, MedicalChangeRequest $changeRequest, ApproveMedicalChangeRequest $approveMedicalChangeRequest): RedirectResponse
    {
        $reviewed = $approveMedicalChangeRequest->handle($changeRequest, $request->user());
        $isConflict = $reviewed->status === ChangeRequestStatus::Conflict;
        Inertia::flash('toast', ['type' => $isConflict ? 'warning' : 'success', 'message' => trans(
            $isConflict ? 'medical-records.change_request_conflict' : 'medical-records.change_request_approved',
            ['name' => $reviewed->medicalRecord->visit->patient->name],
        )]);

        return back();
    }

    public function reject(RejectChangeRequest $request, MedicalChangeRequest $changeRequest, RejectMedicalChangeRequest $rejectMedicalChangeRequest): RedirectResponse
    {
        $reviewed = $rejectMedicalChangeRequest->handle($changeRequest, $request->user(), $request->string('review_note')->toString());
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('medical-records.change_request_rejected', [
            'name' => $reviewed->medicalRecord->visit->patient->name,
        ])]);

        return back();
    }
}
