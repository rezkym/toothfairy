<?php

use App\Enums\WhatsappConnectionState;
use App\Enums\WhatsappDeliveryState;
use App\Integrations\WhatsappServiceClient;
use App\Integrations\WhatsappServiceUnavailable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/*
| Harapan dari domains/12-whatsapp-service/backend.md §1 (tabel endpoint), 04-security-privacy.md §Service WhatsApp: tanda tangan HMAC (rumus signature) dan domains/12-whatsapp-service/backend.md §7 (tabel status/error_code D-196)
| dan keputusan D-198. Signature dihitung ulang di test dari rumus 04-security-privacy.md §Service WhatsApp: tanda tangan HMAC atas byte body yang benar-benar
| terkirim, bukan dari kode klien.
*/

const WA_URL = 'http://whatsapp.test:3001';
const WA_SECRET = 'f3a1c9d07b5e42a688d0e1f4a9c27b36510de8a47c93b2f6e0d18a5c4b7f9e21';
const WA_REQUEST_ID = '0b7e3f52-6c1d-4a8e-9f21-3d5c8e7a1b40';
const WA_PHONE = '6281234567890';
const WA_OTP = '482913';
const WA_MESSAGE = 'Kode pemulihan akun: 482913. Berlaku 5 menit.';

beforeEach(function () {
    config([
        'services.whatsapp.url' => WA_URL,
        'services.whatsapp.secret' => WA_SECRET,
    ]);
    $this->frozenTimestamp = Carbon::parse('2026-11-13 10:00:00', 'UTC')->getTimestamp();
    $this->travelTo(Carbon::createFromTimestampUTC($this->frozenTimestamp));
    Http::preventStrayRequests();
});

function waClient(): WhatsappServiceClient
{
    return app(WhatsappServiceClient::class);
}

function waSend(): mixed
{
    return waClient()->sendOtp(WA_REQUEST_ID, WA_PHONE, WA_MESSAGE);
}

/** @param string|array{0: int, 1: mixed} $spec 'gagal_koneksi' atau [status, body] */
function waFake(string|array $spec): void
{
    Http::fake([WA_URL.'/*' => $spec === 'gagal_koneksi' ? Http::failedConnection() : Http::response($spec[1], $spec[0])]);
}

/** @return string errorCode exception, atau 'tidak_melempar' bila tidak ada exception. */
function waUnavailableCode(Closure $call): string
{
    try {
        $call();
    } catch (WhatsappServiceUnavailable $e) {
        return $e->errorCode;
    }

    return 'tidak_melempar';
}

function waExpectedSignature(string $timestamp, string $rawBody): string
{
    return hash_hmac('sha256', $timestamp.'.'.$rawBody, WA_SECRET);
}

it('OPS-01, 04-security-privacy.md §Service WhatsApp: tanda tangan HMAC: send-otp menandatangani byte body yang persis terkirim (X-Timestamp + X-Signature)', function () {
    Http::fake([WA_URL.'/*' => Http::response(['request_id' => WA_REQUEST_ID, 'state' => 'accepted_by_client'])]);

    waSend();

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) {
        $rawBody = $request->body();

        return $request->method() === 'POST'
            && $request->url() === WA_URL.'/internal/messages/send-otp'
            && $request->header('X-Timestamp') === [(string) $this->frozenTimestamp]
            && $request->header('X-Signature') === [waExpectedSignature((string) $this->frozenTimestamp, $rawBody)]
            && $request->header('Content-Type') === ['application/json']
            && $request->header('Accept') === ['application/json']
            && json_decode($rawBody, true) === [
                'request_id' => WA_REQUEST_ID,
                'phone' => WA_PHONE,
                'message' => WA_MESSAGE,
            ];
    });
});

it('OPS-01, D-196: GET health dan pairing-qr ditandatangani atas timestamp + "." (body kosong)', function () {
    Http::fake([
        WA_URL.'/internal/health' => Http::response(['connection' => 'connected']),
        WA_URL.'/internal/pairing-qr' => Http::response(['qr' => null]),
    ]);

    waClient()->health();
    waClient()->pairingQr();

    Http::assertSentCount(2);

    foreach (['/internal/health', '/internal/pairing-qr'] as $path) {
        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && $request->url() === WA_URL.$path
            && $request->body() === ''
            && $request->header('X-Timestamp') === [(string) $this->frozenTimestamp]
            && $request->header('X-Signature') === [hash_hmac('sha256', $this->frozenTimestamp.'.', WA_SECRET)]);
    }
});

