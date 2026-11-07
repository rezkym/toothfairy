<?php

use App\Support\FdiTooth;

it('ODONTO-01/TC-48: menyediakan tepat 32 nomor gigi permanen FDI', function () {
    expect(FdiTooth::permanentNumbers())->toBe([
        11, 12, 13, 14, 15, 16, 17, 18,
        21, 22, 23, 24, 25, 26, 27, 28,
        31, 32, 33, 34, 35, 36, 37, 38,
        41, 42, 43, 44, 45, 46, 47, 48,
    ])->toHaveCount(32);
});

it('ODONTO-01/TC-48: menyediakan tepat 20 nomor gigi susu FDI', function () {
    expect(FdiTooth::primaryNumbers())->toBe([
        51, 52, 53, 54, 55,
        61, 62, 63, 64, 65,
        71, 72, 73, 74, 75,
        81, 82, 83, 84, 85,
    ])->toHaveCount(20);
});

it('ODONTO-01/TC-48: menerima setiap nomor gigi permanen dan susu yang sah', function (int $number) {
    expect(FdiTooth::isValid($number))->toBeTrue();
})->with(array_merge(
    range(11, 18), range(21, 28), range(31, 38), range(41, 48),
    range(51, 55), range(61, 65), range(71, 75), range(81, 85),
));

it('ODONTO-01/TC-48: menolak nomor di luar rentang FDI', function (int $number) {
    expect(FdiTooth::isValid($number))->toBeFalse();
})->with([
    PHP_INT_MIN, -1, 0, 1, 10, 19, 20, 29, 30, 39, 40, 49, 50,
    56, 57, 58, 59, 60, 66, 67, 68, 69, 70, 76, 77, 78, 79, 80,
    86, 87, 88, 89, 90, 99, 100, 255, 256, PHP_INT_MAX,
]);
