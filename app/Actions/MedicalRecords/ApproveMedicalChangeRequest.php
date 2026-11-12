<?php

namespace App\Actions\MedicalRecords;

use App\Enums\ChangeRequestStatus;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalRecord;
use App\Models\User;
use App\Models\Visit;
use App\Notifications\MedicalChangeRequestReviewed;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ApproveMedicalChangeRequest
{
    public function handle(MedicalChangeRequest $request, User $actor): MedicalChangeRequest
    {
        // Hanya menentukan induk sebelum transaksi; relasi request diperiksa lagi setelah seluruh kunci diperoleh.
        $visitId = MedicalChangeRequest::query()->findOrFail($request->id)->medicalRecord()->firstOrFail()->visit_id;

        return DB::transaction(function () use ($request, $actor, $visitId): MedicalChangeRequest {
            // D-165/175: urutan seragam dengan Save mencegah deadlock dan membaca versi setelah menunggu kunci.
            $visit = Visit::query()->lockForUpdate()->findOrFail($visitId);
            $record = MedicalRecord::query()->where('visit_id', $visit->id)->lockForUpdate()->firstOrFail();
            $current = MedicalChangeRequest::query()->where('medical_record_id', $record->id)->lockForUpdate()->findOrFail($request->id);
            $current->setRelation('medicalRecord', $record->setRelation('visit', $visit));
            Gate::forUser($actor)->authorize('approve', $current);
            if ($current->status !== ChangeRequestStatus::Pending) {
                throw ValidationException::withMessages(['change_request' => trans('medical-records.change_request_already_reviewed')]);
            }

            $status = $record->version === $current->base_version ? ChangeRequestStatus::Approved : ChangeRequestStatus::Conflict;
            if ($status === ChangeRequestStatus::Approved) {
                $this->applyChanges($current, $record, $actor);
            } else {
                activity('medical-records')->causedBy($actor)->performedOn($current)->withProperties([
                    'old' => ['status' => ChangeRequestStatus::Pending->value], 'new' => ['status' => $status->value],
                    'version' => $record->version, 'method' => 'approval', 'change_request_id' => $current->id,
                ])->log('conflict_medical_change_request');
            }
            $current->update(['status' => $status, 'reviewed_by_user_id' => $actor->id, 'reviewed_at' => now()]);
            $visit->load('patient');
            $recipient = $current->requestedByUser;
            $notification = new MedicalChangeRequestReviewed($current);
            DB::afterCommit(fn () => $recipient->notify($notification));

            return $current;
        });
    }

    private function applyChanges(MedicalChangeRequest $request, MedicalRecord $record, User $actor): void
    {
        $record->fill(Arr::only($request->proposed_values, SaveMedicalRecord::FIELDS));
        $record->version++;
        $record->updatedByUser()->associate($actor);
        $record->save();
        activity('medical-records')->causedBy($actor)->performedOn($record)->withProperties([
            'old' => $request->before_values, 'new' => $request->proposed_values,
            'version' => $record->version, 'method' => 'approval', 'change_request_id' => $request->id,
        ])->log('save_medical_record');
    }
}
