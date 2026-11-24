<?php

namespace App\Support;

/**
 * Jumlah baris per halaman daftar berpaginasi. Cermin frontend: pilihan "Baris per halaman" `DataTablePagination`
 * (`resources/js/components/data-table/data-table-pagination.tsx`, `PAGE_SIZE_OPTIONS` = 10, 20, 25, 30, 40, 50, bawaan
 * shadcn) dan kunci query `per_page` (`DEFAULT_QUERY_KEYS.perPage`). Halaman dengan beberapa daftar memberi kunci sendiri
 * per daftar (mis. `schedules_per_page`) lewat argumen `$key`.
 */
class ListPagination
{
    /** Bawaan: `pageSize` awal TanStack Table dan pilihan pertama shadcn. */
    public const int PER_PAGE = 10;

    /** Pilihan terbesar shadcn; juga batas satu halaman terbesar untuk aksi massal. */
    public const int MAX_PER_PAGE = 50;

    public const string DEFAULT_KEY = 'per_page';

    /** @return array<string, list<string>> */
    public static function rules(string $key = self::DEFAULT_KEY): array
    {
        return [$key => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE]];
    }

    /** @param  array<string, mixed>  $validated  hasil `FormRequest::validated()` */
    public static function perPage(array $validated, string $key = self::DEFAULT_KEY): int
    {
        $perPage = $validated[$key] ?? null;

        return $perPage === null ? self::PER_PAGE : (int) $perPage;
    }
}
