<?php

use App\Models\WhatsappDeliveryAttempt;
use App\Support\WhatsappSignature;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;

/*
| PK-44.5: penerima laporan `message.final` di aplikasi. Harapan dari domains/12-whatsapp-service/backend.md §1 (kontrak laporan,
| rumus HMAC, vektor contoh), data.md §1, spec.md §4.14, dan 04-security-privacy.md §Service WhatsApp: tanda tangan HMAC dan §Privasi (WhatsApp).
| Tanda tangan dihitung ulang di test dari rumus dokumen (hash_hmac), bukan memakai kode aplikasi, kecuali butir vektor yang memang
| menguji kelas penghitungnya. Waktu dibeku; nomor, UUID, dan nama tetap.
*/

const EVT_SECRET = 'f3a1c9d07b5e42a688d0e1f4a9c27b36510de8a47c93b2f6e0d18a5c4b7f9e21';
const EVT_PATH = '/internal/whatsapp/events';
const EVT_REQUEST_ID = '0b7e3f52-6c1d-4a8e-9f21-3d5c8e7a1b40';
const EVT_PHONE = '6281234567890';
const EVT_MASKED = '0812••••7890';
const EVT_NOW = '2026-12-18 09:05:00';
const EVT_FINAL_AT = '2026-12-18T09:01:00.000Z';

beforeEach(function () {
    config(['services.whatsapp.secret' => EVT_SECRET]);
    $this->travelTo(Carbon::parse(EVT_NOW, 'UTC'));
});

/** @return array<string, mixed> */
function eventPayload(array $overrides = []): array
{
    return [
        'event' => 'message.final',
        'request_id' => EVT_REQUEST_ID,
        'kind' => 'notification',
        'sender' => 'branch:3',
        'phone' => EVT_PHONE,
        'state' => 'accepted_by_client',
        'attempts' => 2,
        'error_code' => null,
        'final_at' => EVT_FINAL_AT,
        ...$overrides,
    ];
}

/**
 * Mengirim POST bertanda tangan persis seperti layanan: waktu, metode, jalur mentah (termasuk query), dan isi dalam string yang ditandatangani.
 * `offset` = selisih detik waktu tanda tangan dari waktu aplikasi; `omit` = nama header server yang dibuang.
 *
 * @param  array<string, mixed>|null  $payload
 * @param  array{offset?: int, timestamp?: string, signed_method?: string, signed_path?: string, signed_body?: string, secret?: string, signature?: string, omit?: list<string>}  $options
 */
function postEvent(object $test, ?array $payload = null, string $uri = EVT_PATH, array $options = []): TestResponse
{
    $body = json_encode($payload ?? eventPayload(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

    return postEventBody($test, $body, $uri, $options);
}

/** @param array{offset?: int, timestamp?: string, signed_method?: string, signed_path?: string, signed_body?: string, secret?: string, signature?: string, omit?: list<string>} $options */
function postEventBody(object $test, string $body, string $uri = EVT_PATH, array $options = []): TestResponse
{
    $timestamp = $options['timestamp'] ?? (string) (now()->getTimestamp() + ($options['offset'] ?? 0));
    $signature = $options['signature'] ?? hash_hmac(
        'sha256',
        implode('.', [$timestamp, $options['signed_method'] ?? 'POST', $options['signed_path'] ?? $uri, $options['signed_body'] ?? $body]),
        $options['secret'] ?? EVT_SECRET,
    );

    $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_TIMESTAMP' => $timestamp, 'HTTP_X_SIGNATURE' => $signature];
    foreach ($options['omit'] ?? [] as $header) {
        unset($server[$header]);
    }

    return $test->call('POST', $uri, [], [], [], $server, $body);
}

/** @return list<object> */
function eventRows(): array
{
    return DB::table('whatsapp_delivery_attempts')->get()->all();
}

/** Setiap pernyataan ke tabel catatan pengiriman gagal sebagai galat database, lengkap dengan SQL dan nilai yang diikat (seperti galat MySQL asli). */
function failEventStorage(): Closure
{
    $failing = true;
    DB::beforeExecuting(function (string $query, array $bindings, Connection $connection) use (&$failing): void {
        if ($failing && str_contains($query, 'whatsapp_delivery_attempts')) {
            throw new QueryException($connection->getName(), $query, $bindings, new RuntimeException('simulasi galat penyimpanan'));
        }
    });

    return function () use (&$failing): void {
        $failing = false;
    };
}

/** Mengumpulkan semua yang ditulis ke log (pesan, konteks, dan jejak galat) sebagai teks. */
function captureLogs(array &$logged): void
{
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        $exception = $event->context['exception'] ?? null;
        $logged[] = $event->message.json_encode($event->context, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_UNESCAPED_UNICODE)
            .($exception instanceof Throwable ? $exception->getMessage().$exception->getTraceAsString() : '');
    });
}

