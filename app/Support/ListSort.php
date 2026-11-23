<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Urut kolom daftar di server [D-265]: satu whitelist `id kolom frontend => ekspresi urut` dipakai bersama FormRequest
 * (`rules()`, kolom di luar whitelist = 422) dan controller (`apply()`). Urutan bawaan halaman selalu menjadi kunci
 * terakhir, sehingga paginasi stabil dan halaman tanpa `sort` berurutan persis seperti sebelumnya. Kunci query bawaan
 * sama dengan `DEFAULT_QUERY_KEYS` di `resources/js/components/data-table/data-table-query.ts`.
 */
class ListSort
{
    public const string DEFAULT_SORT_KEY = 'sort';

    public const string DEFAULT_DIRECTION_KEY = 'direction';

    private const string DEFAULT_DIRECTION = 'asc';

    private const array DIRECTIONS = ['asc', 'desc'];

    /**
     * @param  array<string, string|Closure(Builder<*>, 'asc'|'desc'): void>  $columns  nama kolom model sendiri, atau closure
     *                                                                                yang mengurutkan (kolom relasi: subquery di `orderBy`, bukan join atau `with`)
     * @param  Closure(Builder<*>): void  $defaultOrder  urutan bawaan halaman, ditambahkan setelah kolom pilihan pengguna
     */
    public function __construct(
        private readonly array $columns,
        private readonly Closure $defaultOrder,
        private readonly string $sortKey = self::DEFAULT_SORT_KEY,
        private readonly string $directionKey = self::DEFAULT_DIRECTION_KEY,
    ) {}

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys($this->columns);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            $this->sortKey => ['nullable', 'string', Rule::in($this->keys())],
            $this->directionKey => ['nullable', Rule::in(self::DIRECTIONS)],
        ];
    }

    /**
     * @param  Builder<*>  $query
     * @param  array<string, mixed>  $validated  hasil `FormRequest::validated()`
     */
    public function apply(Builder $query, array $validated): void
    {
        $sort = $validated[$this->sortKey] ?? null;

        if ($sort !== null) {
            $this->orderBy($query, $sort, $validated[$this->directionKey] ?? self::DEFAULT_DIRECTION);
        }

        ($this->defaultOrder)($query);
    }

    /**
     * @param  Builder<*>  $query
     */
    private function orderBy(Builder $query, string $sort, string $direction): void
    {
        $direction = match ($direction) {
            'asc', 'desc' => $direction,
            default => throw new InvalidArgumentException("Arah urut tidak dikenal: {$direction}"),
        };
        $column = $this->columns[$sort] ?? throw new InvalidArgumentException("Kolom urut tidak ada di whitelist: {$sort}");

        $column instanceof Closure ? $column($query, $direction) : $query->orderBy($column, $direction);
    }
}
