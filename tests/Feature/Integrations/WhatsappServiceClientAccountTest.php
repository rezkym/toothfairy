<?php

use App\Enums\WhatsappConnectionState;
use App\Integrations\WhatsappServiceClient;
use App\Integrations\WhatsappServiceUnavailable;
use Illuminate\Support\Facades\Http;

/*
| MT-T11.2-02 (OPS-02, D-241 butir 2; D-198, D-800): klien membaca `account` sesi `main` dari `GET /internal/sessions` {connection, account}
| (kontrak MT-T11.2-01). `health()` tetap mengembalikan hanya status koneksi untuk pemakai lama (OTP, OPS-08).
*/
beforeEach(function () {
    config(['services.whatsapp.url' => 'http://whatsapp.test:3001', 'services.whatsapp.secret' => 'f3a1c9d07b5e42a688d0e1f4a9c27b36510de8a47c93b2f6e0d18a5c4b7f9e21']);
    Http::preventStrayRequests();
});

function accountFake(array $body, int $status = 200): void
{
    Http::fake(['http://whatsapp.test:3001/*' => whatsappMainSessionResponse($body, $status)]);
}

it('OPS-02, D-241: status() membaca state dan account {phone, name}', function () {
    accountFake(['connection' => 'connected', 'account' => ['phone' => '6281234567890', 'name' => 'Klinik Edrizal']]);

    $status = app(WhatsappServiceClient::class)->status();

    expect($status->state)->toBe(WhatsappConnectionState::Connected)
        ->and($status->account?->phone)->toBe('6281234567890')
        ->and($status->account?->name)->toBe('Klinik Edrizal');
});

it('D-241: account dengan phone null atau name null tetap akun yang sah', function () {
    accountFake(['connection' => 'connected', 'account' => ['phone' => null, 'name' => null]]);

    $account = app(WhatsappServiceClient::class)->status()->account;

    expect($account)->not->toBeNull()->and($account->phone)->toBeNull()->and($account->name)->toBeNull();
});

it('D-198: jawaban lama tanpa account, atau account null, diterima sebagai tanpa akun', function (array $body) {
    accountFake($body);

    $status = app(WhatsappServiceClient::class)->status();

    expect($status->state)->toBe(WhatsappConnectionState::Disconnected)->and($status->account)->toBeNull();
})->with([
    'tanpa key account' => [['connection' => 'disconnected']],
    'account null' => [['connection' => 'disconnected', 'account' => null]],
]);

it('D-241: account berbentuk tak valid diperlakukan sebagai tanpa akun, tanpa exception', function (mixed $account) {
    accountFake(['connection' => 'connected', 'account' => $account]);

    $status = app(WhatsappServiceClient::class)->status();

    expect($status->state)->toBe(WhatsappConnectionState::Connected)->and($status->account)->toBeNull();
})->with([
    'string' => ['bukan objek'],
    'daftar kosong' => [[]],
    'phone bukan string' => [['phone' => 6281234567890, 'name' => null]],
    'phone bukan nomor 62' => [['phone' => '081234567890', 'name' => null]],
    'name bukan string' => [['phone' => '6281234567890', 'name' => ['x']]],
    'tanpa key name' => [['phone' => '6281234567890']],
]);

it('D-198: health() tetap mengembalikan hanya state (pemakai OTP tidak berubah), dengan atau tanpa account', function (array $body) {
    accountFake($body);

    expect(app(WhatsappServiceClient::class)->health())->toBe(WhatsappConnectionState::Connected);
})->with([
    'dengan account' => [['connection' => 'connected', 'account' => ['phone' => '6281234567890', 'name' => 'Klinik']]],
    'account rusak' => [['connection' => 'connected', 'account' => 123]],
    'jawaban lama' => [['connection' => 'connected']],
]);

it('D-198: status() tetap melempar WhatsappServiceUnavailable untuk jawaban tidak dikenal atau 401', function (int $status, array $body, string $code) {
    accountFake($body, $status);

    try {
        app(WhatsappServiceClient::class)->status();
        $thrown = 'tidak_melempar';
    } catch (WhatsappServiceUnavailable $e) {
        $thrown = $e->errorCode;
    }

    expect($thrown)->toBe($code);
})->with([
    'state aneh' => [200, ['connection' => 'aneh'], 'unexpected_response'],
    'tanpa connection' => [200, ['account' => null], 'unexpected_response'],
    '401' => [401, ['error_code' => 'invalid_signature'], 'invalid_signature'],
]);
