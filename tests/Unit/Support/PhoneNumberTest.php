<?php

use App\Support\PhoneNumber;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

it('AUTH-03/TC-07: menormalisasi variasi nomor HP sesuai domains/01-auth-account/spec.md §6', function (string $phone, string $expected) {
    expect(PhoneNumber::normalize($phone))->toBe($expected);
})->with([
    'format tersimpan' => ['6281234567890', '6281234567890'],
    'awalan +62' => ['+6281234567890', '6281234567890'],
    'awalan 0' => ['081234567890', '6281234567890'],
    'awalan 8' => ['81234567890', '6281234567890'],
    'spasi' => [' 0812 3456 7890 ', '6281234567890'],
    'tanda hubung' => ['0812-3456-7890', '6281234567890'],
    'kurung buka' => ['(081234567890', '6281234567890'],
    'kurung tutup' => ['0812)34567890', '6281234567890'],
    'gabungan pemisah' => ['(+62) 812-3456-7890', '6281234567890'],
    'batas bawah 8 digit setelah 62' => ['6281234567', '6281234567'],
    'batas atas 13 digit setelah 62' => ['628123456789012', '628123456789012'],
    'batas bawah awalan 0' => ['081234567', '6281234567'],
    'batas atas awalan 8' => ['8123456789012', '628123456789012'],
    'digit setelah 62 mengikuti regex DL-14' => ['6212345678', '6212345678'],
]);

it('AUTH-03/TC-07/D-49: menolak nomor tidak valid dengan pesan field phone', function (string $phone) {
    try {
        PhoneNumber::normalize($phone);
        $this->fail('ValidationException tidak dilempar.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe([
            'phone' => ['Nomor HP tidak valid. Contoh: 0812 3456 7890.'],
        ]);
    }
})->with([
    'kosong' => [''],
    'hanya pemisah' => [' ()- '],
    'hanya awalan' => ['62'],
    'kurang dari 8 digit setelah 62' => ['628123456'],
    'lebih dari 13 digit setelah 62' => ['6281234567890123'],
    'terlalu pendek setelah normalisasi' => ['08123456'],
    'terlalu panjang setelah normalisasi' => ['81234567890123'],
    'kode negara lain' => ['+6581234567890'],
    'awalan tidak dikenal' => ['71234567890'],
    'huruf' => ['0812abc67890'],
    'titik' => ['0812.3456.7890'],
    'garis miring' => ['0812/3456/7890'],
    'tanda tambah ganda' => ['++6281234567890'],
    'tanda tambah di tengah' => ['62812+34567890'],
    'digit non-ASCII' => ['62٨١٢٣٤٥٦٧٨٩٠'],
    'baris baru di akhir' => ["6281234567890\n"],
    'tab' => ["0812\t34567890"],
]);

it('D-202, design/05-ux-writing.md §15.3: mask menyamarkan nomor ternormalisasi menjadi 4 digit awal bentuk lokal + •••• + 4 digit akhir', function (string $normalized, string $expected) {
    expect(PhoneNumber::mask($normalized))->toBe($expected);
})->with([
    'nomor 12 digit' => ['6281234567890', '0812••••7890'],
    'batas bawah 8 digit setelah 62' => ['6281234567', '0812••••4567'],
    'batas atas 13 digit setelah 62' => ['628123456789012', '0812••••9012'],
]);

it('PK-21, D-480: normalizeOptional mengubah null, kosong, dan hanya spasi menjadi null serta menormalkan nomor sah', function (?string $phone, ?string $expected) {
    expect(PhoneNumber::normalizeOptional($phone))->toBe($expected);
})->with([
    'null' => [null, null],
    'kosong' => ['', null],
    'hanya spasi' => ['   ', null],
    'nomor sah awalan 0' => ['0812 3456 7890', '6281234567890'],
    'nomor sah awalan +62' => ['+62 812-3456-7890', '6281234567890'],
]);

it('PK-21, D-480: normalizeOptional menolak nomor tidak sah dengan pesan field phone', function (string $phone) {
    try {
        PhoneNumber::normalizeOptional($phone);
        $this->fail('ValidationException tidak dilempar.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe(['phone' => ['Nomor HP tidak valid. Contoh: 0812 3456 7890.']]);
    }
})->with(['huruf' => ['abc'], 'terlalu pendek' => ['0812']]);
