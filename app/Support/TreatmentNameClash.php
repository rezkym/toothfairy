<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Treatment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Satu-satunya pencarian nama kembar bank tindakan (domains/06-clinical-records/spec-bank-tindakan.md §4). Membaca dengan kunci,
 * jadi dipanggil di dalam transaksi yang sudah mengunci baris klinik (data.md §6.3).
 */
final class TreatmentNameClash
{
    /** @param string|null $branchNames cabang pemakai, urut ID dan dipisah koma; `null` = dipakai tindakan semua cabang */
    private function __construct(public readonly ?string $branchNames) {}

    /** Bentrok nama aktif untuk tindakan pada lingkup `$branchId` (`null` = semua cabang, yang berbentrok dengan cabang mana pun). */
    public static function find(string $name, ?int $branchId, ?int $ignoreId = null): ?self
    {
        $taken = Treatment::query()
            ->where('is_active', true)
            ->where('name', $name)
            ->when($branchId !== null, fn (Builder $query) => $query
                ->where(fn (Builder $scope) => $scope->whereNull('branch_id')->orWhere('branch_id', $branchId)))
            ->when($ignoreId !== null, fn (Builder $query) => $query->whereKeyNot($ignoreId))
            ->lockForUpdate()
            ->get();

        if ($taken->isEmpty()) {
            return null;
        }

        return new self($taken->contains('branch_id', null) ? null : Branch::query()
            ->whereKey($taken->pluck('branch_id')->all())->orderBy('id')->pluck('name')->implode(', '));
    }

    /** @throws ValidationException */
    public function reject(string $field): never
    {
        throw ValidationException::withMessages([$field => $this->branchNames === null
            ? trans('treatments.name.taken_everywhere')
            : trans('treatments.name.taken_in_branch', ['branch' => $this->branchNames])]);
    }
}
