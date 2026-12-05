<?php

use App\Enums\AdditionalToothSurface;

it('D-253: enum permukaan tambahan memuat akar, dua servikal dan dua kelas 4', function () {
    expect(array_column(AdditionalToothSurface::cases(), 'value'))->toBe([
        'root', 'cervical_buccal', 'cervical_lingual', 'class_four_mesial', 'class_four_distal',
    ]);
});

it('D-253: kelas 4 berlaku hanya untuk insisivus dan kaninus permanen maupun susu', function (int $number, bool $isAnterior) {
    expect(AdditionalToothSurface::ClassFourMesial->appliesTo($number))->toBe($isAnterior)
        ->and(AdditionalToothSurface::ClassFourDistal->appliesTo($number))->toBe($isAnterior)
        ->and(AdditionalToothSurface::Root->appliesTo($number))->toBeTrue()
        ->and(AdditionalToothSurface::CervicalBuccal->appliesTo($number))->toBeTrue()
        ->and(AdditionalToothSurface::CervicalLingual->appliesTo($number))->toBeTrue();
})->with([[13, true], [14, false], [63, true], [64, false]]);
