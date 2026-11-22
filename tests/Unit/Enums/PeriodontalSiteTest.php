<?php

use App\Enums\Dentition;
use App\Enums\PeriodontalSite;

it('D-253: urutan dan label enam situs probing ditentukan oleh rahang', function () {
    $sites = PeriodontalSite::cases();

    expect(array_column($sites, 'value'))->toBe([
        'disto_buccal', 'mid_buccal', 'mesio_buccal', 'disto_lingual', 'mid_lingual', 'mesio_lingual',
    ])->and(array_map(fn (PeriodontalSite $site): string => $site->label(upperJaw: true), $sites))->toBe([
        'Distobukal', 'Bukal', 'Mesiobukal', 'Distopalatal', 'Palatal', 'Mesiopalatal',
    ])->and(array_map(fn (PeriodontalSite $site): string => $site->label(upperJaw: false), $sites))->toBe([
        'Distobukal', 'Bukal', 'Mesiobukal', 'Distolingual', 'Lingual', 'Mesiolingual',
    ]);
});

it('D-253: enum jenis gigi memakai nilai penyimpanan dan label yang disetujui', function () {
    $labels = [];
    foreach (Dentition::cases() as $dentition) {
        $labels[$dentition->value] = $dentition->label();
    }

    expect($labels)->toEqual(['permanent' => 'Permanen', 'primary' => 'Susu', 'mixed' => 'Campuran']);
});
