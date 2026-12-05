<?php

use App\Enums\DelegationStatus;
use Tests\TestCase;

uses(TestCase::class);

it('memiliki nilai sesuai glossary §5.4', function () {
    expect(array_map(fn (DelegationStatus $case) => $case->value, DelegationStatus::cases()))
        ->toEqualCanonicalizing([
            'active',
            'revoked',
        ]);
});

it('menampilkan label UI sesuai glossary §5.4', function (DelegationStatus $case, string $label) {
    expect($case->label())->toBe($label);
})->with([
    [DelegationStatus::Active, 'Aktif'],
    [DelegationStatus::Revoked, 'Dicabut'],
]);
