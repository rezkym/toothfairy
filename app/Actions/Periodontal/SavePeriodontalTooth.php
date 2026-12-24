<?php

namespace App\Actions\Periodontal;

use App\Actions\MedicalRecords\SaveOdontogram;
use App\Models\PeriodontalMeasurement;
use App\Models\User;
use App\Models\Visit;
use App\Support\ClinicalVersion;
use App\Support\PeriodontalMeasurements;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SavePeriodontalTooth
{
    public function __construct(private readonly SaveOdontogram $saveOdontogram) {}

    /**
     * @param  array<string, mixed>  $data  hasil validasi: `base_version` dan `sites`
     * @return int versi gigi sesudah simpan
     */
    public function handle(Visit $visit, int $toothNumber, array $data, User $actor): int
    {
        return DB::transaction(function () use ($visit, $toothNumber, $data, $actor): int {
            $currentVisit = Visit::query()->lockForUpdate()->findOrFail($visit->id);
            Gate::forUser($actor)->authorize('updateOdontogram', $currentVisit);

            // Tanpa lockForUpdate: semua penulis gigi sudah memegang kunci kunjungan, dan mengunci baris yang belum ada
            // mengambil gap lock yang bisa membuat deadlock antar-kunjungan.
            // D-986: kunci kunjungan harus tetap query pertama; bacaan biasa sebelumnya membekukan snapshot REPEATABLE READ,
            // sehingga versi lama bisa menimpa.
            $toothVersion = $currentVisit->periodontalToothVersions()->firstOrNew(['tooth_number' => $toothNumber]);
            $version = $toothVersion->exists ? $toothVersion->version : 0;
            ClinicalVersion::ensureCurrent($version, (int) $data['base_version']);

            $active = $currentVisit->periodontalMeasurements()->where('tooth_number', $toothNumber);
            $old = PeriodontalMeasurements::canonical($active->get()->map(PeriodontalMeasurements::siteData(...))->all());
            $new = PeriodontalMeasurements::canonical($data['sites']);

            if ($new === $old) {
                return $version;
            }

            $method = Gate::forUser($actor)->allows('actsAsAssistant', $currentVisit)
                ? ['method' => 'delegation', ...$this->saveOdontogram->delegationContext($currentVisit, $actor)]
                : ['method' => 'direct'];
            $now = now();
            // UPDATE tanpa baris yang cocok mengambil gap lock; pada isian pertama dua kunjungan sekaligus itu deadlock.
            if ($old !== []) {
                $active->update(['superseded_at' => $now, 'updated_at' => $now]);
            }

            PeriodontalMeasurement::query()->insert(array_map(static fn (array $site): array => [
                ...$site,
                'visit_id' => $currentVisit->id,
                'patient_id' => $currentVisit->patient_id,
                'tooth_number' => $toothNumber,
                'recorded_by_user_id' => $actor->id,
                'created_at' => $now,
                'updated_at' => $now,
            ], $new));

            $toothVersion->fill(['version' => $version + 1])->save();

            activity('medical-records')->causedBy($actor)->performedOn($currentVisit)->withProperties([
                'tooth_number' => $toothNumber, 'old' => $old, 'new' => $new, ...$method,
            ])->log('save_periodontal');

            return $version + 1;
        });
    }
}
