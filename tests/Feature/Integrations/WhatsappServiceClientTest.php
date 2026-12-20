<?php

use App\Enums\WhatsappConnectionState;
use App\Enums\WhatsappDeliveryState;
use App\Enums\WhatsappMessageKind;
use App\Integrations\WhatsappServiceClient;
use App\Integrations\WhatsappServiceUnavailable;
use App\Support\WhatsappSignature;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/*
| Harapan dari domains/12-whatsapp-service/backend.md §1 (tabel endpoint), 04-security-privacy.md §Service WhatsApp: tanda tangan HMAC (rumus signature) dan domains/12-whatsapp-service/backend.md §7 (tabel status/error_code D-196)
| dan keputusan D-198. Signature dihitung ulang di test dari rumus 04-security-privacy.md §Service WhatsApp: tanda tangan HMAC atas byte body yang benar-benar
| terkirim, bukan dari kode klien. Rute antrean dan sesi (D-751, D-800..D-802): domains/12-whatsapp-service/backend.md §1 tabel
| "Rute antrean dan sesi" dan §7 A; bentuk tanda tangan metode+jalur dihitung ulang dengan WhatsappSignature::compute.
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

/** Fake `GET /internal/sessions` untuk status nomor utama: 'gagal_koneksi' atau [status, body {connection, account}]. */
function waSessionsFake(string|array $spec): void
{
    Http::fake([WA_URL.'/internal/sessions' => $spec === 'gagal_koneksi' ? Http::failedConnection() : whatsappMainSessionResponse($spec[1], $spec[0])]);
}

/** Jalur permintaan persis seperti terkirim (termasuk query), untuk dihitung ulang tanda tangannya. */
function waRequestTarget(Request $request): string
{
    $uri = $request->toPsrRequest()->getUri();

    return $uri->getPath().($uri->getQuery() === '' ? '' : '?'.$uri->getQuery());
}

/** Tanda tangan bentuk metode+jalur (D-751) atas permintaan yang terkirim. */
function waNewFormSignature(Request $request): string
{
    return WhatsappSignature::compute(WA_SECRET, $request->header('X-Timestamp')[0], $request->method(), waRequestTarget($request), $request->body());
}

function waEnqueue(): void
{
    waClient()->enqueueMessage(WA_REQUEST_ID, WhatsappServiceClient::MAIN_SESSION, WhatsappMessageKind::Otp, WA_PHONE, WA_MESSAGE);
}

/** Satu sesi pada jawaban `GET /internal/sessions`. @return array<string, mixed> */
function waSession(string $key, string $connection, mixed $account = null): array
{
    return ['key' => $key, 'connection' => $connection, 'account' => $account, 'last_connected_at' => null];
}

it('T1-a, D-751, D-800, 12/backend §1: sessions() GET ke /internal/sessions ditandatangani "<ts>.GET./internal/sessions." (body kosong, detik perbatasan 1800000000)', function () {
    $this->travelTo(Carbon::createFromTimestampUTC(1800000000));
    Http::fake([WA_URL.'/internal/sessions' => Http::response(['sessions' => [waSession('main', 'connected')]])]);

    waClient()->sessions();

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request->method() === 'GET'
        && $request->url() === WA_URL.'/internal/sessions'
        && $request->body() === ''
        && $request->header('Accept') === ['application/json']
        && $request->header('X-Timestamp') === ['1800000000']
        && $request->header('X-Signature') === [WhatsappSignature::compute(WA_SECRET, '1800000000', 'GET', '/internal/sessions', '')]
        && $request->header('X-Signature') === [hash_hmac('sha256', '1800000000.GET./internal/sessions.', WA_SECRET)]
        && $request->header('X-Signature') !== [waExpectedSignature('1800000000', '')]);
});

it('T1-d, D-751, D-800, 12/backend §1: pairingQr() GET dan resetPairing() POST ke jalur sesi main, bertanda tangan bentuk metode+jalur', function () {
    Http::fake([
        WA_URL.'/internal/sessions/main/pairing-qr' => Http::response(['qr' => null]),
        WA_URL.'/internal/sessions/main/reset' => Http::response(['key' => 'main', 'connection' => 'needs_pairing', 'device_unlinked' => true]),
    ]);

    waClient()->pairingQr();
    waClient()->resetPairing();

    $ts = (string) $this->frozenTimestamp;
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request) => $request->method() === 'GET'
        && $request->url() === WA_URL.'/internal/sessions/main/pairing-qr'
        && $request->body() === ''
        && $request->header('X-Timestamp') === [$ts]
        && $request->header('X-Signature') === [hash_hmac('sha256', $ts.'.GET./internal/sessions/main/pairing-qr.', WA_SECRET)]);
    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && $request->url() === WA_URL.'/internal/sessions/main/reset'
        && $request->body() === ''
        && $request->header('X-Timestamp') === [$ts]
        && $request->header('X-Signature') === [hash_hmac('sha256', $ts.'.POST./internal/sessions/main/reset.', WA_SECRET)]);
});

