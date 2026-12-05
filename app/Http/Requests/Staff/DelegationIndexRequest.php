<?php

namespace App\Http\Requests\Staff;

use App\Http\Requests\SearchListRequest;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalEditDelegationRequest;
use App\Models\User;
use App\Support\ListPagination;
use App\Support\ListSort;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * Query halaman `staff/delegations`: tiap daftar punya kata cari (`*_q`, D-333), urut kolom (`*_sort`, `*_direction`, D-265),
 * dan jumlah baris per halaman (`*_per_page`, D-286) dengan kunci sendiri; awalan `delegations`, `requests`, `my_delegations`,
 * `my_requests`. Keempat kunci diterima tanpa memandang audiens; server hanya mengisi daftar audiens yang berhak. Kunci `q`
 * bersama (D-255) tidak dipakai lagi dan tidak divalidasi. Izin tetap diperiksa controller.
 */
class DelegationIndexRequest extends SearchListRequest
{
    /** Kunci kata cari empat daftar (D-333); aturannya sama dengan `q` induk (nullable, string, maksimal 100). */
    public const array SEARCH_KEYS = ['delegations_q', 'requests_q', 'my_delegations_q', 'my_requests_q'];

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $inherited = parent::rules();

        return [
            ...Arr::except($inherited, 'q'),
            ...array_fill_keys(self::SEARCH_KEYS, $inherited['q']),
            ...ListPagination::rules('delegations_per_page'), ...ListPagination::rules('requests_per_page'),
            ...ListPagination::rules('my_delegations_per_page'), ...ListPagination::rules('my_requests_per_page'),
            ...$this->delegationListSort()->rules(), ...$this->requestListSort()->rules(),
            ...$this->myDelegationListSort()->rules(), ...$this->myRequestListSort()->rules(),
        ];
    }

    /** Kata cari satu daftar (`$key` salah satu `SEARCH_KEYS`); `null` = tidak mencari. */
    public function termFor(string $key): ?string
    {
        return $this->validated($key);
    }

    /** Delegasi dokter (id kolom di `delegation-columns.tsx`); bawaan: terbaru dulu. */
    public function delegationListSort(): ListSort
    {
        return $this->listSortFor(MedicalEditDelegation::class, 'delegations', 'assistant', 'valid_until');
    }

    /** Permintaan yang menunggu keputusan dokter. */
    public function requestListSort(): ListSort
    {
        return $this->listSortFor(MedicalEditDelegationRequest::class, 'requests', 'assistant', 'requested_valid_until');
    }

    /** Delegasi milik asisten. */
    public function myDelegationListSort(): ListSort
    {
        return $this->listSortFor(MedicalEditDelegation::class, 'my_delegations', 'doctor', 'valid_until');
    }

    /** Permintaan milik asisten. */
    public function myRequestListSort(): ListSort
    {
        return $this->listSortFor(MedicalEditDelegationRequest::class, 'my_requests', 'doctor', 'requested_valid_until');
    }

    /**
     * Whitelist satu daftar: nama lawan (`assistant` atau `doctor`), cabang, dan berlaku sampai. Nama relasi diurutkan lewat
     * subquery agar tetap satu query.
     *
     * @param  class-string<Model>  $model
     * @param  'assistant'|'doctor'  $counterpart
     */
    private function listSortFor(string $model, string $prefix, string $counterpart, string $validUntilColumn): ListSort
    {
        $table = (new $model)->getTable();

        return new ListSort(
            columns: [
                $counterpart => function (Builder $query, string $direction) use ($table, $counterpart): void {
                    $query->orderBy(
                        $counterpart === 'assistant'
                            ? User::query()->select('name')->whereColumn('users.id', "{$table}.assistant_user_id")
                            : Doctor::query()->select('display_name')->whereColumn('doctors.id', "{$table}.doctor_id"),
                        $direction,
                    );
                },
                'branch' => function (Builder $query, string $direction) use ($table): void {
                    $query->orderBy(Branch::query()->select('name')->whereColumn('branches.id', "{$table}.branch_id"), $direction);
                },
                'valid_until' => $validUntilColumn,
            ],
            defaultOrder: function (Builder $query): void {
                $query->orderByDesc('id');
            },
            sortKey: "{$prefix}_sort",
            directionKey: "{$prefix}_direction",
        );
    }
}
