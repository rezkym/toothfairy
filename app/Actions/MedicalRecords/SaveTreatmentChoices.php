<?php

namespace App\Actions\MedicalRecords;

use App\Models\MedicalRecord;
use App\Models\MedicalRecordTreatment;
use App\Models\User;

class SaveTreatmentChoices
{
    /**
     * Menerapkan susunan pilihan ke catatan (domains/06-clinical-records/data.md §2): yang tetap tidak disentuh, yang dilepas
     * ditandai `superseded_at`, yang baru ditambahkan dengan nama yang diberikan. Pemanggil sudah mengunci kunjungan,
     * mengotorisasi, dan memeriksa ketersediaan, serta menulis catatan aktivitas di transaksi yang sama.
     *
     * @param  list<array{treatment_id: int, treatment_name: string}>  $choices
     */
    public function handle(MedicalRecord $record, array $choices, User $actor): void
    {
        $current = $record->currentTreatments()->get();
        $now = now();

        $removedIds = $current->whereNotIn('treatment_id', array_column($choices, 'treatment_id'))->modelKeys();
        // UPDATE tanpa baris yang cocok mengambil gap lock, yang bisa membuat deadlock antar-kunjungan (D-986).
        if ($removedIds !== []) {
            MedicalRecordTreatment::query()->whereKey($removedIds)->update(['superseded_at' => $now, 'updated_at' => $now]);
        }

        $added = array_values(array_filter($choices, fn (array $choice): bool => ! $current->contains('treatment_id', $choice['treatment_id'])));
        if ($added !== []) {
            MedicalRecordTreatment::query()->insert(array_map(fn (array $choice): array => [
                ...$choice, 'medical_record_id' => $record->id, 'recorded_by_user_id' => $actor->id, 'created_at' => $now, 'updated_at' => $now,
            ], $added));
        }
    }
}