it('OPS-01, D-198: URL dan secret dibaca dari config, garis miring akhir URL tidak menggandakan path', function () {
    config(['services.whatsapp.url' => 'http://lain.test:4000/']);
    Http::fake(['http://lain.test:4000/*' => Http::response(['connection' => 'connected'])]);

    waClient()->health();

    Http::assertSent(fn (Request $request) => $request->url() === 'http://lain.test:4000/internal/health');
});

it('D-198: nilai timeout config sesuai keputusan (connect 2, kirim 25, status 5 detik) dan bukan dari env', function () {
    expect(config('services.whatsapp.connect_timeout'))->toBe(2)
        ->and(config('services.whatsapp.send_timeout'))->toBe(25)
        ->and(config('services.whatsapp.status_timeout'))->toBe(5);
});

it('OPS-01, domains/12-whatsapp-service/backend.md §7 D-196: respons send-otp dipetakan ke state, errorCode, dan retryable; tanpa retry otomatis', function (
    int $status,
    array $body,
    WhatsappDeliveryState $state,
    ?string $errorCode,
    bool $retryable,
) {
    Http::fake([WA_URL.'/*' => Http::response($body, $status)]);

    $result = waSend();

    expect($result->state)->toBe($state)
        ->and($result->errorCode)->toBe($errorCode)
        ->and($result->retryable)->toBe($retryable);
    Http::assertSentCount(1);
})->with([
    'sukses' => [200, ['request_id' => WA_REQUEST_ID, 'state' => 'accepted_by_client'], WhatsappDeliveryState::AcceptedByClient, null, false],
    'disconnected (sementara)' => [503, ['request_id' => WA_REQUEST_ID, 'state' => 'connection_disconnected', 'error_code' => 'disconnected'], WhatsappDeliveryState::ConnectionDisconnected, 'disconnected', true],
    'needs_pairing (bukan sementara)' => [503, ['request_id' => WA_REQUEST_ID, 'state' => 'connection_disconnected', 'error_code' => 'needs_pairing'], WhatsappDeliveryState::ConnectionDisconnected, 'needs_pairing', false],
    'send_failed (sementara)' => [502, ['request_id' => WA_REQUEST_ID, 'state' => 'failed', 'error_code' => 'send_failed'], WhatsappDeliveryState::Failed, 'send_failed', true],
    'send_timeout (sementara)' => [504, ['request_id' => WA_REQUEST_ID, 'state' => 'failed', 'error_code' => 'send_timeout'], WhatsappDeliveryState::Failed, 'send_timeout', true],
    'invalid_phone' => [422, ['request_id' => WA_REQUEST_ID, 'state' => 'failed', 'error_code' => 'invalid_phone'], WhatsappDeliveryState::Failed, 'invalid_phone', false],
    'invalid_request_id (tanpa request_id)' => [422, ['state' => 'failed', 'error_code' => 'invalid_request_id'], WhatsappDeliveryState::Failed, 'invalid_request_id', false],
    'invalid_message' => [422, ['request_id' => WA_REQUEST_ID, 'state' => 'failed', 'error_code' => 'invalid_message'], WhatsappDeliveryState::Failed, 'invalid_message', false],
    'invalid_json' => [400, ['state' => 'failed', 'error_code' => 'invalid_json'], WhatsappDeliveryState::Failed, 'invalid_json', false],
    'payload_too_large' => [413, ['state' => 'failed', 'error_code' => 'payload_too_large'], WhatsappDeliveryState::Failed, 'payload_too_large', false],
    'internal_error (D-198: tidak retry)' => [500, ['state' => 'failed', 'error_code' => 'internal_error'], WhatsappDeliveryState::Failed, 'internal_error', false],
    'kode baru yang bentuknya valid' => [500, ['state' => 'failed', 'error_code' => 'kode_baru_service'], WhatsappDeliveryState::Failed, 'kode_baru_service', false],
]);

