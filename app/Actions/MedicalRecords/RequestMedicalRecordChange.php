<?php

namespace App\Actions\MedicalRecords;

use App\Enums\ChangeRequestStatus;
use App\Enums\MedicalRecordField;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalRecord;
use App\Models\User;
use App\Models\Visit;
use App\Notifications\MedicalChangeRequestSubmitted;
use App\Support\OdontogramEntries;
use App\Support\TreatmentChoices;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class RequestMedicalRecordChange
{
    /** @param array{proposed_values: array<string, mixed>, reason: string} $attributes */
    public function handle(Visit $visit, array $attributes, User $actor): MedicalChangeRequest
    {
        return DB::transaction(function () use ($visit, $attributes, $actor): MedicalChangeRequest {
            $currentVisit = Visit::query()->lockForUpdate()->findOrFail($visit->id);
            Gate::forUser($actor)->authorize('create', [MedicalChangeRequest::class, $currentVisit]);
            $record = MedicalRecord::query()->where('visit_id', $currentVisit->id)->lockForUpdate()->first();
            if ($record === null) {
                throw ValidationException::withMessages(['change_request' => trans('medical-records.change_request_record_unavailable')]);
            }

            $proposed = Arr::only($attributes['proposed_values'], SaveMedicalRecord::FIELDS);
            $changes = array_filter($proposed, fn (?string $value, string $field): bool => $record->getAttribute($field) !== $value, ARRAY_FILTER_USE_BOTH);
            $before = $record->only(array_keys($changes));
            // D-178: daftar entri pengganti. D-554: dasar konfliknya snapshot entri saat diajukan; versi odontogram untuk simpanan langsung.
            if (array_key_exists(SaveOdontogram::FIELD, $attributes['proposed_values'])) {
                $proposedOdontogram = OdontogramEntries::canonical($attributes['proposed_values'][SaveOdontogram::FIELD]);
                $currentOdontogram = OdontogramEntries::forVisit($currentVisit->id);
                if ($proposedOdontogram !== $currentOdontogram) {
                    $changes[SaveOdontogram::FIELD] = $proposedOdontogram;
                    $before[SaveOdontogram::FIELD] = $currentOdontogram;
                }
            }
            // D-1028: pilihan diusulkan hanya bila himpunannya berbeda, dan dihitung sebagai bagian `treatment`.
            $chosenBefore = TreatmentChoices::current($record);
            $treatmentIds = $attributes['proposed_values']['treatment_ids'] ?? null;
            $choicesChanged = $treatmentIds !== null && TreatmentChoices::differs($chosenBefore, $treatmentIds);
            $this->ensureApprovalRequired($currentVisit, $actor, [...array_keys($changes), ...($choicesChanged ? [MedicalRecordField::Treatment->value] : [])]);
            if ($choicesChanged) {
                $changes[TreatmentChoices::FIELD] = TreatmentChoices::choose($chosenBefore, $treatmentIds, $currentVisit->branch_id, 'proposed_values.treatment_ids');
                $before[TreatmentChoices::FIELD] = $chosenBefore;
            }
            $request = MedicalChangeRequest::query()->create([
                'medical_record_id' => $record->id, 'requested_by_user_id' => $actor->id, 'base_version' => $record->version,
                'before_values' => $before, 'proposed_values' => $changes,
                'reason' => $attributes['reason'], 'status' => ChangeRequestStatus::Pending,
            ]);
            $request->setRelation('medicalRecord', $record->setRelation('visit', $currentVisit->load('patient')));
            $recipient = $currentVisit->doctor->user;
            $notification = new MedicalChangeRequestSubmitted($request);
            DB::afterCommit(fn () => $recipient->notify($notification));

            return $request;
        });
    }

    /** @param list<string> $changedFields */
    private function ensureApprovalRequired(Visit $visit, User $actor, array $changedFields): void
    {
        if ($changedFields === []) {
            throw ValidationException::withMessages(['change_request' => trans('medical-records.change_request_no_changes')]);
        }

        $coveredFields = MedicalEditDelegation::query()->effectiveFor($actor->id, $visit->doctor_id, $visit->branch_id)
            ->orderBy('id')->lockForUpdate()->get()->flatMap(fn (MedicalEditDelegation $delegation): array => $delegation->allowed_fields)->all();
        // D-175: internal_note boleh diusulkan, tetapi tetap tidak pernah tercakup delegasi (D-36).
        $coveredFields = array_intersect($coveredFields, [...SaveMedicalRecord::DELEGABLE_FIELDS, SaveOdontogram::FIELD]);
        if (array_diff($changedFields, $coveredFields) === []) {
            throw ValidationException::withMessages(['change_request' => trans('medical-records.change_request_delegated')]);
        }
    }
}
