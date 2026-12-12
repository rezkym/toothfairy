<?php

use App\Enums\FollowUpStatus;
use Tests\TestCase;

uses(TestCase::class);

it('memiliki nilai sesuai domains/06-clinical-records/spec.md §6', function () {
    expect(array_map(fn (FollowUpStatus $case) => $case->value, FollowUpStatus::cases()))
        ->toEqualCanonicalizing([
            'scheduled',
            'completed',
            'cancelled',
        ]);
});

it('menampilkan label UI sesuai domains/06-clinical-records/spec.md §6', function (FollowUpStatus $case, string $label) {
    expect($case->label())->toBe($label);
})->with([
    [FollowUpStatus::Scheduled, 'Terjadwal'],
    [FollowUpStatus::Completed, 'Selesai'],
    [FollowUpStatus::Cancelled, 'Dibatalkan'],
]);
