<?php

use App\Enums\InviteStatus;
use Tests\TestCase;

uses(TestCase::class);

it('memiliki nilai sesuai domains/02-access-organization/spec.md §6.4', function () {
    expect(array_map(fn (InviteStatus $case) => $case->value, InviteStatus::cases()))
        ->toEqualCanonicalizing([
            'pending',
            'accepted',
            'expired',
            'revoked',
        ]);
});

it('menampilkan label UI sesuai domains/02-access-organization/spec.md §6.4', function (InviteStatus $case, string $label) {
    expect($case->label())->toBe($label);
})->with([
    [InviteStatus::Pending, 'Menunggu'],
    [InviteStatus::Accepted, 'Diterima'],
    [InviteStatus::Expired, 'Kedaluwarsa'],
    [InviteStatus::Revoked, 'Dicabut'],
]);
