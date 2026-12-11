<?php

use App\Support\ListPagination;
use Tests\TestCase;

uses(TestCase::class);

// Sumber: D-286 (bawaan 10; pilihan 10/20/25/30/40/50; maksimum 50 = pilihan terakhir; `per_page` di luar pilihan jatuh ke
// bawaan tanpa galat; bukan bilangan bulat ditolak validasi, D-299 j13, j14), D-255 (satu nilai untuk semua halaman daftar),
// design/04-components/04-data-table.md §Baris per halaman (pilihan "Baris per halaman" sama dengan `PAGE_SIZE_OPTIONS` frontend).
it('D-286: jumlah baris per halaman daftar adalah 10, satu nilai untuk semua halaman', function () {
    expect(ListPagination::PER_PAGE)->toBe(10);
});

it('D-286: pilihan jumlah baris per halaman 10/20/25/30/40/50; bawaan pilihan pertama, maksimum pilihan terakhir', function () {
    expect(ListPagination::PER_PAGE_OPTIONS)->toBe([10, 20, 25, 30, 40, 50])
        ->and(ListPagination::PER_PAGE)->toBe(ListPagination::PER_PAGE_OPTIONS[0])
        ->and(ListPagination::MAX_PER_PAGE)->toBe(50)->toBe(ListPagination::PER_PAGE_OPTIONS[5]);
});

it('D-286: aturan validasi per_page nullable + integer, kunci lain ikut nama yang diberikan', function () {
    expect(ListPagination::rules())->toBe(['per_page' => ['nullable', 'integer']])
        ->and(ListPagination::rules('assistants_per_page'))->toBe(['assistants_per_page' => ['nullable', 'integer']]);
});

it('D-286: perPage() memakai nilai yang ada di pilihan, selain itu bawaan tanpa galat', function (mixed $value, int $expected) {
    expect(ListPagination::perPage(['per_page' => $value]))->toBe($expected);
})->with([
    'bawaan 10' => [10, 10],
    '20' => [20, 20],
    '25' => [25, 25],
    '30' => [30, 30],
    '40' => [40, 40],
    '50 (maksimum)' => [50, 50],
    'string dari URL' => ['25', 25],
    'di luar pilihan (3)' => [3, 10],
    'di luar pilihan (51)' => [51, 10],
    'nol' => [0, 10],
    'negatif' => [-5, 10],
    'sangat besar' => [99999, 10],
    'null' => [null, 10],
]);

it('D-286: perPage() tanpa kunci memakai bawaan, dan kunci lain dibaca sendiri (halaman multi-daftar)', function () {
    expect(ListPagination::perPage([]))->toBe(ListPagination::PER_PAGE)
        ->and(ListPagination::perPage(['per_page' => 50], 'assistants_per_page'))->toBe(ListPagination::PER_PAGE)
        ->and(ListPagination::perPage(['assistants_per_page' => 40], 'assistants_per_page'))->toBe(40);
});
