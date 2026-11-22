<?php

use App\Support\ListSearch;
use Tests\TestCase;

uses(TestCase::class);

// Sumber: D-255 (pencarian daftar "mengandung kata cari"; `%`, `_`, `\` pada kata cari dicari apa adanya) dan T12.7c: satu pembuat pola.
it('D-255: pola LIKE mengapit kata cari dengan % di kedua sisi', function () {
    expect(ListSearch::pattern('Sari'))->toBe('%Sari%');
});

it('D-255: tanda % _ \ pada kata cari menjadi teks biasa (diberi awalan backslash)', function (string $keyword, string $expected) {
    expect(ListSearch::pattern($keyword))->toBe($expected);
})->with([
    'persen' => ['50%', '%50\\%%'],
    'garis bawah' => ['a_b', '%a\\_b%'],
    'backslash' => ['a\\b', '%a\\\\b%'],
    'campuran' => ['%_\\', '%\\%\\_\\\\%'],
    'spasi dan huruf besar tidak diubah' => ['Budi Santoso', '%Budi Santoso%'],
]);
