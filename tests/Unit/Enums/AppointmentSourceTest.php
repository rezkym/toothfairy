<?php

use App\Enums\AppointmentSource;
use Tests\TestCase;

uses(TestCase::class);

it('memiliki nilai sesuai domains/04-booking/spec.md §6', function () {
    expect(array_map(fn (AppointmentSource $case) => $case->value, AppointmentSource::cases()))
        ->toEqualCanonicalizing([
            'online',
            'offline',
        ]);
});

it('menampilkan label UI sesuai domains/04-booking/spec.md §6', function (AppointmentSource $case, string $label) {
    expect($case->label())->toBe($label);
})->with([
    [AppointmentSource::Online, 'Online'],
    [AppointmentSource::Offline, 'Langsung (petugas)'],
]);
