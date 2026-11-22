<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/** Pencarian daftar `q` [D-255]: satu pembuat pola `LIKE` dan satu cara mencocokkan sebagian kolom model sendiri dan kolom relasi. */
class ListSearch
{
    /** Pola `LIKE` "mengandung kata cari"; `\`, `%`, `_` pada kata cari dicari apa adanya, bukan wildcard. */
    public static function pattern(string $term): string
    {
        return '%'.addcslashes($term, '\\%_').'%';
    }

    /**
     * Tanpa kata cari (`null`) query tidak berubah.
     *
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

        $pattern = self::pattern($term);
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
