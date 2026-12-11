<?php

use App\Enums\AccountStatus;
use Tests\TestCase;

uses(TestCase::class);

it('memiliki nilai sesuai domains/01-auth-account/spec.md §6', function () {
    expect(array_map(fn (AccountStatus $case) => $case->value, AccountStatus::cases()))
        ->toEqualCanonicalizing([
            'active',
            'inactive',
        ]);
});

it('menampilkan label UI sesuai domains/01-auth-account/spec.md §6', function (AccountStatus $case, string $label) {
    expect($case->label())->toBe($label);
})->with([
    [AccountStatus::Active, 'Aktif'],
    [AccountStatus::Inactive, 'Nonaktif'],
]);
