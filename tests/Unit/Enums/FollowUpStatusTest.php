<?php

use App\Enums\FollowUpStatus;
use Tests\TestCase;

uses(TestCase::class);

it('memiliki nilai sesuai glossary §5.4', function () {
    expect(array_map(fn (FollowUpStatus $case) => $case->value, FollowUpStatus::cases()))
        ->toEqualCanonicalizing([
            'scheduled',
            'completed',
            'cancelled',
        ]);
});

it('menampilkan label UI sesuai glossary §5.4', function (FollowUpStatus $case, string $label) {
    expect($case->label())->toBe($label);
})->with([
    [FollowUpStatus::Scheduled, 'Terjadwal'],
    [FollowUpStatus::Completed, 'Selesai'],
    [FollowUpStatus::Cancelled, 'Dibatalkan'],
]);
