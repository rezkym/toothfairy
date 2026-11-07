<?php

use App\Enums\ChangeRequestStatus;
use Tests\TestCase;

uses(TestCase::class);

it('memiliki nilai sesuai glossary §5.4', function () {
    expect(array_map(fn (ChangeRequestStatus $case) => $case->value, ChangeRequestStatus::cases()))
        ->toEqualCanonicalizing([
            'pending',
            'approved',
            'rejected',
            'conflict',
        ]);
});

it('menampilkan label UI sesuai glossary §5.4', function (ChangeRequestStatus $case, string $label) {
    expect($case->label())->toBe($label);
})->with([
    [ChangeRequestStatus::Pending, 'Menunggu'],
    [ChangeRequestStatus::Approved, 'Disetujui'],
    [ChangeRequestStatus::Rejected, 'Ditolak'],
    [ChangeRequestStatus::Conflict, 'Konflik'],
]);
