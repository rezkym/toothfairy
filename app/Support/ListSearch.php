<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/** Kolom cari `q` daftar petugas [D-255]: cocok sebagian pada kolom model sendiri dan kolom relasi, tanpa menjadikan `%`/`_` pola. */
class ListSearch
{
    /** Panjang maksimum `q`; sama dengan `maxLength` kolom cari di halaman. */
    public const int MAX_LENGTH = 100;

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<string, string|list<string>>  $relationColumns  nama relasi (boleh bertitik) => kolom (satu atau beberapa) yang dicocokkan
     * @param  list<string>  $ownColumns  kolom tabel model sendiri
     */
    public static function apply(Builder $query, ?string $term, array $relationColumns, array $ownColumns = []): void
    {
        if ($term === null) {
            return;
        }

        $pattern = '%'.addcslashes($term, '\\%_').'%';
        $query->where(function (Builder $match) use ($pattern, $relationColumns, $ownColumns): void {
            foreach ($ownColumns as $column) {
                $match->orWhere($column, 'like', $pattern);
            }
            foreach ($relationColumns as $relation => $columns) {
                $match->orWhereHas($relation, fn (Builder $related) => $related->where(function (Builder $any) use ($columns, $pattern): void {
                    foreach ((array) $columns as $column) {
                        $any->orWhere($column, 'like', $pattern);
                    }
                }));
            }
        });
    }
}
