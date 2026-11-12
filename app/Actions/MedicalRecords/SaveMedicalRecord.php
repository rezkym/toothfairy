<?php

namespace App\Actions\MedicalRecords;

use App\Models\MedicalRecord;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SaveMedicalRecord
{
    public const FIELDS = ['complaint', 'findings', 'diagnosis', 'treatment', 'medication', 'summary', 'recommendation', 'internal_note'];

    /** @param array<string, mixed> $attributes */
    public function handle(Visit $visit, array $attributes, User $actor): MedicalRecord
    {
        return DB::transaction(function () use ($visit, $attributes, $actor): MedicalRecord {
            // D-165: kunci induk juga melindungi simpan pertama ketika record belum ada.
            $currentVisit = Visit::query()->lockForUpdate()->findOrFail($visit->id);
            Gate::forUser($actor)->authorize('updateMedicalRecord', $currentVisit);
            $record = MedicalRecord::query()->where('visit_id', $currentVisit->id)->lockForUpdate()->firstOrNew();
            $isNew = ! $record->exists;
            $before = $isNew ? null : $record->only(self::FIELDS);
            $record->fill(Arr::only($attributes, self::FIELDS));
            $changes = Arr::only($record->getDirty(), self::FIELDS);

            if ($isNew || $changes !== []) {
                $record->visit_id = $currentVisit->id;
                $record->version = $isNew ? 1 : $record->version + 1;
                $record->updatedByUser()->associate($actor);
                $record->save();
                activity('medical-records')->causedBy($actor)->performedOn($record)->withProperties([
                    'old' => $before === null ? null : Arr::only($before, array_keys($changes)),
                    'new' => $changes, 'version' => $record->version, 'method' => 'direct',
                ])->log('save_medical_record');
            }

            return $record->setRelation('visit', $currentVisit->load('patient'));
        });
    }
}
