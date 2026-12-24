<?php

namespace App\Actions\MedicalRecords;

use App\Enums\ChangeRequestStatus;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalRecord;
use App\Models\ToothCondition;
use App\Models\Treatment;
use App\Models\User;
use App\Models\Visit;
use App\Notifications\MedicalChangeRequestReviewed;
use App\Support\DeadlockRetry;
use App\Support\OdontogramEntries;
use App\Support\TreatmentChoices;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ApproveMedicalChangeRequest
{
    public function __construct(
        private readonly SaveOdontogram $saveOdontogram,
        private readonly SaveTreatmentChoices $saveTreatmentChoices,
    ) {}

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

            // D-554: odontogram dibandingkan isinya, bukan versinya; konflik juga bila entri kunjungan berbeda dari snapshot pengajuan.
            $odontogramConflict = array_key_exists(SaveOdontogram::FIELD, $current->proposed_values)
                && OdontogramEntries::forVisit($visit->id) !== OdontogramEntries::canonical($current->before_values[SaveOdontogram::FIELD] ?? []);
            $status = $record->version === $current->base_version && ! $odontogramConflict ? ChangeRequestStatus::Approved : ChangeRequestStatus::Conflict;
            if ($status === ChangeRequestStatus::Approved) {
                $this->applyChanges($current, $record, $visit, $actor);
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
        }, DeadlockRetry::ATTEMPTS);
    }

    private function applyChanges(MedicalChangeRequest $request, MedicalRecord $record, Visit $visit, User $actor): void
    {
        $odontogram = $request->proposed_values[SaveOdontogram::FIELD] ?? null;
        if ($odontogram !== null) {
            $this->ensureConditionsAvailable($odontogram);
        }
        $chosen = $request->proposed_values[TreatmentChoices::FIELD] ?? null;
        if ($chosen !== null) {
            $this->ensureTreatmentsAvailable($request->before_values[TreatmentChoices::FIELD], $chosen);
        }

        // Catatan dan pilihan tindakan satu bagian catatan medis: satu kenaikan versi dan satu catatan aktivitas (D-1028).
        $recordKeys = [...SaveMedicalRecord::FIELDS, TreatmentChoices::FIELD];
        $recordChanges = Arr::only($request->proposed_values, $recordKeys);
        if ($recordChanges !== []) {
            $record->fill(Arr::only($recordChanges, SaveMedicalRecord::FIELDS));
            $record->version++;
            $record->updatedByUser()->associate($actor);
            $record->save();
            if ($chosen !== null) {
                $this->saveTreatmentChoices->handle($record, $chosen, $actor);
            }
            activity('medical-records')->causedBy($actor)->performedOn($record)->withProperties([
                'old' => Arr::only($request->before_values, $recordKeys), 'new' => $recordChanges,
                'version' => $record->version, 'method' => 'approval', 'change_request_id' => $request->id,
            ])->log('save_medical_record');
        }

        if ($odontogram !== null) {
            $this->saveOdontogram->replace($visit, $odontogram, $actor, ['method' => 'approval', 'change_request_id' => $request->id]);
        }
    }

    /**
     * D-1028: hanya tindakan yang ditambahkan yang harus masih aktif; yang sudah terpilih dan yang dilepas tidak diperiksa.
     * Nama yang ditulis tetap nama di permintaan.
     *
     * @param  list<array{treatment_id: int, treatment_name: string}>  $before
     * @param  list<array{treatment_id: int, treatment_name: string}>  $proposed
     */
    private function ensureTreatmentsAvailable(array $before, array $proposed): void
    {
        $addedIds = array_diff(array_column($proposed, 'treatment_id'), array_column($before, 'treatment_id'));
        if (Treatment::query()->whereKey($addedIds)->where('is_active', true)->count() !== count($addedIds)) {
            throw ValidationException::withMessages(['change_request' => trans('medical-records.change_request_treatment_unavailable')]);
        }
    }

    /**
     * D-178: kondisi bisa dinonaktifkan sejak pengajuan; dokter tidak boleh menerapkannya diam-diam.
     *
     * @param  list<array<string, mixed>>  $entries
     */
    private function ensureConditionsAvailable(array $entries): void
    {
        $ids = array_values(array_unique(array_column($entries, 'tooth_condition_id')));
        if (ToothCondition::query()->whereIn('id', $ids)->where('is_active', true)->count() !== count($ids)) {
            throw ValidationException::withMessages(['change_request' => trans('medical-records.change_request_condition_unavailable')]);
        }
    }
}
