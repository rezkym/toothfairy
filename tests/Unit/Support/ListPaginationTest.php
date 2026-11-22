<?php

use App\Support\ListPagination;
use Tests\TestCase;

uses(TestCase::class);

// Sumber: D-213 butir g dan design/04 §7.1 ("1–20 dari 32"): daftar berpaginasi memuat 20 baris per halaman; D-255 memakai
// satu nilai untuk semua halaman daftar.
it('D-255: jumlah baris per halaman daftar adalah 20, satu nilai untuk semua halaman', function () {
    expect(ListPagination::PER_PAGE)->toBe(20);
});
