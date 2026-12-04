<?php

namespace App\Support;

/**
 * Jumlah baris per halaman daftar berpaginasi. Cermin frontend: pilihan "Baris per halaman" `DataTablePerPage`
 * (`resources/js/components/data-table/data-table-per-page.tsx`, `PAGE_SIZE_OPTIONS`) dan kunci query `per_page`
 * (`DEFAULT_QUERY_KEYS.perPage` di `data-table-query.ts`). `PER_PAGE_OPTIONS` dan `PAGE_SIZE_OPTIONS` harus selalu sama: ubah satu, ubah
 * keduanya. Halaman dengan beberapa daftar memberi kunci sendiri per daftar (mis. `schedules_per_page`) lewat argumen `$key`.
 *
 * Nilai `per_page` di luar pilihan (mis. `?per_page=3` dari URL manual) tidak menjadi galat: `perPage()` memakai bawaan
 * `PER_PAGE`, sehingga pemilih "Baris per halaman" di frontend selalu terisi. Hanya nilai yang bukan bilangan bulat ditolak.
 */
class ListPagination
{
    /** Pilihan jumlah baris per halaman; cermin `PAGE_SIZE_OPTIONS` frontend. */
    public const array PER_PAGE_OPTIONS = [10, 20, 25, 30, 40, 50];

    /** Bawaan: pilihan pertama, juga `pageSize` awal TanStack Table. */
    public const int PER_PAGE = self::PER_PAGE_OPTIONS[0];

    /** Pilihan terbesar (terakhir); juga batas satu halaman terbesar untuk aksi massal. */
    public const int MAX_PER_PAGE = self::PER_PAGE_OPTIONS[5];

    public const string DEFAULT_KEY = 'per_page';

    /** @return array<string, list<string>> */
    public static function rules(string $key = self::DEFAULT_KEY): array
    {
        return [$key => ['nullable', 'integer']];
    }

    /** @param  array<string, mixed>  $validated  hasil `FormRequest::validated()` */
    public static function perPage(array $validated, string $key = self::DEFAULT_KEY): int
    {
        $perPage = (int) ($validated[$key] ?? 0);

        return in_array($perPage, self::PER_PAGE_OPTIONS, true) ? $perPage : self::PER_PAGE;
    }
}
