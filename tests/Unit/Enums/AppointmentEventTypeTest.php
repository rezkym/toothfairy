<?php

use App\Enums\AppointmentEventType;
use Tests\TestCase;

uses(TestCase::class);

it('memiliki nilai sesuai domains/04-booking/spec.md §6', function () {
    expect(array_map(fn (AppointmentEventType $case) => $case->value, AppointmentEventType::cases()))
        ->toEqualCanonicalizing([
            'status_changed',
            'reordered',
        ]);
});

it('menampilkan label UI sesuai domains/04-booking/spec.md §6', function (AppointmentEventType $case, string $label) {
    expect($case->label())->toBe($label);
})->with([
    [AppointmentEventType::StatusChanged, 'Status berubah'],
    [AppointmentEventType::Reordered, 'Urutan diubah'],
]);