it('OPS-01, D-198: URL dan secret dibaca dari config, garis miring akhir URL tidak menggandakan path', function () {
    config(['services.whatsapp.url' => 'http://lain.test:4000/']);
    Http::fake(['http://lain.test:4000/*' => whatsappMainSessionResponse(['connection' => 'connected'])]);

    waClient()->health();

    Http::assertSent(fn (Request $request) => $request->url() === 'http://lain.test:4000/internal/sessions');
});

it('D-198: nilai timeout config sesuai keputusan (connect 2, status 5 detik) dan bukan dari env', function () {
    expect(config('services.whatsapp.connect_timeout'))->toBe(2)
        ->and(config('services.whatsapp.status_timeout'))->toBe(5);
});

it('OPS-01, A6, D-198: jawaban yang tidak dipahami atau masalah integrasi melempar WhatsappServiceUnavailable berkode', function (
    string|array $fake,
    string $expectedCode,
) {
    waFake($fake);

    expect(waUnavailableCode(fn () => waEnqueue()))->toBe($expectedCode);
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
    Http::fake([WA_URL.'/internal/sessions' => whatsappMainSessionResponse(['connection' => $connection])]);

    expect(waClient()->health())->toBe($expected);
})->with([
    ['connected', WhatsappConnectionState::Connected],
    ['disconnected', WhatsappConnectionState::Disconnected],
    ['needs_pairing', WhatsappConnectionState::NeedsPairing],
]);

