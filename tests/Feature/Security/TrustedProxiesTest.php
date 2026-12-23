<?php

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

/*
| Alamat asli pengunjung hanya dari perantara tepercaya yang didaftarkan lewat env TRUSTED_PROXIES.
| Harapan dari: 04-security-privacy.md §Alamat asli pengunjung, 07-environments.md §Alamat asli pengunjung di belakang perantara,
| 07-environments-env.md (TRUSTED_PROXIES), keputusan D-472, D-553, D-589.
*/

const TRUSTED_PROXIES_TEST_PATH = '/_uji/alamat-pengunjung';

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-12-13 10:00:00', 'UTC'));
    Route::get(TRUSTED_PROXIES_TEST_PATH, fn (Request $request): string => (string) $request->ip());
});

afterEach(function () {
    Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);
});

/**
 * Memuat ulang config/trustedproxy.php dengan nilai env sementara; `null` berarti variabel tidak diisi.
 * Repository env Laravel immutable (variabel dari .env, phpunit.xml, atau env job CI tidak bisa ditimpa lewat
 * Env::getRepository()), jadi ketiga sumber yang dibaca env() dikosongkan dan diisi langsung lalu dipulihkan
 * (pola 06-testing-konvensi.md §Test konfigurasi; sama dengan test D-53 di ClinicConfigTest).
 */
function trustedProxiesConfigFor(?string $env): array
{
    $name = 'TRUSTED_PROXIES';
    $previousEnv = array_key_exists($name, $_ENV) ? $_ENV[$name] : null;
    $previousServer = array_key_exists($name, $_SERVER) ? $_SERVER[$name] : null;
    $previousPutenv = getenv($name);

    unset($_ENV[$name], $_SERVER[$name]);
    putenv($name);

    if ($env !== null) {
        $_ENV[$name] = $env;
        $_SERVER[$name] = $env;
        putenv("{$name}={$env}");
    }

    try {
        return (require config_path('trustedproxy.php'))['proxies'];
    } finally {
        unset($_ENV[$name], $_SERVER[$name]);
        putenv($name);

        if ($previousEnv !== null) {
            $_ENV[$name] = $previousEnv;
        }
        if ($previousServer !== null) {
            $_SERVER[$name] = $previousServer;
        }
        if ($previousPutenv !== false) {
            putenv("{$name}={$previousPutenv}");
        }
    }
}

function trustedProxiesVisitorIp(string $sender, ?string $forwardedFor): string
{
    $headers = $forwardedFor === null ? [] : ['X-Forwarded-For' => $forwardedFor];

    return test()->withServerVariables(['REMOTE_ADDR' => $sender])
        ->withHeaders($headers)
        ->get(TRUSTED_PROXIES_TEST_PATH)
        ->assertOk()
        ->getContent();
}

function trustedProxiesOtpRequest(string $phone, string $sender, string $forwardedFor): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => $sender])
        ->withHeaders(['X-Forwarded-For' => $forwardedFor])
        ->from(route('password.request'))
        ->post(route('password.otp.request'), ['phone' => $phone]);
}

it('D-472, D-553, D-589: daftar kosong mengabaikan X-Forwarded-For palsu dari alamat mana pun', function (string $sender) {
    config(['trustedproxy.proxies' => []]);

    expect(trustedProxiesVisitorIp($sender, '203.0.113.7'))->toBe($sender);
})->with([
    'alamat publik' => ['198.51.100.20'],
    'alamat jaringan Docker' => ['172.18.0.1'],
    'alamat loopback' => ['127.0.0.1'],
]);

it('D-553, D-589: perantara terdaftar (alamat tunggal) meneruskan alamat klien lewat X-Forwarded-For', function () {
    config(['trustedproxy.proxies' => ['198.51.100.20']]);

    expect(trustedProxiesVisitorIp('198.51.100.20', '203.0.113.7'))->toBe('203.0.113.7');
});

it('D-553, D-589: perantara terdaftar lewat CIDR (IPv4 dan IPv6) meneruskan alamat klien', function (string $sender, string $client) {
    config(['trustedproxy.proxies' => ['172.16.0.0/12', '2001:db8::/32']]);

    expect(trustedProxiesVisitorIp($sender, $client))->toBe($client);
})->with([
    'IPv4' => ['172.18.0.1', '203.0.113.7'],
    'IPv6' => ['2001:db8::1', '203.0.113.8'],
]);

it('D-472, D-553: daftar terisi tetapi pengirim tidak terdaftar, X-Forwarded-For diabaikan', function () {
    config(['trustedproxy.proxies' => ['198.51.100.20']]);

    expect(trustedProxiesVisitorIp('198.51.100.99', '203.0.113.7'))->toBe('198.51.100.99');
});

it('D-553, 04-security-privacy.md §Alamat asli pengunjung: header palsu di kiri rantai tidak mengalahkan alamat yang ditambahkan perantara', function () {
    config(['trustedproxy.proxies' => ['198.51.100.20']]);

    expect(trustedProxiesVisitorIp('198.51.100.20', '192.0.2.99, 203.0.113.7'))->toBe('203.0.113.7');
});

