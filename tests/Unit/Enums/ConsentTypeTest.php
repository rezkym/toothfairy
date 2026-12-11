<?php

use App\Enums\ConsentType;
use Tests\TestCase;

uses(TestCase::class);

it('memiliki nilai sesuai domains/11-admin-settings/spec.md §6', function () {
    expect(array_map(fn (ConsentType $case) => $case->value, ConsentType::cases()))
        ->toEqualCanonicalizing([
            'privacy_notice',
        ]);
});

it('menampilkan label UI sesuai domains/11-admin-settings/spec.md §6', function (ConsentType $case, string $label) {
    expect($case->label())->toBe($label);
})->with([
    [ConsentType::PrivacyNotice, 'Pemberitahuan Privasi dan Persetujuan Penggunaan Data Pribadi'],
]);