it('OPS-01, D-198: health yang gagal atau tidak valid melempar WhatsappServiceUnavailable', function (string|array $fake, string $expectedCode) {
    waSessionsFake($fake);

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

    Http::fake([WA_URL.'/internal/sessions/main/pairing-qr' => Http::sequence()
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

    expect(waUnavailableCode(fn () => waEnqueue()))->toBe('not_configured')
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
        waEnqueue();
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

it('OPS-04, D-202, D-751, D-800: resetPairing mengirim POST bertanda tangan body kosong ("<ts>.POST./internal/sessions/main/reset.") ke /internal/sessions/main/reset', function () {
    Http::fake([WA_URL.'/*' => Http::response(['key' => 'main', 'connection' => 'needs_pairing', 'device_unlinked' => true])]);

    waClient()->resetPairing();

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && $request->url() === WA_URL.'/internal/sessions/main/reset'
        && $request->body() === ''
        && $request->header('X-Timestamp') === [(string) $this->frozenTimestamp]
        && $request->header('X-Signature') === [WhatsappSignature::compute(WA_SECRET, (string) $this->frozenTimestamp, 'POST', '/internal/sessions/main/reset', '')]);
});

it('D-202: reset_timeout config 10 detik (keputusan orchestrator, bukan env)', function () {
    expect(config('services.whatsapp.reset_timeout'))->toBe(10);
});

it('OPS-04, D-202: resetPairing mengembalikan device_unlinked dari service', function (bool $unlinked) {
    Http::fake([WA_URL.'/*' => Http::response(['key' => 'main', 'connection' => 'needs_pairing', 'device_unlinked' => $unlinked])]);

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
    '200 tanpa device_unlinked' => [[200, ['key' => 'main', 'connection' => 'needs_pairing']], 'unexpected_response'],
    '200 device_unlinked bukan boolean' => [[200, ['key' => 'main', 'connection' => 'needs_pairing', 'device_unlinked' => 'ya']], 'unexpected_response'],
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

/*
| Rute antrean dan sesi (D-751, D-800, D-801, D-802; domains/12-whatsapp-service/backend.md §1 tabel "Rute antrean dan sesi",
| §7 A; domains/12-whatsapp-service/spec.md §4.10 kunci `main`).
*/

it('T1-b, D-751, D-801, 12/backend §1: enqueueMessage POST /internal/messages dengan body tepat lima kunci, ditandatangani atas byte body yang terkirim', function () {
    Http::fake([WA_URL.'/internal/messages' => Http::response(['request_id' => WA_REQUEST_ID, 'state' => 'queued', 'scheduled_at' => '2026-11-13T10:00:00.000Z'], 202)]);

    waEnqueue();

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) {
        $rawBody = $request->body();
        $decoded = json_decode($rawBody, true);

        return $request->method() === 'POST'
            && $request->url() === WA_URL.'/internal/messages'
            && $request->header('Content-Type') === ['application/json']
            && $request->header('Accept') === ['application/json']
            && $request->header('X-Timestamp') === [(string) $this->frozenTimestamp]
            && $request->header('X-Signature') === [WhatsappSignature::compute(WA_SECRET, (string) $this->frozenTimestamp, 'POST', '/internal/messages', $rawBody)]
            && $request->header('X-Signature') !== [waExpectedSignature((string) $this->frozenTimestamp, $rawBody)]
            && array_keys($decoded) === ['request_id', 'sender', 'kind', 'phone', 'message']
            && $decoded === ['request_id' => WA_REQUEST_ID, 'sender' => 'main', 'kind' => 'otp', 'phone' => WA_PHONE, 'message' => WA_MESSAGE];
    });
});

it('T1-b, 12/spec §4.10: kunci nomor utama adalah main', function () {
    expect(WhatsappServiceClient::MAIN_SESSION)->toBe('main');
});

it('T1-c, D-751, D-801, 12/backend §1: messageStatus menandatangani jalur berparameter persis seperti dikirim dan menerima request_id huruf kecil', function () {
    $upper = '1B9D6BCD-BBFD-4B2D-9B5D-AB8DFBBD4BED';
    Http::fake([WA_URL.'/*' => Http::response(['request_id' => strtolower($upper), 'state' => 'accepted_by_client', 'attempt' => 1, 'error_code' => null])]);

    $status = waClient()->messageStatus($upper);

    expect($status?->state)->toBe(WhatsappDeliveryState::AcceptedByClient)
        ->and($status?->attempt)->toBe(1)
        ->and($status?->errorCode)->toBeNull();
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request->method() === 'GET'
        && $request->url() === WA_URL.'/internal/messages/'.$upper
        && $request->body() === ''
        && $request->header('X-Signature') === [WhatsappSignature::compute(WA_SECRET, (string) $this->frozenTimestamp, 'GET', '/internal/messages/'.$upper, '')]);
});

it('T1-e, D-751, D-800: klien tidak memanggil empat rute lama dan tidak memakai bentuk tanda tangan lama', function () {
    Http::fake([
        WA_URL.'/internal/sessions' => Http::response(['sessions' => [waSession('main', 'connected')]]),
        WA_URL.'/internal/sessions/main/pairing-qr' => Http::response(['qr' => null]),
        WA_URL.'/internal/sessions/main/reset' => Http::response(['key' => 'main', 'connection' => 'needs_pairing', 'device_unlinked' => true]),
        WA_URL.'/internal/messages' => Http::response(['request_id' => WA_REQUEST_ID, 'state' => 'queued', 'scheduled_at' => '2026-11-13T10:00:00.000Z'], 202),
        WA_URL.'/internal/messages/*' => Http::response(['request_id' => WA_REQUEST_ID, 'state' => 'queued', 'attempt' => 0, 'error_code' => null]),
    ]);

    waClient()->sessions();
    waClient()->status();
    waClient()->health();
    waClient()->pairingQr();
    waClient()->resetPairing();
    waEnqueue();
    waClient()->messageStatus(WA_REQUEST_ID);

    Http::assertSentCount(7);
    foreach (['/internal/health', '/internal/pairing-qr', '/internal/pairing/reset', '/internal/messages/send-otp'] as $legacyPath) {
        Http::assertNotSent(fn (Request $request) => $request->url() === WA_URL.$legacyPath);
    }
    Http::assertNotSent(fn (Request $request) => $request->header('X-Signature') === [waExpectedSignature($request->header('X-Timestamp')[0], $request->body())]);
    Http::assertNotSent(fn (Request $request) => $request->header('X-Signature') !== [waNewFormSignature($request)]);
});

it('T1-f, D-801, D-802, 12/backend §1 dan §7 A: jawaban enqueueMessage dipetakan; 202 dengan request_id sama selesai tanpa exception', function (string|array $fake, string $expectedCode) {
    waFake($fake);

    expect(waUnavailableCode(fn () => waEnqueue()))->toBe($expectedCode);
    Http::assertSentCount(1);
})->with([
    '202 request_id sama' => [[202, ['request_id' => WA_REQUEST_ID, 'state' => 'queued', 'scheduled_at' => '2026-11-13T10:00:00.000Z']], 'tidak_melempar'],
    '202 request_id sama, huruf besar' => [[202, ['request_id' => strtoupper(WA_REQUEST_ID), 'state' => 'queued', 'scheduled_at' => '2026-11-13T10:00:00.000Z']], 'tidak_melempar'],
    '202 request_id berbeda' => [[202, ['request_id' => '1b9d6bcd-bbfd-4b2d-9b5d-ab8dfbbd4bed', 'state' => 'queued']], 'unexpected_response'],
    '202 tanpa request_id' => [[202, ['state' => 'queued']], 'unexpected_response'],
    '202 request_id bukan string' => [[202, ['request_id' => 5]], 'unexpected_response'],
    '202 bukan JSON' => [[202, 'bukan json'], 'unexpected_response'],
    '200 request_id sama' => [[200, ['request_id' => WA_REQUEST_ID, 'state' => 'queued']], 'unexpected_response'],
    '422 session_not_found' => [[422, ['error_code' => 'session_not_found']], 'unexpected_response'],
    '422 invalid_sender' => [[422, ['error_code' => 'invalid_sender']], 'unexpected_response'],
    '400 invalid_json' => [[400, ['error_code' => 'invalid_json']], 'unexpected_response'],
    '503 queue_unavailable' => [[503, ['error_code' => 'queue_unavailable']], 'queue_unavailable'],
    '503 bukan JSON' => [[503, '<html>Service Unavailable</html>'], 'unexpected_response'],
    '503 error_code lain' => [[503, ['error_code' => 'disconnected']], 'unexpected_response'],
    '401 invalid_signature' => [[401, ['error_code' => 'invalid_signature']], 'invalid_signature'],
    'gagal koneksi' => ['gagal_koneksi', 'connection_failed'],
]);

it('D-802: pesan exception queue_unavailable tetap dan tanpa data', function () {
    waFake([503, ['error_code' => 'queue_unavailable']]);

    try {
        waEnqueue();
        $this->fail('Tidak melempar.');
    } catch (WhatsappServiceUnavailable $e) {
        expect($e->getMessage())->toBe('Antrean layanan WhatsApp tidak tersedia.')
            ->and($e->errorCode)->toBe('queue_unavailable');
    }
});

it('T1-g, D-801, 12/backend §1: messageStatus 200 dipetakan ke state, attempt, dan error_code', function (array $body, WhatsappDeliveryState $state, int $attempt, ?string $errorCode) {
    waFake([200, ['request_id' => WA_REQUEST_ID, ...$body]]);

    $status = waClient()->messageStatus(WA_REQUEST_ID);

    expect($status?->state)->toBe($state)
        ->and($status?->attempt)->toBe($attempt)
        ->and($status?->errorCode)->toBe($errorCode);
})->with([
    'queued, attempt 0' => [['state' => 'queued', 'attempt' => 0, 'error_code' => null], WhatsappDeliveryState::Queued, 0, null],
    'attempted' => [['state' => 'attempted', 'attempt' => 1, 'error_code' => null], WhatsappDeliveryState::Attempted, 1, null],
    'accepted_by_client' => [['state' => 'accepted_by_client', 'attempt' => 2, 'error_code' => null], WhatsappDeliveryState::AcceptedByClient, 2, null],
    'failed dengan error_code' => [['state' => 'failed', 'attempt' => 3, 'error_code' => 'send_failed'], WhatsappDeliveryState::Failed, 3, 'send_failed'],
    'connection_disconnected' => [['state' => 'connection_disconnected', 'attempt' => 1, 'error_code' => 'needs_pairing'], WhatsappDeliveryState::ConnectionDisconnected, 1, 'needs_pairing'],
]);

it('T1-g, D-801, 12/backend §1: messageStatus 404 message_not_found mengembalikan null', function () {
    waFake([404, ['error_code' => 'message_not_found']]);

    expect(waClient()->messageStatus(WA_REQUEST_ID))->toBeNull();
});

it('T1-g, D-732, D-801, D-802, 12/backend §7 A: jawaban messageStatus yang gagal atau tidak sah melempar berkode', function (string|array $fake, string $expectedCode) {
    waFake($fake);

    expect(waUnavailableCode(fn () => waClient()->messageStatus(WA_REQUEST_ID)))->toBe($expectedCode);
})->with([
    'state sending (dihapus D-732)' => [[200, ['request_id' => WA_REQUEST_ID, 'state' => 'sending', 'attempt' => 1, 'error_code' => null]], 'unexpected_response'],
    'tanpa state' => [[200, ['request_id' => WA_REQUEST_ID, 'attempt' => 1, 'error_code' => null]], 'unexpected_response'],
    'attempt negatif' => [[200, ['request_id' => WA_REQUEST_ID, 'state' => 'queued', 'attempt' => -1, 'error_code' => null]], 'unexpected_response'],
    'attempt string' => [[200, ['request_id' => WA_REQUEST_ID, 'state' => 'queued', 'attempt' => '1', 'error_code' => null]], 'unexpected_response'],
    'attempt pecahan' => [[200, ['request_id' => WA_REQUEST_ID, 'state' => 'queued', 'attempt' => 1.5, 'error_code' => null]], 'unexpected_response'],
    'error_code berformat tak valid' => [[200, ['request_id' => WA_REQUEST_ID, 'state' => 'failed', 'attempt' => 1, 'error_code' => 'Bukan Kode!']], 'unexpected_response'],
    'error_code lebih dari 50 karakter' => [[200, ['request_id' => WA_REQUEST_ID, 'state' => 'failed', 'attempt' => 1, 'error_code' => str_repeat('a', 51)]], 'unexpected_response'],
    'error_code bukan string' => [[200, ['request_id' => WA_REQUEST_ID, 'state' => 'failed', 'attempt' => 1, 'error_code' => 12]], 'unexpected_response'],
    'request_id berbeda' => [[200, ['request_id' => '1b9d6bcd-bbfd-4b2d-9b5d-ab8dfbbd4bed', 'state' => 'queued', 'attempt' => 0, 'error_code' => null]], 'unexpected_response'],
    '200 bukan JSON' => [[200, 'bukan json'], 'unexpected_response'],
    '404 error_code lain' => [[404, ['error_code' => 'not_found']], 'unexpected_response'],
    '503 queue_unavailable' => [[503, ['error_code' => 'queue_unavailable']], 'queue_unavailable'],
    '500' => [[500, ['error_code' => 'internal_error']], 'unexpected_response'],
    '401 invalid_signature' => [[401, ['error_code' => 'invalid_signature']], 'invalid_signature'],
    'gagal koneksi' => ['gagal_koneksi', 'connection_failed'],
]);

it('T1-h, D-801, 12/backend §1: sessions() berkunci key dengan urutan jawaban layanan; account tidak sah menjadi null', function () {
    Http::fake([WA_URL.'/internal/sessions' => Http::response(['sessions' => [
        waSession('main', 'connected', ['phone' => WA_PHONE, 'name' => 'Klinik']),
        waSession('branch:3', 'needs_pairing', 'akun rusak'),
    ]])]);

    $sessions = waClient()->sessions();

    expect(array_keys($sessions))->toBe(['main', 'branch:3'])
        ->and($sessions['main']->state)->toBe(WhatsappConnectionState::Connected)
        ->and($sessions['main']->account?->phone)->toBe(WA_PHONE)
        ->and($sessions['main']->account?->name)->toBe('Klinik')
        ->and($sessions['branch:3']->state)->toBe(WhatsappConnectionState::NeedsPairing)
        ->and($sessions['branch:3']->account)->toBeNull();
});

it('T1-h, D-801: sessions kosong → [] dan status() unexpected_response', function () {
    Http::fake([WA_URL.'/internal/sessions' => Http::response(['sessions' => []])]);

    expect(waClient()->sessions())->toBe([])
        ->and(waUnavailableCode(fn () => waClient()->status()))->toBe('unexpected_response');
});

it('T1-h, D-801, 12/spec §4.10: sesi cabang ada tetapi main tidak ada → status() dan health() unexpected_response', function () {
    Http::fake([WA_URL.'/internal/sessions' => Http::response(['sessions' => [waSession('branch:3', 'connected')]])]);

    expect(waUnavailableCode(fn () => waClient()->status()))->toBe('unexpected_response')
        ->and(waUnavailableCode(fn () => waClient()->health()))->toBe('unexpected_response');
});

it('T1-h, D-801, 12/backend §1: jawaban sessions yang tidak sah melempar unexpected_response', function (mixed $body) {
    waFake([200, $body]);

    expect(waUnavailableCode(fn () => waClient()->sessions()))->toBe('unexpected_response');
})->with([
    'connection tak dikenal pada sesi cabang' => [['sessions' => [waSession('main', 'connected'), waSession('branch:3', 'connecting')]]],
    'connection bukan string' => [['sessions' => [['key' => 'main', 'connection' => 1]]]],
    'key bukan string' => [['sessions' => [['key' => 3, 'connection' => 'connected']]]],
    'tanpa key' => [['sessions' => [['connection' => 'connected']]]],
    'sesi bukan objek' => [['sessions' => ['main']]],
    'sessions bukan list' => [['sessions' => ['main' => waSession('main', 'connected')]]],
    'tanpa sessions' => [['connection' => 'connected']],
    'bukan JSON' => ['bukan json'],
]);

it('T1-i, D-800, 12/backend §1 baris POST /internal/sessions/{key}/reset: reset menjawab keadaan sebenarnya; device_unlinked dikembalikan', function (string $connection) {
    waFake([200, ['key' => 'main', 'connection' => $connection, 'device_unlinked' => false]]);

    expect(waClient()->resetPairing())->toBeFalse();
})->with(['connected', 'disconnected', 'needs_pairing']);

it('T1-i, D-800, 12/backend §1: jawaban reset sesi yang tidak sah melempar unexpected_response', function (string|array $fake) {
    waFake($fake);

    expect(waUnavailableCode(fn () => waClient()->resetPairing()))->toBe('unexpected_response');
})->with([
    'key branch:3' => [[200, ['key' => 'branch:3', 'connection' => 'needs_pairing', 'device_unlinked' => true]]],
    'tanpa key' => [[200, ['connection' => 'needs_pairing', 'device_unlinked' => true]]],
    'connection tak dikenal' => [[200, ['key' => 'main', 'connection' => 'connecting', 'device_unlinked' => true]]],
    '404 session_not_found' => [[404, ['error_code' => 'session_not_found']]],
]);

it('T1-d, D-800, 12/backend §1: pairing-qr sesi main 404 session_not_found dan 500 qr_render_failed melempar unexpected_response', function (array $fake) {
    waFake($fake);

    expect(waUnavailableCode(fn () => waClient()->pairingQr()))->toBe('unexpected_response');
})->with([
    '404 session_not_found' => [[404, ['error_code' => 'session_not_found']]],
    '500 qr_render_failed' => [[500, ['error_code' => 'qr_render_failed']]],
]);

it('T1-j, D-198, D-801: metode baru menolak secret atau URL kosong sebelum request keluar (not_configured)', function (string $key, mixed $value) {
    config(["services.whatsapp.$key" => $value]);
    Http::fake();

    expect(waUnavailableCode(fn () => waEnqueue()))->toBe('not_configured')
        ->and(waUnavailableCode(fn () => waClient()->messageStatus(WA_REQUEST_ID)))->toBe('not_configured')
        ->and(waUnavailableCode(fn () => waClient()->sessions()))->toBe('not_configured')
        ->and(waUnavailableCode(fn () => waClient()->status()))->toBe('not_configured');
    Http::assertNothingSent();
})->with([
    'secret null' => ['secret', null],
    'secret string kosong' => ['secret', ''],
    'url string kosong' => ['url', ''],
    'url null' => ['url', null],
]);

it('T1-k, 12/backend §7 A, 04-security-privacy.md §Privasi (WhatsApp), 06-testing-konvensi §Test kebocoran: pesan exception dan log metode baru tidak memuat secret, OTP, isi pesan, atau nomor lengkap', function (string $method, string|array $fake) {
    Log::spy();
    waFake($fake);

    $message = null;
    $previous = '';

    try {
        match ($method) {
            'enqueueMessage' => waEnqueue(),
            'messageStatus' => waClient()->messageStatus(WA_REQUEST_ID),
            'sessions' => waClient()->sessions(),
        };
    } catch (WhatsappServiceUnavailable $e) {
        $message = $e->getMessage();
        $previous = (string) $e->getPrevious()?->getMessage();
    }

    expect($message)->toBeString()->not->toBe('');

    foreach ([WA_SECRET, WA_OTP, WA_PHONE, WA_MESSAGE] as $sensitive) {
        expect($message)->not->toContain($sensitive);
        expect($previous)->not->toContain($sensitive);
    }

    foreach (['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug', 'log'] as $level) {
        Log::shouldNotHaveReceived($level);
    }
})->with([
    'enqueue gagal koneksi' => ['enqueueMessage', 'gagal_koneksi'],
    'enqueue 401' => ['enqueueMessage', [401, ['error_code' => 'invalid_signature']]],
    'enqueue 503 queue_unavailable' => ['enqueueMessage', [503, ['error_code' => 'queue_unavailable']]],
    'enqueue 422 menggaungkan nomor' => ['enqueueMessage', [422, ['error_code' => 'invalid_phone', 'phone' => WA_PHONE, 'message' => WA_MESSAGE]]],
    'enqueue bukan JSON' => ['enqueueMessage', [202, 'bukan json '.WA_PHONE]],
    'status gagal koneksi' => ['messageStatus', 'gagal_koneksi'],
    'status 503 queue_unavailable' => ['messageStatus', [503, ['error_code' => 'queue_unavailable']]],
    'status tidak sah' => ['messageStatus', [200, ['request_id' => WA_REQUEST_ID, 'state' => 'sending']]],
    'sessions 401' => ['sessions', [401, ['error_code' => 'invalid_signature']]],
    'sessions tidak sah' => ['sessions', [200, ['sessions' => [waSession('main', 'connecting', ['phone' => WA_PHONE, 'name' => null])]]]],
]);

it('D-882, D-800, 12/backend §1: pairingQr(kunci) GET ke jalur ter-encode, bertanda tangan atas jalur itu; tanpa argumen tetap sesi main', function () {
    Http::fake([
        WA_URL.'/internal/sessions/branch%3A3/pairing-qr' => Http::response(['qr' => null]),
        WA_URL.'/internal/sessions/main/pairing-qr' => Http::response(['qr' => null]),
    ]);

    waClient()->pairingQr('branch:3');
    waClient()->pairingQr();

    $ts = (string) $this->frozenTimestamp;
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request) => $request->method() === 'GET'
        && $request->url() === WA_URL.'/internal/sessions/branch%3A3/pairing-qr'
        && $request->body() === ''
        && $request->header('X-Signature') === [hash_hmac('sha256', $ts.'.GET./internal/sessions/branch%3A3/pairing-qr.', WA_SECRET)]);
    Http::assertSent(fn (Request $request) => $request->url() === WA_URL.'/internal/sessions/main/pairing-qr');
});