it('OPS-01, A6, D-198: jawaban yang tidak dipahami atau masalah integrasi melempar WhatsappServiceUnavailable berkode', function (
    string|array $fake,
    string $expectedCode,
) {
    waFake($fake);

    expect(waUnavailableCode(fn () => waSend()))->toBe($expectedCode);
})->with([
    'gagal koneksi atau timeout jaringan' => ['gagal_koneksi', 'connection_failed'],
    '401 invalid_signature (secret beda)' => [[401, ['error_code' => 'invalid_signature']], 'invalid_signature'],
    '404 not_found' => [[404, ['error_code' => 'not_found']], 'unexpected_response'],
    '405 method_not_allowed' => [[405, ['error_code' => 'method_not_allowed']], 'unexpected_response'],
    '200 bukan JSON' => [[200, 'bukan json'], 'unexpected_response'],
    '200 JSON bukan objek' => [[200, '[1,2]'], 'unexpected_response'],
    '200 dengan state selain accepted_by_client' => [[200, ['request_id' => WA_REQUEST_ID, 'state' => 'failed']], 'unexpected_response'],
    '200 tanpa state' => [[200, ['request_id' => WA_REQUEST_ID]], 'unexpected_response'],
    '502 tanpa state' => [[502, ['error_code' => 'send_failed']], 'unexpected_response'],
    '502 state tak dikenal' => [[502, ['state' => 'queued', 'error_code' => 'send_failed']], 'unexpected_response'],
    '502 error_code bukan string' => [[502, ['state' => 'failed', 'error_code' => 12]], 'unexpected_response'],
    '502 error_code berformat tak valid' => [[502, ['state' => 'failed', 'error_code' => 'Bukan Kode!']], 'unexpected_response'],
    '502 error_code lebih dari 50 karakter' => [[502, ['state' => 'failed', 'error_code' => str_repeat('a', 51)]], 'unexpected_response'],
    'status tak dikenal (418)' => [[418, ['state' => 'failed', 'error_code' => 'send_failed']], 'unexpected_response'],
    '502 bukan JSON' => [[502, '<html>Bad Gateway</html>'], 'unexpected_response'],
]);

it('OPS-01, domains/12-whatsapp-service/backend.md §1: health dipetakan ke WhatsappConnectionState', function (string $connection, WhatsappConnectionState $expected) {
    Http::fake([WA_URL.'/internal/health' => Http::response(['connection' => $connection])]);

    expect(waClient()->health())->toBe($expected);
})->with([
    ['connected', WhatsappConnectionState::Connected],
    ['disconnected', WhatsappConnectionState::Disconnected],
    ['needs_pairing', WhatsappConnectionState::NeedsPairing],
]);

it('OPS-01, D-198: health yang gagal atau tidak valid melempar WhatsappServiceUnavailable', function (string|array $fake, string $expectedCode) {
    waFake($fake);

    expect(waUnavailableCode(fn () => waClient()->health()))->toBe($expectedCode);
})->with([
    'gagal koneksi' => ['gagal_koneksi', 'connection_failed'],
    '401' => [[401, ['error_code' => 'invalid_signature']], 'invalid_signature'],
    '500' => [[500, ['state' => 'failed', 'error_code' => 'internal_error']], 'unexpected_response'],
    'nilai connection tak dikenal' => [[200, ['connection' => 'banyak_masalah']], 'unexpected_response'],
    'tanpa connection' => [[200, []], 'unexpected_response'],
]);

it('OPS-04, domains/12-whatsapp-service/backend.md §1: pairing-qr mengembalikan data URL PNG apa adanya atau null', function () {
    $dataUrl = 'data:image/png;base64,iVBORw0KGgo=';

    Http::fake([WA_URL.'/internal/pairing-qr' => Http::sequence()
        ->push(['qr' => $dataUrl])
        ->push(['qr' => null])]);

    expect(waClient()->pairingQr())->toBe($dataUrl)
        ->and(waClient()->pairingQr())->toBeNull();
});

it('OPS-04, D-198: pairing-qr yang gagal atau berisi bukan data URL PNG melempar WhatsappServiceUnavailable', function (string|array $fake, string $expectedCode) {
    waFake($fake);

    expect(waUnavailableCode(fn () => waClient()->pairingQr()))->toBe($expectedCode);
})->with([
    'gagal koneksi' => ['gagal_koneksi', 'connection_failed'],
    '401' => [[401, ['error_code' => 'invalid_signature']], 'invalid_signature'],
    '500' => [[500, ['state' => 'failed', 'error_code' => 'internal_error']], 'unexpected_response'],
    'qr bukan string' => [[200, ['qr' => 5]], 'unexpected_response'],
    'qr tanpa awalan data:image/png;base64,' => [[200, ['qr' => 'javascript:alert(1)']], 'unexpected_response'],
    'tanpa kunci qr' => [[200, []], 'unexpected_response'],
]);

it('OPS-01, D-198: secret atau URL kosong ditolak sebelum request keluar (not_configured)', function (string $key, mixed $value) {
    config(["services.whatsapp.$key" => $value]);
    Http::fake();

    expect(waUnavailableCode(fn () => waSend()))->toBe('not_configured')
        ->and(waUnavailableCode(fn () => waClient()->health()))->toBe('not_configured')
        ->and(waUnavailableCode(fn () => waClient()->pairingQr()))->toBe('not_configured');
    Http::assertNothingSent();
})->with([
    'secret null' => ['secret', null],
    'secret string kosong' => ['secret', ''],
    'url string kosong' => ['url', ''],
    'url null' => ['url', null],
]);

