<?php

namespace App\Actions\MedicalRecords;

use App\Models\OdontogramEntry;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Audit pembacaan riwayat lintas dokter [PRD ACCESS-12, domains/10-reports-audit/spec-audit-aksi.md §4.3, D-191 (c)]: satu baris `medical-records` / `view_cross_doctor_history`
 * setiap pembukaan oleh dokter yang membuka data dokter lain, yaitu di halaman kunjungan kunjungan milik dokter lain (`visit`) atau
 * kondisi terakhir odontogram yang memuat entri dokter lain (`odontogram_latest`), dan di riwayat satu gigi kunjungan dokter lain yang
 * dikirim (`tooth_history`). Tanpa isi klinis, tanpa dedup; asisten tidak dicatat (tidak pernah membaca lintas dokter). Pembaca semua
 * rekam medis dicatat `LogSuperadminMedicalRead`, bukan di sini. Pemanggil menulisnya sebelum merespons, jadi gagal menulis log =
 * permintaan gagal.
 */
class LogCrossDoctorHistoryRead
{
    public const SOURCE_VISIT = 'visit';

    public const SOURCE_ODONTOGRAM_LATEST = 'odontogram_latest';

    public const SOURCE_TOOTH_HISTORY = 'tooth_history';

    /**
     * Halaman kunjungan dan cetak PDF.
     *
     * @param  Collection<int, OdontogramEntry>  $latest  hasil `LatestOdontogram::forVisit` untuk pembaca yang sama (atribut `source_doctor_id`)
     */
    public function handle(User $reader, Visit $visit, Collection $latest): void
    {
        $this->record($reader, $visit, [
            self::SOURCE_VISIT => [$visit->doctor_id],
            self::SOURCE_ODONTOGRAM_LATEST => $latest->map(fn (OdontogramEntry $entry): int => (int) $entry->getAttribute('source_doctor_id'))->all(),
        ]);
    }

    /**
     * Riwayat satu gigi: `visit` adalah kunjungan yang dibuka.
     *
     * @param  array<int, int>  $doctorIds  dokter dari setiap kunjungan yang dikirim
     */
    public function forToothHistory(User $reader, Visit $visit, array $doctorIds): void
    {
        $this->record($reader, $visit, [self::SOURCE_TOOTH_HISTORY => $doctorIds]);
    }

    /**
     * Satu tempat untuk syarat siapa yang dicatat dan penulisan barisnya.
     *
     * @param  array<string, array<int, int>>  $doctorIdsBySource  dokter yang datanya dibuka, per sumber; dokter pembaca sendiri tidak dihitung
     */
    private function record(User $reader, Visit $visit, array $doctorIdsBySource): void
    {
        // D-599: akun dokter yang membaca sebagai asisten (praktik penugasannya) tidak membaca lintas dokter.
        if ($reader->readsAllClinicalRecords() || ! $reader->hasRole('doctor') || Gate::forUser($reader)->allows('actsAsAssistant', $visit)) {
            return;
        }

        $ownDoctorId = $reader->doctor()->value('id');
        $others = array_filter(array_map(
            fn (array $doctorIds): array => array_values(array_filter($doctorIds, fn (int $doctorId): bool => $doctorId !== $ownDoctorId)),
            $doctorIdsBySource,
        ));
        if ($others === []) {
            return;
        }

        activity('medical-records')->causedBy($reader)->performedOn($visit)->withProperties([
            'patient_id' => $visit->patient_id,
            'doctor_ids' => collect($others)->flatten()->unique()->sort()->values()->all(),
            'sources' => array_keys($others),
        ])->log('view_cross_doctor_history');
    }
}
