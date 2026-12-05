<?php

namespace App\Actions\MedicalRecords;

use App\Enums\ChangeRequestStatus;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalRecord;
use App\Models\User;
use App\Models\Visit;
use App\Notifications\MedicalChangeRequestReviewed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class RejectMedicalChangeRequest
{
    public function handle(MedicalChangeRequest $request, User $actor, string $reviewNote): MedicalChangeRequest
    {
        $visitId = MedicalChangeRequest::query()->findOrFail($request->id)->medicalRecord()->firstOrFail()->visit_id;

        return DB::transaction(function () use ($request, $actor, $reviewNote, $visitId): MedicalChangeRequest {
            $visit = Visit::query()->lockForUpdate()->findOrFail($visitId);
            $record = MedicalRecord::query()->where('visit_id', $visit->id)->lockForUpdate()->firstOrFail();
            $current = MedicalChangeRequest::query()->where('medical_record_id', $record->id)->lockForUpdate()->findOrFail($request->id);
            $current->setRelation('medicalRecord', $record->setRelation('visit', $visit));
            Gate::forUser($actor)->authorize('reject', $current);
            if ($current->status !== ChangeRequestStatus::Pending) {
                throw ValidationException::withMessages(['change_request' => trans('medical-records.change_request_already_reviewed')]);
            }

            Validator::make(['review_note' => $reviewNote], ['review_note' => ['required', 'string']])->validate();
            $current->update([
                'status' => ChangeRequestStatus::Rejected, 'review_note' => $reviewNote,
                'reviewed_by_user_id' => $actor->id, 'reviewed_at' => now(),
            ]);
            activity('medical-records')->causedBy($actor)->performedOn($current)->withProperties([
                'old' => ['status' => ChangeRequestStatus::Pending->value], 'new' => ['status' => ChangeRequestStatus::Rejected->value],
                'version' => $record->version, 'method' => 'approval', 'change_request_id' => $current->id,
            ])->log('reject_medical_change_request');
            $visit->load('patient');
            $recipient = $current->requestedByUser;
            $notification = new MedicalChangeRequestReviewed($current);
            DB::afterCommit(fn () => $recipient->notify($notification));

            return $current;
        });
    }
}
