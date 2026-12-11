<?php

use App\Enums\FamilyRelationship;
use Tests\TestCase;

uses(TestCase::class);

it('memiliki nilai sesuai domains/01-auth-account/spec.md §6', function () {
    expect(array_map(fn (FamilyRelationship $case) => $case->value, FamilyRelationship::cases()))
        ->toEqualCanonicalizing([
            'self',
            'child',
            'spouse',
            'parent',
            'other',
        ]);
});

it('menampilkan label UI sesuai domains/01-auth-account/spec.md §6', function (FamilyRelationship $case, string $label) {
    expect($case->label())->toBe($label);
})->with([
    [FamilyRelationship::Self, 'Diri sendiri'],
    [FamilyRelationship::Child, 'Anak'],
    [FamilyRelationship::Spouse, 'Pasangan'],
    [FamilyRelationship::Parent, 'Orang tua'],
    [FamilyRelationship::Other, 'Lainnya'],
]);