it('PK-44.5, 12/data §1: laporan diterima menyimpan satu catatan: jenis, pengirim, nomor tersamar, status, percobaan, dan waktu laporan', function () {
    $response = postEvent($this);

    $response->assertNoContent();
    expect(eventRows())->toHaveCount(1);
    $row = WhatsappDeliveryAttempt::query()->sole();
    expect($row->kind->value)->toBe('notification')
        ->and($row->sender)->toBe('branch:3')
        ->and($row->destination_masked)->toBe(EVT_MASKED)
        ->and($row->delivery_state->value)->toBe('accepted_by_client')
        ->and($row->attempt_number)->toBe(2)
        ->and($row->request_id)->toBe(EVT_REQUEST_ID)
        ->and($row->error_code)->toBeNull()
        ->and($row->otp_challenge_id)->toBeNull()
        ->and($row->created_at->toDateTimeString())->toBe('2026-12-18 09:01:00');
});

it('PK-44.5, 12/backend §1: jawaban 204 tanpa isi dengan Cache-Control no-store', function () {
    $response = postEvent($this);

    $response->assertNoContent();
    expect($response->getContent())->toBe('')->and($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('PK-44.5, 12/data §2 B: laporan yang sama dua kali tetap satu catatan dan keduanya dijawab 204', function () {
    postEvent($this)->assertNoContent();
    $second = postEvent($this);

    $second->assertNoContent();
    expect($second->headers->get('Cache-Control'))->toContain('no-store')->and(eventRows())->toHaveCount(1);
});

it('PK-44.5: laporan ulang dengan isi berbeda untuk (request_id, percobaan) yang sama tidak mengubah catatan pertama', function () {
    postEvent($this)->assertNoContent();

    postEvent($this, eventPayload(['state' => 'failed', 'error_code' => 'send_failed', 'sender' => 'main']))->assertNoContent();

    $row = WhatsappDeliveryAttempt::query()->sole();
    expect($row->delivery_state->value)->toBe('accepted_by_client')->and($row->sender)->toBe('branch:3')->and($row->error_code)->toBeNull();
});

it('PK-44.5: percobaan berbeda untuk request_id yang sama menjadi catatan terpisah', function () {
    postEvent($this, eventPayload(['attempts' => 1, 'state' => 'failed', 'error_code' => 'send_failed']))->assertNoContent();
    postEvent($this, eventPayload(['attempts' => 2]))->assertNoContent();

    expect(WhatsappDeliveryAttempt::query()->orderBy('attempt_number')->pluck('attempt_number')->all())->toBe([1, 2]);
});

it('PK-44.5, 04-security-privacy.md §Service WhatsApp: tanda tangan tidak sah ditolak 401 invalid_signature yang sama dan tidak ada yang tersimpan', function (array $options) {
    $response = postEvent($this, null, EVT_PATH, $options);

    $response->assertUnauthorized()->assertExactJson(['error_code' => 'invalid_signature']);
    expect(eventRows())->toBeEmpty();
})->with([
    'tanpa header waktu' => [['omit' => ['HTTP_X_TIMESTAMP']]],
    'tanpa header tanda tangan' => [['omit' => ['HTTP_X_SIGNATURE']]],
    'tanda tangan salah' => [['signature' => str_repeat('a', 64)]],
    'tanda tangan berformat salah' => [['signature' => 'bukan-heksadesimal']],
    'tanda tangan kosong' => [['signature' => '']],
    'kunci lain' => [['secret' => 'kunci-lain-yang-tidak-dikenal']],
    'isi diubah' => [['signed_body' => '{"event":"message.final"}']],
    'terlambat 301 detik' => [['offset' => -301]],
    'terlalu awal 301 detik' => [['offset' => 301]],
    'waktu bukan angka' => [['timestamp' => 'kemarin']],
    'waktu kosong' => [['timestamp' => '']],
    'ditandatangani untuk metode lain' => [['signed_method' => 'GET']],
    'ditandatangani untuk jalur lain' => [['signed_path' => '/internal/whatsapp/lain']],
]);

it('PK-44.5, 12/backend §1: bentuk lama (waktu + isi, tanpa metode dan jalur) ditolak tanpa cadangan', function () {
    $body = json_encode(eventPayload(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    $timestamp = (string) now()->getTimestamp();

    $response = postEventBody($this, $body, EVT_PATH, ['timestamp' => $timestamp, 'signature' => hash_hmac('sha256', $timestamp.'.'.$body, EVT_SECRET)]);

    $response->assertUnauthorized()->assertExactJson(['error_code' => 'invalid_signature']);
    expect(eventRows())->toBeEmpty();
});

it('PK-44.5, 12/backend §1: tanda tangan untuk /internal/whatsapp/events yang dikirim ke alamat dengan query ditolak', function () {
    $response = postEvent($this, null, EVT_PATH.'?x=1', ['signed_path' => EVT_PATH]);

    $response->assertUnauthorized()->assertExactJson(['error_code' => 'invalid_signature']);
    expect(eventRows())->toBeEmpty();
});

it('PK-44.5, 04-security-privacy.md §Service WhatsApp: kunci bersama kosong menolak semua laporan, juga yang ditandatangani dengan kunci kosong', function (?string $secret) {
    config(['services.whatsapp.secret' => $secret]);

    $response = postEvent($this, null, EVT_PATH, ['secret' => (string) $secret]);

    $response->assertUnauthorized()->assertExactJson(['error_code' => 'invalid_signature']);
    expect(eventRows())->toBeEmpty();
})->with(['kosong' => [''], 'tidak diatur' => [null]]);

it('PK-44.5, 12/backend §1: selisih waktu tepat 300 detik diterima, ke depan maupun ke belakang', function (int $offset) {
    $response = postEvent($this, null, EVT_PATH, ['offset' => $offset]);

    $response->assertNoContent();
    expect(eventRows())->toHaveCount(1);
})->with(['300 detik lalu' => [-300], '300 detik lagi' => [300]]);

it('PK-44.5, 12/backend §1: vektor contoh: rahasia contoh-kunci-bersama, waktu 1800000000, GET /internal/queue?sender=branch:3, tanpa isi', function () {
    $signature = WhatsappSignature::compute('contoh-kunci-bersama', '1800000000', 'GET', '/internal/queue?sender=branch:3', '');

    expect($signature)->toBe('5653c0e067aa880e97b02ec7fa56edcabfa00126e6e42c8b2bd5acbe8e9c125e');
});

it('PK-44.5, 12/backend §1: laporan ditandatangani persis seperti layanan (POST, jalur dan query mentah dari alamat laporan) diterima', function (string $uri) {
    $response = postEvent($this, null, $uri);

    $response->assertNoContent();
    expect(eventRows())->toHaveCount(1);
})->with(['tanpa query' => [EVT_PATH], 'dengan query ter-encode' => [EVT_PATH.'?site=a%3Ab&x=%2F']]);

it('PK-44.5, 04-security-privacy.md §Service WhatsApp: tanda tangan diperiksa sebelum isi: isi tak sah dengan tanda tangan salah dijawab 401, bukan 422', function () {
    $response = postEvent($this, eventPayload(['event' => 'lain']), EVT_PATH, ['signature' => str_repeat('b', 64)]);

    $response->assertUnauthorized()->assertExactJson(['error_code' => 'invalid_signature']);
});

it('PK-44.5, 12/backend §1: isi tidak sah ditolak 422 JSON tanpa memantulkan nilai dan tidak ada yang tersimpan', function (string $field, mixed $value) {
    $response = postEvent($this, eventPayload([$field => $value]));

    $response->assertUnprocessable();
    expect($response->headers->get('Content-Type'))->toContain('application/json');
    if (is_string($value) && $value !== '') {
        expect($response->getContent())->not->toContain($value);
    }
    expect($response->json())->toHaveKey('error_code')->and(eventRows())->toBeEmpty();
})->with([
    'event lain' => ['event', 'message.lain'],
    'event bukan teks' => ['event', 1],
    'request_id bukan UUID' => ['request_id', 'bukan-uuid-rahasia'],
    'request_id kosong' => ['request_id', ''],
    'kind tak dikenal' => ['kind', 'sms-rahasia'],
    'sender tak dikenal' => ['sender', 'utama-rahasia'],
    'sender cabang tanpa angka' => ['sender', 'branch:abc'],
    'sender cabang kosong' => ['sender', 'branch:'],
    'sender cabang negatif' => ['sender', 'branch:-3'],
    'sender cabang nol' => ['sender', 'branch:0'],
    'phone bukan 62' => ['phone', '081234567890'],
    'phone berhuruf' => ['phone', '62abc4567890'],
    'phone terlalu pendek' => ['phone', '62123'],
    'phone terlalu panjang' => ['phone', '62123456789012345'],
    'state belum final' => ['state', 'queued'],
    'state sedang dikirim' => ['state', 'attempted'],
    'state tak dikenal' => ['state', 'terkirim-rahasia'],
    'attempts negatif' => ['attempts', -1],
    'attempts 256' => ['attempts', 256],
    'attempts pecahan' => ['attempts', 1.5],
    'attempts teks' => ['attempts', 'dua'],
    'error_code berhuruf besar' => ['error_code', 'Send_Failed'],
    'error_code 51 karakter' => ['error_code', str_repeat('a', 51)],
    'error_code berangka' => ['error_code', 'kode_123'],
    'final_at bukan tanggal' => ['final_at', 'kemarin-rahasia'],
    'final_at tanpa zona UTC' => ['final_at', '2026-12-18 09:01:00'],
    'final_at zona lain' => ['final_at', '2026-12-18T09:01:00.000+07:00'],
]);

it('PK-44.5, 12/backend §1: kolom wajib yang hilang ditolak 422', function (string $field) {
    $payload = eventPayload();
    unset($payload[$field]);

    postEvent($this, $payload)->assertUnprocessable();

    expect(eventRows())->toBeEmpty();
})->with(['event', 'request_id', 'kind', 'sender', 'phone', 'state', 'attempts', 'error_code', 'final_at']);

it('PK-44.5: isi bukan JSON atau kosong ditolak 422', function (string $body) {
    postEventBody($this, $body)->assertUnprocessable();

    expect(eventRows())->toBeEmpty();
})->with(['kosong' => [''], 'bukan JSON' => ['bukan json'], 'larik kosong' => ['[]']]);

it('PK-44.5, 04-security-privacy.md §Privasi (WhatsApp): isi pesan dan kolom asing di laporan tidak disimpan', function () {
    $response = postEvent($this, eventPayload([
        'body' => 'ISI-PESAN-RAHASIA', 'message' => 'PESAN-LAIN-RAHASIA', 'otp' => '482913', 'password' => 'SANDI-RAHASIA', 'jid' => 'AKUN-RAHASIA@s.whatsapp.net',
    ]));

    $response->assertNoContent();
    $stored = json_encode((array) DB::table('whatsapp_delivery_attempts')->first(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    expect($stored)->not->toContain('ISI-PESAN-RAHASIA')->not->toContain('PESAN-LAIN-RAHASIA')->not->toContain('482913')
        ->not->toContain('SANDI-RAHASIA')->not->toContain('AKUN-RAHASIA');
});

it('PK-44.5, 12/data §1: baris tersimpan hanya memuat kolom yang ditetapkan data.md', function () {
    postEvent($this)->assertNoContent();

    expect(array_keys((array) DB::table('whatsapp_delivery_attempts')->first()))->toEqualCanonicalizing([
        'id', 'otp_challenge_id', 'kind', 'sender', 'destination_masked', 'request_id', 'attempt_number', 'delivery_state', 'error_code', 'created_at', 'updated_at',
    ]);
});

it('PK-44.5, 04-security-privacy.md §Privasi (WhatsApp): nomor lengkap tidak ada di baris tersimpan', function () {
    postEvent($this)->assertNoContent();

    $stored = json_encode((array) DB::table('whatsapp_delivery_attempts')->first(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    expect($stored)->not->toContain(EVT_PHONE)->not->toContain('81234567890');
});

it('PK-44.5, 04-security-privacy.md §Privasi (WhatsApp): nomor lengkap tidak ada di jawaban pada laporan yang sah', function () {
    $response = postEvent($this);

    expect($response->getContent())->not->toContain(EVT_PHONE);
});

it('PK-44.5, 04-security-privacy.md §Privasi (WhatsApp): nomor lengkap tidak ada di log pada laporan yang sah dan yang ditolak', function () {
    $logged = [];
    captureLogs($logged);

    postEvent($this)->assertNoContent();
    postEvent($this, eventPayload(['state' => 'queued']))->assertUnprocessable();
    postEvent($this, null, EVT_PATH, ['signature' => str_repeat('a', 64)])->assertUnauthorized();

    expect(implode("\n", $logged))->not->toContain(EVT_PHONE);
});

it('PK-44.5, 04-security-privacy.md §Privasi (WhatsApp): saat penyimpanan gagal, nomor lengkap tidak ada di log', function () {
    config(['app.debug' => false]);
    failEventStorage();
    $logged = [];
    captureLogs($logged);

    postEvent($this);

    expect($logged)->not->toBeEmpty()->and(implode("\n", $logged))->not->toContain(EVT_PHONE)->not->toContain('81234567890');
});

it('PK-44.5, 04-security-privacy.md §Privasi (WhatsApp): saat penyimpanan gagal, nomor lengkap tidak ada di jawaban', function () {
    config(['app.debug' => false]);
    failEventStorage();

    $response = postEvent($this);

    expect($response->getStatusCode())->toBe(500)->and($response->getContent())->not->toContain(EVT_PHONE);
});

it('PK-44.5, 12/data §1: saat penyimpanan gagal, tidak ada catatan tersimpan', function () {
    config(['app.debug' => false]);
    $restore = failEventStorage();

    postEvent($this);
    $restore();

    expect(eventRows())->toBeEmpty();
});

it('PK-44.5, 04-security-privacy.md §Auth: penerima tanpa sesi, cookie, dan CSRF', function () {
    $response = postEvent($this);

    $response->assertNoContent();
    expect($response->headers->getCookies())->toBeEmpty()->and($response->headers->has('Set-Cookie'))->toBeFalse();
});

it('PK-44.5, 12/backend §1: GET ke alamat laporan dijawab 405 walau ditandatangani sah untuk GET', function () {
    $timestamp = (string) now()->getTimestamp();
    $signature = hash_hmac('sha256', implode('.', [$timestamp, 'GET', EVT_PATH, '']), EVT_SECRET);

    $this->call('GET', EVT_PATH, [], [], [], ['HTTP_X_TIMESTAMP' => $timestamp, 'HTTP_X_SIGNATURE' => $signature])->assertStatus(405);

    expect(eventRows())->toBeEmpty();
});

it('PK-44.5, 12/backend §1: semua status akhir diterima dengan kode galatnya, percobaan 0 untuk pesan yang ditutup sebelum dikirim', function (string $state, ?string $errorCode, int $attempts) {
    postEvent($this, eventPayload(['state' => $state, 'error_code' => $errorCode, 'attempts' => $attempts]))->assertNoContent();

    $row = WhatsappDeliveryAttempt::query()->sole();
    expect($row->delivery_state->value)->toBe($state)->and($row->error_code)->toBe($errorCode)->and($row->attempt_number)->toBe($attempts);
})->with([
    'diterima' => ['accepted_by_client', null, 1],
    'gagal' => ['failed', 'send_failed', 3],
    'terputus' => ['connection_disconnected', 'disconnected', 2],
    'ditutup sebelum dikirim' => ['failed', 'session_deleted', 0],
    'percobaan maksimum kolom' => ['failed', 'send_timeout', 255],
]);

it('PK-44.5, 12/backend §1: kind otp diterima sebagai catatan tanpa tantangan OTP', function () {
    postEvent($this, eventPayload(['kind' => 'otp', 'sender' => 'main']))->assertNoContent();

    $row = WhatsappDeliveryAttempt::query()->sole();
    expect($row->kind->value)->toBe('otp')->and($row->sender)->toBe('main')->and($row->otp_challenge_id)->toBeNull();
});

it('PK-44.5, 12/data §1: laporan terlambat dua jam dicatat dengan waktu laporan layanan (final_at), bukan waktu diterima', function () {
    $this->travelTo(Carbon::parse('2026-12-18 11:01:30', 'UTC'));

    postEvent($this)->assertNoContent();

    expect(WhatsappDeliveryAttempt::query()->sole()->created_at->toDateTimeString())->toBe('2026-12-18 09:01:00');
});

it('PK-44.5, 12/backend §1: sender cabang diterima hanya menurut bentuknya, tanpa mencocokkan daftar cabang', function () {
    postEvent($this, eventPayload(['sender' => 'branch:99999']))->assertNoContent();

    expect(WhatsappDeliveryAttempt::query()->sole()->sender)->toBe('branch:99999');
});
