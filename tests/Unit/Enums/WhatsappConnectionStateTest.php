<?php

use App\Enums\WhatsappConnectionState;
use Tests\TestCase;

uses(TestCase::class);

it('memiliki nilai sesuai glossary §5.4 (D-36)', function () {
    expect(array_map(fn (WhatsappConnectionState $case) => $case->value, WhatsappConnectionState::cases()))
        ->toEqualCanonicalizing([
            'connected',
            'disconnected',
            'needs_pairing',
        ]);
});

it('menampilkan label UI sesuai glossary §5.4 (D-36)', function (WhatsappConnectionState $case, string $label) {
    expect($case->label())->toBe($label);
})->with([
    [WhatsappConnectionState::Connected, 'Terhubung'],
    [WhatsappConnectionState::Disconnected, 'Terputus'],
    [WhatsappConnectionState::NeedsPairing, 'Perlu pairing'],
]);
