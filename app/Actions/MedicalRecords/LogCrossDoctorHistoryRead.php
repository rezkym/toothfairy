<?php

namespace App\Actions\MedicalRecords;

use App\Models\OdontogramEntry;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Audit pembacaan riwayat lintas dokter [PRD ACCESS-12, domains/10-reports-audit/spec-audit-aksi.md §4.3, D-191 (c)]: satu baris `medical-records` / `view_cross_doctor_history`
 * setiap pembukaan halaman kunjungan oleh dokter yang membuka data dokter lain, yaitu kunjungan milik dokter lain (`visit`) atau
 * kondisi terakhir odontogram yang memuat entri dokter lain (`odontogram_latest`). Tanpa isi klinis, tanpa dedup; asisten tidak dicatat
 * (tidak pernah membaca lintas dokter). Pembaca semua rekam medis dicatat `LogSuperadminMedicalRead`, bukan di sini. Pemanggil menulisnya sebelum merender, jadi gagal menulis log = permintaan gagal.
 */
class LogCrossDoctorHistoryRead
{
    public const SOURCE_VISIT = 'visit';

    public const SOURCE_ODONTOGRAM_LATEST = 'odontogram_latest';

    /**
     * @param  Collection<int, OdontogramEntry>  $latest  hasil `LatestOdontogram::forVisit` untuk pembaca yang sama (atribut `source_doctor_id`)
     */
    public function handle(User $reader, Visit $visit, Collection $latest): void
    {
        // D-599: akun dokter yang membaca sebagai asisten (praktik penugasannya) tidak membaca lintas dokter.
        if ($reader->readsAllClinicalRecords() || ! $reader->hasRole('doctor') || Gate::forUser($reader)->allows('actsAsAssistant', $visit)) {
            return;
        }

        $ownDoctorId = $reader->doctor()->value('id');
        $visitDoctorIds = $visit->doctor_id === $ownDoctorId ? [] : [$visit->doctor_id];
        $latestDoctorIds = $latest->map(fn (OdontogramEntry $entry): int => (int) $entry->getAttribute('source_doctor_id'))
            ->reject(fn (int $doctorId): bool => $doctorId === $ownDoctorId)->all();

        $sources = array_values(array_filter([
            $visitDoctorIds !== [] ? self::SOURCE_VISIT : null,
            $latestDoctorIds !== [] ? self::SOURCE_ODONTOGRAM_LATEST : null,
        ]));
        if ($sources === []) {
            return;
        }

        activity('medical-records')->causedBy($reader)->performedOn($visit)->withProperties([
            'patient_id' => $visit->patient_id,
            'doctor_ids' => collect([...$visitDoctorIds, ...$latestDoctorIds])->unique()->sort()->values()->all(),
            'sources' => $sources,
        ])->log('view_cross_doctor_history');
    }
}
