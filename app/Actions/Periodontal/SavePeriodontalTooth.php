<?php

namespace App\Actions\Periodontal;

use App\Actions\MedicalRecords\SaveOdontogram;
use App\Models\PeriodontalMeasurement;
use App\Models\User;
use App\Models\Visit;
use App\Support\PeriodontalMeasurements;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SavePeriodontalTooth
{
    public function __construct(private readonly SaveOdontogram $saveOdontogram) {}

    /** @param array<int, array<string, mixed>> $sites */
    public function handle(Visit $visit, int $toothNumber, array $sites, User $actor): bool
    {
        return DB::transaction(function () use ($visit, $toothNumber, $sites, $actor): bool {
            $currentVisit = Visit::query()->lockForUpdate()->findOrFail($visit->id);
            Gate::forUser($actor)->authorize('updateOdontogram', $currentVisit);

            $active = $currentVisit->periodontalMeasurements()->where('tooth_number', $toothNumber);
            $old = PeriodontalMeasurements::canonical($active->get()->map(PeriodontalMeasurements::siteData(...))->all());
            $new = PeriodontalMeasurements::canonical($sites);

            if ($new === $old) {
                return false;
            }

            $method = Gate::forUser($actor)->allows('actsAsAssistant', $currentVisit)
                ? ['method' => 'delegation', ...$this->saveOdontogram->delegationContext($currentVisit, $actor)]
                : ['method' => 'direct'];
            $now = now();
            $active->update(['superseded_at' => $now, 'updated_at' => $now]);

            PeriodontalMeasurement::query()->insert(array_map(static fn (array $site): array => [
                ...$site,
                'visit_id' => $currentVisit->id,
                'patient_id' => $currentVisit->patient_id,
                'tooth_number' => $toothNumber,
                'recorded_by_user_id' => $actor->id,
                'created_at' => $now,
                'updated_at' => $now,
            ], $new));

            activity('medical-records')->causedBy($actor)->performedOn($currentVisit)->withProperties([
                'tooth_number' => $toothNumber, 'old' => $old, 'new' => $new, ...$method,
            ])->log('save_periodontal');

            return true;
        });
    }
}
