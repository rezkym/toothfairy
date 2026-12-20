<?php

use App\Enums\WhatsappConnectionState;
use App\Integrations\WhatsappServiceStatus;
use App\Models\Branch;
use App\Support\WhatsappNotificationSender;

/*
| PK-44.8, domains/09-notifications/spec.md §4.7 butir 1–3 (D-481), domains/12-whatsapp-service/spec.md §4.10 dan
| domains/09-notifications/tests.md §3.2 "Pengirim": nomor cabang pendaftaran, nomor utama bila cabang belum diatur,
| cabang terputus tetap mengantre di nomor cabangnya.
*/

/** @return array<string, WhatsappServiceStatus> */
function senderSessions(array $states): array
{
    return array_map(fn (WhatsappConnectionState $state): WhatsappServiceStatus => new WhatsappServiceStatus($state, null), $states);
}

it('D-481: cabang tanpa sesi di layanan memakai nomor utama', function () {
    $branch = Branch::factory()->create();

    $sender = app(WhatsappNotificationSender::class)->for($branch, senderSessions(['main' => WhatsappConnectionState::Connected]));

    expect($sender)->toBe('main');
});

it('D-481: cabang dengan sesi tersambung memakai branch:<id>', function () {
    $branch = Branch::factory()->create();

    $sender = app(WhatsappNotificationSender::class)->for($branch, senderSessions([
        'main' => WhatsappConnectionState::Connected, 'branch:'.$branch->id => WhatsappConnectionState::Connected,
    ]));

    expect($sender)->toBe('branch:'.$branch->id);
});

it('spec.md §4.7 butir 3: cabang terputus atau perlu scan QR tetap memakai branch:<id>, tidak pindah ke nomor utama', function (WhatsappConnectionState $state) {
    $branch = Branch::factory()->create();

    $sender = app(WhatsappNotificationSender::class)->for($branch, senderSessions([
        'main' => WhatsappConnectionState::Connected, 'branch:'.$branch->id => $state,
    ]));

    expect($sender)->toBe('branch:'.$branch->id);
})->with([
    'terputus' => [WhatsappConnectionState::Disconnected],
    'perlu scan QR' => [WhatsappConnectionState::NeedsPairing],
]);

it('D-481: sesi cabang lain ada tetapi cabang ini tidak → nomor utama', function () {
    $branch = Branch::factory()->create();
    $otherBranch = Branch::factory()->create();

    $sender = app(WhatsappNotificationSender::class)->for($branch, senderSessions([
        'main' => WhatsappConnectionState::Connected, 'branch:'.$otherBranch->id => WhatsappConnectionState::Connected,
    ]));

    expect($sender)->toBe('main');
});
