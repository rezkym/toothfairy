<?php

use App\Enums\Gender;
use Tests\TestCase;

uses(TestCase::class);

it('memiliki nilai sesuai domains/01-auth-account/spec.md §6', function () {
    expect(array_map(fn (Gender $case) => $case->value, Gender::cases()))
        ->toEqualCanonicalizing([
            'male',
            'female',
        ]);
});

it('menampilkan label UI sesuai domains/01-auth-account/spec.md §6', function (Gender $case, string $label) {
    expect($case->label())->toBe($label);
})->with([
    [Gender::Male, 'Laki-laki'],
    [Gender::Female, 'Perempuan'],
]);
