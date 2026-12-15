<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\BranchSessionQuota;
use Illuminate\Support\Facades\Lang;

/**
 * Satu-satunya pembaca kuota sesi per cabang [D-624]: nilai baris cabang bila ada, bila tidak bawaan `config/clinic.php`
 * (cabang baru tidak membuat baris; baris dibuat saat pertama kali diubah). Aturannya dimiliki domains/03-schedule-sessions/spec.md §4.
 */
final class BranchSessionQuotas
{
    /** Batas teknis kolom `unsignedSmallInteger` (bukan aturan bisnis; batas bisnis = `max_capacity` cabang) [D-626]. */
    public const int COLUMN_LIMIT = 65535;

    /** @return array{initial_capacity: int, max_capacity: int} */
    public static function defaults(): array
    {
        return [
            'initial_capacity' => config()->integer('clinic.session_quota.initial_capacity'),
            'max_capacity' => config()->integer('clinic.session_quota.max_capacity'),
        ];
    }

    /** @return array{initial_capacity: int, max_capacity: int} */
    public static function for(Branch|int $branch): array
    {
        $branchId = $branch instanceof Branch ? $branch->id : $branch;

        return self::resolve(BranchSessionQuota::query()->where('branch_id', $branchId)->first());
    }

    /**
     * Kuota berlaku cabang-cabang itu dalam satu query, urut id cabang; dipakai prop `branchQuotas` form petugas [D-626].
     *
     * @param  array<int, int>  $branchIds
     * @return list<array{branch_id: int, initial_capacity: int, max_capacity: int}>
     */
    public static function forBranches(array $branchIds): array
    {
        $branchIds = array_values(array_unique($branchIds));
        sort($branchIds);
        $rows = BranchSessionQuota::query()->whereIn('branch_id', $branchIds)->get()->keyBy('branch_id');

        return array_map(fn (int $branchId): array => ['branch_id' => $branchId, ...self::resolve($rows->get($branchId))], $branchIds);
    }

    /**
     * Pesan galat bila `$capacity` melebihi batas maksimal cabang, atau null. Nilai yang sama dengan nilai tersimpan (`$stored`)
     * selalu diterima agar sesi dan jadwal lama yang kuotanya di atas batas tetap dapat diubah bagian lainnya [D-626].
     */
    public static function capacityError(Branch|int $branch, int $capacity, ?int $stored = null): ?string
    {
        if ($capacity === $stored) {
            return null;
        }
        $max = self::for($branch)['max_capacity'];

        return $capacity > $max ? Lang::string('sessions.capacity_above_branch_max', ['max' => $max]) : null;
    }

    /** @return array{initial_capacity: int, max_capacity: int} */
    public static function resolve(?BranchSessionQuota $quota): array
    {
        return $quota === null
            ? self::defaults()
            : ['initial_capacity' => $quota->initial_capacity, 'max_capacity' => $quota->max_capacity];
    }
}
