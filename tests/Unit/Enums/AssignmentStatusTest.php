<?php

use App\Enums\AssignmentStatus;
use Tests\TestCase;

uses(TestCase::class);

it('memiliki nilai sesuai domains/02-access-organization/spec.md §6.4', function () {
    expect(array_map(fn (AssignmentStatus $case) => $case->value, AssignmentStatus::cases()))
        ->toEqualCanonicalizing([
            'pending_configuration',
            'active',
            'revoked',
        ]);
});

it('menampilkan label UI sesuai domains/02-access-organization/spec.md §6.4', function (AssignmentStatus $case, string $label) {
    expect($case->label())->toBe($label);
})->with([
    [AssignmentStatus::PendingConfiguration, 'Perlu Konfigurasi'],
    [AssignmentStatus::Active, 'Aktif'],
    [AssignmentStatus::Revoked, 'Dicabut'],
]);
