<?php

use App\Enums\OtpStatus;
use Tests\TestCase;

uses(TestCase::class);

it('memiliki nilai sesuai glossary §5.4', function () {
    expect(array_map(fn (OtpStatus $case) => $case->value, OtpStatus::cases()))
        ->toEqualCanonicalizing([
            'pending',
            'verified',
            'used',
            'expired',
            'locked',
        ]);
});

it('menampilkan label UI sesuai glossary §5.4', function (OtpStatus $case, string $label) {
    expect($case->label())->toBe($label);
})->with([
    [OtpStatus::Pending, 'Menunggu'],
    [OtpStatus::Verified, 'Terverifikasi'],
    [OtpStatus::Used, 'Terpakai'],
    [OtpStatus::Expired, 'Kedaluwarsa'],
    [OtpStatus::Locked, 'Terkunci'],
]);
