<?php

namespace App\Actions\MedicalRecords;

use App\Enums\MedicalReadSource;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;

/**
 * Audit pembukaan data medis oleh pembaca semua rekam medis (Superadmin) [ACCESS-12, domains/10-reports-audit/spec-audit-aksi.md
 * §4.3]: satu baris `medical-records` / `view_medical_records` setiap pembukaan, tanpa dedup, tanpa isi klinis, nama berkas, atau
 * nama pasien. Pembaca lain tidak dicatat di sini. Pemanggil menulisnya sebelum merespons, jadi gagal menulis log = permintaan gagal.
 */
class LogSuperadminMedicalRead
{
    /**
     * @param  Visit|Patient|null  $subject  kunjungan atau pasien yang dibuka; null untuk daftar lintas pasien
     * @param  array<int, int>  $visitIds  kunjungan yang datanya dikirim
     */
    public function handle(User $reader, MedicalReadSource $source, Visit|Patient|null $subject, ?int $patientId, array $visitIds): void
    {
        if (! $reader->readsAllClinicalRecords()) {
            return;
        }

        $visitIds = array_values(array_unique($visitIds));
        sort($visitIds);
        $activity = activity('medical-records')->causedBy($reader);
        if ($subject !== null) {
            $activity->performedOn($subject);
        }
        $activity->withProperties(['source' => $source->value, 'patient_id' => $patientId, 'visit_ids' => $visitIds])
            ->log('view_medical_records');
    }
}