it('domains/12-whatsapp-service/backend.md §7, 04-security-privacy.md §Privasi (WhatsApp): pesan exception dan log tidak memuat secret, OTP, atau nomor lengkap', function (string|array $fake) {
    Log::spy();
    waFake($fake);

    $message = null;
    $previous = '';

    try {
        waSend();
    } catch (WhatsappServiceUnavailable $e) {
        $message = $e->getMessage();
        $previous = (string) $e->getPrevious()?->getMessage();
    }

    expect($message)->toBeString()->not->toBe('');

    foreach ([WA_SECRET, WA_OTP, WA_PHONE, WA_MESSAGE] as $sensitive) {
        expect($message)->not->toContain($sensitive)
            ->and($previous)->not->toContain($sensitive);
    }

    foreach (['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug', 'log'] as $level) {
        Log::shouldNotHaveReceived($level);
    }
})->with([
    'gagal koneksi' => ['gagal_koneksi'],
    '401' => [[401, ['error_code' => 'invalid_signature']]],
    'respons tak dikenal' => [[200, 'bukan json']],
]);

it('OPS-04, D-202: resetPairing mengirim POST bertanda tangan body kosong (timestamp + ".") ke /internal/pairing/reset', function () {
    Http::fake([WA_URL.'/*' => Http::response(['connection' => 'needs_pairing', 'device_unlinked' => true])]);

    waClient()->resetPairing();

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && $request->url() === WA_URL.'/internal/pairing/reset'
        && $request->body() === ''
        && $request->header('X-Timestamp') === [(string) $this->frozenTimestamp]
        && $request->header('X-Signature') === [hash_hmac('sha256', $this->frozenTimestamp.'.', WA_SECRET)]);
});

it('D-202: reset_timeout config 10 detik (keputusan orchestrator, bukan env)', function () {
    expect(config('services.whatsapp.reset_timeout'))->toBe(10);
});

it('OPS-04, D-202: resetPairing mengembalikan device_unlinked dari service', function (bool $unlinked) {
    Http::fake([WA_URL.'/*' => Http::response(['connection' => 'needs_pairing', 'device_unlinked' => $unlinked])]);

    expect(waClient()->resetPairing())->toBe($unlinked);
})->with([true, false]);

it('OPS-04, D-198, D-202: resetPairing yang gagal atau tidak valid melempar WhatsappServiceUnavailable berkode', function (string|array $fake, string $expectedCode) {
    waFake($fake);

    expect(waUnavailableCode(fn () => waClient()->resetPairing()))->toBe($expectedCode);
})->with([
    'gagal koneksi atau timeout' => ['gagal_koneksi', 'connection_failed'],
    '401 invalid_signature' => [[401, ['error_code' => 'invalid_signature']], 'invalid_signature'],
    '500 reset_failed' => [[500, ['error_code' => 'reset_failed']], 'reset_failed'],
    '500 internal_error' => [[500, ['state' => 'failed', 'error_code' => 'internal_error']], 'unexpected_response'],
    '404' => [[404, ['error_code' => 'not_found']], 'unexpected_response'],
    '405' => [[405, ['error_code' => 'method_not_allowed']], 'unexpected_response'],
    '200 bukan JSON' => [[200, 'bukan json'], 'unexpected_response'],
    '200 connection bukan needs_pairing' => [[200, ['connection' => 'connected', 'device_unlinked' => true]], 'unexpected_response'],
    '200 tanpa device_unlinked' => [[200, ['connection' => 'needs_pairing']], 'unexpected_response'],
    '200 device_unlinked bukan boolean' => [[200, ['connection' => 'needs_pairing', 'device_unlinked' => 'ya']], 'unexpected_response'],
]);

it('D-202: pesan exception reset_failed tetap dan tanpa data', function () {
    waFake([500, ['error_code' => 'reset_failed']]);

    try {
        waClient()->resetPairing();
        $this->fail('Tidak melempar.');
    } catch (WhatsappServiceUnavailable $e) {
        expect($e->getMessage())->toBe('Layanan WhatsApp gagal memulai pairing ulang.')
            ->and($e->errorCode)->toBe('reset_failed');
    }
});

it('OPS-04, D-198, D-202: resetPairing menolak secret atau URL kosong sebelum request keluar (not_configured)', function (string $key) {
    config([$key => '']);
    Http::fake();

    expect(waUnavailableCode(fn () => waClient()->resetPairing()))->toBe('not_configured');
    Http::assertNothingSent();
})->with(['services.whatsapp.secret', 'services.whatsapp.url']);
