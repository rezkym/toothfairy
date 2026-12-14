<?php

namespace App\Actions\Periodontal;

use App\Actions\MedicalRecords\SaveOdontogram;
use App\Enums\Dentition;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SetPatientDentition
{
    public function __construct(private readonly SaveOdontogram $saveOdontogram) {}

    public function handle(Visit $visit, ?Dentition $dentition, User $actor): void
    {
        DB::transaction(function () use ($visit, $dentition, $actor): void {
            $currentVisit = Visit::query()->lockForUpdate()->findOrFail($visit->id);
            Gate::forUser($actor)->authorize('updateOdontogram', $currentVisit);

            // D-253: kunjungan berbeda berbagi kunci pasien, termasuk sebelum baris preferensi ada.
            $patient = Patient::query()->lockForUpdate()->findOrFail($currentVisit->patient_id);
            if (Gate::forUser($actor)->allows('actsAsAssistant', $currentVisit)) {
                $this->saveOdontogram->delegationContext($currentVisit, $actor);
            }

            $preference = $patient->dentitionPreference()->lockForUpdate()->firstOrNew();
            $old = $preference->dentition?->value;
            $preference->fill(['dentition' => $dentition, 'set_by_user_id' => $actor->id])->save();

            activity('medical-records')->causedBy($actor)->performedOn($patient)->withProperties([
                'old' => $old, 'new' => $dentition?->value, 'visit_id' => $currentVisit->id,
            ])->log('update_patient_dentition');
        });
    }
}
