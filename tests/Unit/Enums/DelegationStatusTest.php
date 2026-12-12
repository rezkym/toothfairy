<?php

use App\Enums\DelegationStatus;
use Tests\TestCase;

uses(TestCase::class);

it('memiliki nilai sesuai domains/06-clinical-records/spec.md §6', function () {
    expect(array_map(fn (DelegationStatus $case) => $case->value, DelegationStatus::cases()))
        ->toEqualCanonicalizing([
            'active',
            'revoked',
        ]);
});

it('menampilkan label UI sesuai domains/06-clinical-records/spec.md §6', function (DelegationStatus $case, string $label) {
    expect($case->label())->toBe($label);
})->with([
    [DelegationStatus::Active, 'Aktif'],
    [DelegationStatus::Revoked, 'Dicabut'],
]);
