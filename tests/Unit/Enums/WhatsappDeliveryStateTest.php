<?php

use App\Enums\WhatsappDeliveryState;
use Tests\TestCase;

uses(TestCase::class);

it('memiliki nilai sesuai domains/12-whatsapp-service/spec.md §6 (D-20)', function () {
    expect(array_map(fn (WhatsappDeliveryState $case) => $case->value, WhatsappDeliveryState::cases()))
        ->toEqualCanonicalizing([
            'queued',
            'attempted',
            'accepted_by_client',
            'failed',
            'connection_disconnected',
        ]);
});

it('menampilkan label UI sesuai domains/12-whatsapp-service/spec.md §6 (D-20)', function (WhatsappDeliveryState $case, string $label) {
    expect($case->label())->toBe($label);
})->with([
    [WhatsappDeliveryState::Queued, 'Dalam antrean'],
    [WhatsappDeliveryState::Attempted, 'Sedang dikirim'],
    [WhatsappDeliveryState::AcceptedByClient, 'Diterima layanan WhatsApp'],
    [WhatsappDeliveryState::Failed, 'Gagal'],
    [WhatsappDeliveryState::ConnectionDisconnected, 'WhatsApp terputus'],
]);