it('D-882, D-800: resetPairing(kunci) POST bertanda tangan atas jalur ter-encode dan menerima jawaban berkunci sama', function () {
    waFake([200, ['key' => 'branch:3', 'connection' => 'needs_pairing', 'device_unlinked' => true]]);

    expect(waClient()->resetPairing('branch:3'))->toBeTrue();

    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && $request->url() === WA_URL.'/internal/sessions/branch%3A3/reset'
        && $request->header('X-Signature') === [hash_hmac('sha256', $this->frozenTimestamp.'.POST./internal/sessions/branch%3A3/reset.', WA_SECRET)]);
});

it('D-882, D-800: resetPairing(kunci) menolak jawaban berkunci lain dan memberi kode session_not_found untuk 404 sesi cabang', function (array $fake, string $expectedCode) {
    waFake($fake);

    expect(waUnavailableCode(fn () => waClient()->resetPairing('branch:3')))->toBe($expectedCode);
})->with([
    'kunci lain pada jawaban' => [[200, ['key' => 'branch:5', 'connection' => 'needs_pairing', 'device_unlinked' => true]], 'unexpected_response'],
    '404 session_not_found' => [[404, ['error_code' => 'session_not_found']], 'session_not_found'],
]);

it('D-882, D-800: deleteSession(kunci) DELETE bertanda tangan atas jalur ter-encode dan mengembalikan device_unlinked', function (bool $unlinked) {
    waFake([200, ['key' => 'branch:5', 'device_unlinked' => $unlinked]]);

    expect(waClient()->deleteSession('branch:5'))->toBe($unlinked);

    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE'
        && $request->url() === WA_URL.'/internal/sessions/branch%3A5'
        && $request->body() === ''
        && $request->header('X-Signature') === [hash_hmac('sha256', $this->frozenTimestamp.'.DELETE./internal/sessions/branch%3A5.', WA_SECRET)]);
})->with([true, false]);

