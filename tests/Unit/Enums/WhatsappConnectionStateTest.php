<?php

use App\Enums\WhatsappConnectionState;
use Tests\TestCase;

uses(TestCase::class);

it('memiliki nilai sesuai domains/12-whatsapp-service/spec.md §6 (D-36)', function () {
    expect(array_map(fn (WhatsappConnectionState $case) => $case->value, WhatsappConnectionState::cases()))
        ->toEqualCanonicalizing([
            'connected',
            'disconnected',
            'needs_pairing',
        ]);
});

it('menampilkan label UI sesuai domains/12-whatsapp-service/spec.md §6 (D-36)', function (WhatsappConnectionState $case, string $label) {
    expect($case->label())->toBe($label);
})->with([
    [WhatsappConnectionState::Connected, 'Tersambung'],
    [WhatsappConnectionState::Disconnected, 'Terputus'],
    [WhatsappConnectionState::NeedsPairing, 'Perlu scan QR'],
]);