it('D-553, D-589: nilai wildcard di env tidak membuat pengirim tak terdaftar dipercaya', function (string $env) {
    config(['trustedproxy.proxies' => trustedProxiesConfigFor($env)]);

    expect(trustedProxiesVisitorIp('198.51.100.99', '203.0.113.7'))->toBe('198.51.100.99');
})->with([
    'bintang' => ['*'],
    'dua bintang' => ['**'],
    'REMOTE_ADDR (setara bintang di Laravel)' => ['REMOTE_ADDR'],
    'bintang bersama alamat sah' => ['*, 198.51.100.20'],
    'CIDR IPv4 /0' => ['0.0.0.0/0'],
    'CIDR IPv6 /0' => ['::/0'],
    'CIDR /0 bersama alamat sah' => ['0.0.0.0/0, 198.51.100.20'],
    'CIDR IPv4 /00' => ['0.0.0.0/00'],
    'CIDR IPv4 /0.0' => ['0.0.0.0/0.0'],
    'CIDR IPv4 /-0' => ['0.0.0.0/-0'],
]);

it('D-589: nilai wildcard bersama alamat sah hanya membuang wildcard dan mempertahankan alamat sah', function () {
    config(['trustedproxy.proxies' => trustedProxiesConfigFor('*, 198.51.100.20')]);

    expect(trustedProxiesVisitorIp('198.51.100.20', '203.0.113.7'))->toBe('203.0.113.7');
});

it('D-589: TRUSTED_PROXIES dipisah koma (boleh dengan spasi) menjadi array alamat dan CIDR', function (?string $env, array $expected) {
    expect(trustedProxiesConfigFor($env))->toBe($expected);
})->with([
    'tidak diisi' => [null, []],
    'kosong' => ['', []],
    'hanya spasi dan koma' => [' , ,', []],
    'satu entri' => ['198.51.100.20', ['198.51.100.20']],
    'beberapa entri dengan spasi' => ['10.0.0.1, 172.16.0.0/12 , 2001:db8::/32', ['10.0.0.1', '172.16.0.0/12', '2001:db8::/32']],
    'wildcard dibuang' => ['*,**,REMOTE_ADDR,10.0.0.1', ['10.0.0.1']],
    'CIDR /0 dibuang' => ['0.0.0.0/0,::/0,10.0.0.1', ['10.0.0.1']],
    'netmask nol bentuk lain dibuang' => ['0.0.0.0/00,0.0.0.0/0.0,0.0.0.0/-0,10.0.0.1', ['10.0.0.1']],
    'netmask sah dipertahankan' => ['10.0.0.0/10, 192.0.2.0/30', ['10.0.0.0/10', '192.0.2.0/30']],
]);

it('D-472, D-553, D-589: pembatas otp-request per IP tidak dapat dilewati dengan mengganti X-Forwarded-For dari sumber tak tepercaya', function () {
    config(['trustedproxy.proxies' => ['198.51.100.20'], 'services.whatsapp.url' => 'http://whatsapp.test:3001', 'services.whatsapp.secret' => 'rahasia-uji']);
    Http::preventStrayRequests();
    Http::fake([
        'http://whatsapp.test:3001/internal/sessions' => whatsappMainSessionResponse(['connection' => 'connected']),
        // Nomor tak terdaftar memeriksa kesiapan antrean layanan (D-810); 404 = antrean siap.
        'http://whatsapp.test:3001/internal/messages/*' => whatsappMessageNotFound(),
    ]);
    Queue::fake();

    foreach (range(1, config('clinic.otp_requests_per_hour')) as $attempt) {
        trustedProxiesOtpRequest('0812345600'.sprintf('%02d', $attempt), '198.51.100.99', "203.0.113.{$attempt}")
            ->assertSessionHasNoErrors();
    }

    trustedProxiesOtpRequest('081234560099', '198.51.100.99', '203.0.113.200')
        ->assertSessionHasErrors('throttle');
});

it('D-553, D-589: perantara terdaftar memberi tiap klien jatah pembatas sendiri (bukti daftar benar-benar dipakai)', function () {
    config(['trustedproxy.proxies' => ['198.51.100.20'], 'services.whatsapp.url' => 'http://whatsapp.test:3001', 'services.whatsapp.secret' => 'rahasia-uji']);
    Http::preventStrayRequests();
    Http::fake([
        'http://whatsapp.test:3001/internal/sessions' => whatsappMainSessionResponse(['connection' => 'connected']),
        // Nomor tak terdaftar memeriksa kesiapan antrean layanan (D-810); 404 = antrean siap.
        'http://whatsapp.test:3001/internal/messages/*' => whatsappMessageNotFound(),
    ]);
    Queue::fake();

    foreach (range(1, config('clinic.otp_requests_per_hour') + 1) as $attempt) {
        trustedProxiesOtpRequest('0812345601'.sprintf('%02d', $attempt), '198.51.100.20', "203.0.113.{$attempt}")
            ->assertSessionHasNoErrors();
    }
});