it('D-882, D-800: deleteSession gagal atau tidak sah melempar WhatsappServiceUnavailable berkode', function (string|array $fake, string $expectedCode) {
    waFake($fake);

    expect(waUnavailableCode(fn () => waClient()->deleteSession('branch:5')))->toBe($expectedCode);
})->with([
    '404 session_not_found' => [[404, ['error_code' => 'session_not_found']], 'session_not_found'],
    '500 delete_failed' => [[500, ['error_code' => 'delete_failed']], 'delete_failed'],
    '500 kode lain' => [[500, ['error_code' => 'internal_error']], 'unexpected_response'],
    '401' => [[401, ['error_code' => 'invalid_signature']], 'invalid_signature'],
    'kunci lain pada jawaban' => [[200, ['key' => 'branch:6', 'device_unlinked' => true]], 'unexpected_response'],
    'tanpa key' => [[200, ['device_unlinked' => true]], 'unexpected_response'],
    'device_unlinked bukan boolean' => [[200, ['key' => 'branch:5', 'device_unlinked' => 'ya']], 'unexpected_response'],
    'gagal koneksi' => ['gagal_koneksi', 'connection_failed'],
]);

it('D-882, 12/spec §4.10: kunci sesi tidak sah ditolak sebelum request keluar', function (string $key, string $method) {
    Http::fake();

    expect(fn () => match ($method) {
        'pairingQr' => waClient()->pairingQr($key),
        'resetPairing' => waClient()->resetPairing($key),
        'deleteSession' => waClient()->deleteSession($key),
    })->toThrow(InvalidArgumentException::class);
    Http::assertNothingSent();
})->with([
    'branch:0' => ['branch:0'], 'branch:01' => ['branch:01'], 'jalur naik' => ['../main'], 'huruf besar' => ['MAIN'],
    'kosong' => [''], 'branch tanpa id' => ['branch:'], 'id 21 digit' => ['branch:'.str_repeat('1', 21)], 'ada spasi' => ['main '], 'baris baru' => ["main\n"],
])->with(['pairingQr', 'resetPairing', 'deleteSession']);

