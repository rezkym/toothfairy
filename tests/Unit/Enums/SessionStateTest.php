<?php

use App\Enums\SessionState;
use Tests\TestCase;

uses(TestCase::class);

it('memiliki nilai sesuai domains/03-schedule-sessions/spec.md §6', function () {
    expect(array_map(fn (SessionState $case) => $case->value, SessionState::cases()))
        ->toEqualCanonicalizing([
            'open',
            'closed',
            'cancelled',
        ]);
});

it('menampilkan label UI sesuai domains/03-schedule-sessions/spec.md §6', function (SessionState $case, string $label) {
    expect($case->label())->toBe($label);
})->with([
    [SessionState::Open, 'Dibuka'],
    [SessionState::Closed, 'Ditutup'],
    [SessionState::Cancelled, 'Dibatalkan'],
]);
