<?php

use App\Enums\ToothSurface;
use Tests\TestCase;

uses(TestCase::class);

it('memiliki nilai sesuai domains/07-odontogram/spec.md §6.3', function () {
    expect(array_map(fn (ToothSurface $case) => $case->value, ToothSurface::cases()))
        ->toEqualCanonicalizing([
            'mesial',
            'distal',
            'occlusal',
            'buccal',
            'lingual',
        ]);
});

it('menampilkan label UI sesuai domains/07-odontogram/spec.md §6.3', function (ToothSurface $case, string $label) {
    expect($case->label())->toBe($label);
})->with([
    [ToothSurface::Mesial, 'Mesial'],
    [ToothSurface::Distal, 'Distal'],
    [ToothSurface::Occlusal, 'Oklusal/Insisal'],
    [ToothSurface::Buccal, 'Bukal/Labial'],
    [ToothSurface::Lingual, 'Lingual/Palatal'],
]);