it('D-882: sessions() membaca last_connected_at ke lastConnectedAt (ISO menjadi UTC; null atau rusak menjadi null)', function () {
    $session = fn (string $key, mixed $lastConnectedAt) => ['key' => $key, 'connection' => 'connected', 'account' => null, 'last_connected_at' => $lastConnectedAt];
    Http::fake([WA_URL.'/internal/sessions' => Http::response(['sessions' => [
        $session('main', '2026-12-18T08:30:00.000Z'), $session('branch:3', null), $session('branch:5', 'kemarin sore'), $session('branch:7', 12345),
    ]])]);

    $sessions = waClient()->sessions();

    expect($sessions['main']->lastConnectedAt?->toISOString())->toBe('2026-12-18T08:30:00.000000Z')
        ->and($sessions['branch:3']->lastConnectedAt)->toBeNull()
        ->and($sessions['branch:5']->lastConnectedAt)->toBeNull()
        ->and($sessions['branch:7']->lastConnectedAt)->toBeNull();
});

it('D-882: sessions() dengan kunci ganda memakai entri pertama', function () {
    Http::fake([WA_URL.'/internal/sessions' => Http::response(['sessions' => [waSession('main', 'connected'), waSession('branch:3', 'connected'), waSession('branch:3', 'needs_pairing')]])]);

    expect(waClient()->sessions()['branch:3']->state)->toBe(WhatsappConnectionState::Connected);
});

