<?php

namespace App\Support;

use App\Models\MedicalRecord;
use App\Models\Treatment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Pilihan tindakan rekam medis (domains/06-clinical-records/backend.md §3.1): pembacaan pilihan berlaku, daftar yang boleh
 * dipilih, dan cek ketersediaan. Semua bacaan tanpa kunci baris; kunci kunjungan milik pemanggil yang melindungi catatan.
 * Satu pilihan = `{treatment_id, treatment_name}`, dengan nama salinan saat dipilih.
 */
final class TreatmentChoices
{
    /** Kunci pilihan pada catatan aktivitas dan permintaan perubahan. */
    public const FIELD = 'treatment_choices';

    /** @return list<array{treatment_id: int, treatment_name: string}> pilihan berlaku, urut dipilih */
    public static function current(?MedicalRecord $record): array
    {
        if ($record === null || ! $record->exists) {
            return [];
        }

        $choices = [];
        foreach ($record->currentTreatments()->get() as $row) {
            $choices[] = ['treatment_id' => $row->treatment_id, 'treatment_name' => $row->treatment_name];
        }

        return $choices;
    }

    /**
     * Pilihan berlaku dalam bentuk layar; memakai relasi yang sudah dimuat pemanggil bila ada.
     *
     * @return list<array{id: int, name: string}> urut dipilih, dengan nama salinan
     */
    public static function forScreen(?MedicalRecord $record): array
    {
        $choices = [];
        foreach ($record->currentTreatments ?? [] as $row) {
            $choices[] = ['id' => $row->treatment_id, 'name' => $row->treatment_name];
        }

        return $choices;
    }

    /**
     * Dibandingkan sebagai himpunan: urutan berbeda bukan perubahan (D-1025).
     *
     * @param  list<array{treatment_id: int, treatment_name: string}>  $current
     * @param  array<int, int|string>  $treatmentIds
     */
    public static function differs(array $current, array $treatmentIds): bool
    {
        $currentIds = array_column($current, 'treatment_id');

        return array_diff($currentIds, $treatmentIds) !== [] || array_diff($treatmentIds, $currentIds) !== [];
    }

    /**
     * Susunan pilihan sesudah `$treatmentIds` diterapkan: yang tetap terpilih memakai salinan lamanya (walau tindakannya kini
     * nonaktif), disusul yang baru menurut urutan kiriman dengan nama bank saat ini. Yang baru harus aktif dan berlaku di semua
     * cabang atau di cabang kunjungan (D-1026).
     *
     * @param  list<array{treatment_id: int, treatment_name: string}>  $current
     * @param  array<int, int|string>  $treatmentIds
     * @param  string  $errorKey  kunci galat validasi menurut bentuk kiriman pemanggil
     * @return list<array{treatment_id: int, treatment_name: string}>
     *
     * @throws ValidationException
     */
    public static function choose(array $current, array $treatmentIds, int $branchId, string $errorKey = 'treatment_ids'): array
    {
        $treatmentIds = array_map(intval(...), $treatmentIds);
        $kept = array_values(array_filter($current, fn (array $choice): bool => in_array($choice['treatment_id'], $treatmentIds, true)));
        $addedIds = array_values(array_diff($treatmentIds, array_column($current, 'treatment_id')));
        if ($addedIds === []) {
            return $kept;
        }

        $bank = Treatment::query()->whereKey($addedIds)->get()->keyBy('id');
        $added = [];
        $inactiveNames = [];
        foreach ($addedIds as $id) {
            $treatment = $bank->get($id);
            // Didahulukan dan tanpa nama, supaya nama tindakan cabang lain tidak bocor.
            if ($treatment === null || ($treatment->branch_id !== null && $treatment->branch_id !== $branchId)) {
                throw ValidationException::withMessages([$errorKey => trans('medical-records.treatment_unavailable')]);
            }
            if (! $treatment->is_active) {
                $inactiveNames[] = $treatment->name;
            }
            $added[] = ['treatment_id' => $id, 'treatment_name' => $treatment->name];
        }
        if ($inactiveNames !== []) {
            throw ValidationException::withMessages([$errorKey => trans('medical-records.treatment_inactive', ['names' => implode(', ', $inactiveNames)])]);
        }

        return [...$kept, ...$added];
    }

    /** @return list<array{id: int, name: string}> tindakan aktif yang boleh dipilih di cabang itu, urut tampil (D-1029) */
    public static function options(int $branchId): array
    {
        $options = [];
        $treatments = Treatment::query()->where('is_active', true)
            ->where(fn (Builder $scope) => $scope->whereNull('branch_id')->orWhere('branch_id', $branchId))
            ->orderBy('sort_order')->orderBy('id')->get();
        foreach ($treatments as $treatment) {
            $options[] = ['id' => $treatment->id, 'name' => $treatment->name];
        }

        return $options;
    }
}
