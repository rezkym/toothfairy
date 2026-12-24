<?php

namespace App\Http\Controllers\Staff;

use App\Actions\MedicalRecords\ApproveMedicalChangeRequest;
use App\Actions\MedicalRecords\LogSuperadminMedicalRead;
use App\Actions\MedicalRecords\RejectMedicalChangeRequest;
use App\Actions\MedicalRecords\RequestMedicalRecordChange;
use App\Enums\ChangeRequestStatus;
use App\Enums\MedicalReadSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\ApproveMedicalChangeRequest as ApproveChangeRequest;
use App\Http\Requests\Staff\MedicalChangeRequestIndexRequest;
use App\Http\Requests\Staff\RejectMedicalChangeRequest as RejectChangeRequest;
use App\Http\Requests\Staff\RequestMedicalRecordChangeRequest;
use App\Http\Resources\MedicalChangeRequestFiltersResource;
use App\Http\Resources\StaffMedicalChangeRequestResource;
use App\Models\MedicalChangeRequest;
use App\Models\Visit;
use App\Support\ListSearch;
use App\Support\NotificationOnlyReload;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class MedicalChangeRequestController extends Controller
{
    public function index(MedicalChangeRequestIndexRequest $request, LogSuperadminMedicalRead $logSuperadminMedicalRead): Response
    {
        $component = 'staff/change-requests/index';
        $status = $request->validated('status', ChangeRequestStatus::Pending->value);
        $list = MedicalChangeRequest::query()->visibleTo($request->user())
            ->when($status === ChangeRequestStatus::Pending->value,
                fn ($query) => $query->where('status', ChangeRequestStatus::Pending),
                fn ($query) => $query->whereIn('status', [ChangeRequestStatus::Approved, ChangeRequestStatus::Rejected, ChangeRequestStatus::Conflict]))
            ->tap(fn ($query) => ListSearch::apply($query, $request->validated('q'), [
                'medicalRecord.visit.patient' => ['name', 'medical_record_number'], 'requestedByUser' => 'name',
            ]))
            ->with(['medicalRecord.visit.patient', 'medicalRecord.visit.doctor', 'medicalRecord.visit.branch', 'requestedByUser']);
        $request->listSort()->apply($list, $request->validated());
        $requests = $list->paginate($request->perPage())->withQueryString();
        if (! NotificationOnlyReload::matches($request, $component)) {
            $logSuperadminMedicalRead->handle($request->user(), MedicalReadSource::ChangeRequests, null, null,
                $requests->getCollection()->map(fn (MedicalChangeRequest $row): int => $row->medicalRecord->visit_id)->all());
        }

        return Inertia::render($component, [
            'changeRequests' => StaffMedicalChangeRequestResource::collection($requests),
            'filters' => MedicalChangeRequestFiltersResource::make(['status' => $status, 'q' => $request->validated('q')])->resolve($request),
        ]);
    }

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