it('D-882, 04-security-privacy.md §Privasi (WhatsApp): pesan exception dan log metode sesi tidak memuat secret, nomor, atau QR', function (string $method, string|array $fake) {
    Log::spy();
    waFake($fake);

    $message = null;

    try {
        match ($method) {
            'pairingQr' => waClient()->pairingQr('branch:3'),
            'resetPairing' => waClient()->resetPairing('branch:3'),
            'deleteSession' => waClient()->deleteSession('branch:3'),
        };
    } catch (WhatsappServiceUnavailable $e) {
        $message = $e->getMessage().(string) $e->getPrevious()?->getMessage();
    }

    expect($message)->toBeString()->not->toBe('');

    foreach ([WA_SECRET, WA_PHONE, 'data:image/png;base64,AAAA'] as $sensitive) {
        expect($message)->not->toContain($sensitive);
    }

    foreach (['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug', 'log'] as $level) {
        Log::shouldNotHaveReceived($level);
    }
})->with([
    'qr gagal koneksi' => ['pairingQr', 'gagal_koneksi'],
    'qr menggaungkan nomor dan QR' => ['pairingQr', [500, ['error_code' => 'qr_render_failed', 'phone' => WA_PHONE, 'qr' => 'data:image/png;base64,AAAA']]],
    'reset 404' => ['resetPairing', [404, ['error_code' => 'session_not_found', 'phone' => WA_PHONE]]],
    'delete 500 menggaungkan nomor' => ['deleteSession', [500, ['error_code' => 'delete_failed', 'phone' => WA_PHONE]]],
    'delete gagal koneksi' => ['deleteSession', 'gagal_koneksi'],
]);
