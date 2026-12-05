<?php

use App\Enums\ConsentType;
use Tests\TestCase;

uses(TestCase::class);

it('memiliki nilai sesuai glossary §5.4', function () {
    expect(array_map(fn (ConsentType $case) => $case->value, ConsentType::cases()))
        ->toEqualCanonicalizing([
            'privacy_notice',
        ]);
});

it('menampilkan label UI sesuai glossary §5.4', function (ConsentType $case, string $label) {
    expect($case->label())->toBe($label);
})->with([
    [ConsentType::PrivacyNotice, 'Pemberitahuan Privasi dan Persetujuan Penggunaan Data Pribadi'],
]);
