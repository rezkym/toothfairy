<?php

use App\Enums\AccountStatus;
use App\Enums\OtpStatus;
use App\Enums\SystemSettingKey;
use App\Models\OtpChallenge;
use App\Models\SystemSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Hasil kirim OTP pemulihan password lewat antrean layanan WhatsApp (PK-44.6 = PK-17b). Harapan dari:
| domains/12-whatsapp-service/spec.md §4.11 butir 3–8, domains/01-auth-account/spec.md §Pemulihan dengan Kode OTP dan ui.md §4–5,
| 04-security-privacy.md §Privasi (OTP), keputusan user 18 Des 2026 (B1–B3) dan keputusan paket D-803, D-805, D-807, D-809, D-810, D-814, D-817.
| Kasus batas: spec tukang 2 G5-otp §5 (nomor kasus di judul).
*/

const DELIVERY_WA_URL = 'http://whatsapp.test:3001';
const DELIVERY_PHONE = '6281234567890';
const DELIVERY_OTHER_PHONE = '6281298765432';
const DELIVERY_DISPLAY_PHONE = '0812 3456 7890';

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-12-18 10:00:00', 'UTC'));
    config(['services.whatsapp.url' => DELIVERY_WA_URL, 'services.whatsapp.secret' => 'rahasia-uji-otp-kirim']);
    Http::preventStrayRequests();
    $this->enqueueResponse = fn (Request $request) => whatsappEnqueueAccepted($request);
    $this->statusResponse = fn (Request $request) => whatsappMessageNotFound();
    $this->sessionsResponse = fn () => whatsappMainSessionResponse(['connection' => 'connected']);
    Http::fake([
        DELIVERY_WA_URL.'/internal/sessions' => fn () => ($this->sessionsResponse)(),
        DELIVERY_WA_URL.'/internal/messages' => fn (Request $request) => ($this->enqueueResponse)($request),
        DELIVERY_WA_URL.'/internal/messages/*' => fn (Request $request) => ($this->statusResponse)($request),
    ]);
    Queue::fake();
});

function deliveryRequest(string $phone = DELIVERY_PHONE, string $ip = '10.0.0.1'): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])
        ->from(route('password.request'))
        ->post(route('password.otp.request'), ['phone' => $phone]);
}

/** @return array<string, mixed> props halaman `auth/verify-otp` */
function deliveryVerifyProps(): array
{
    $props = [];
    test()->get(route('password.otp.verify'))->assertOk()
        ->assertInertia(function (Assert $page) use (&$props): void {
            $page->component('auth/verify-otp', false);
            $props = $page->toArray()['props'];
        });

    return $props;
}

function deliveryPoll(): TestResponse
{
    return test()->getJson(route('polling.password-reset.otp-delivery'));
}

/** Nomor terdaftar (tantangan dan pesan masuk antrean) atau tidak terdaftar (cek kesiapan antrean) meminta kode. */
function deliveryStart(bool $registered): void
{
    if ($registered) {
        User::factory()->create(['phone' => DELIVERY_PHONE]);
    }

    deliveryRequest()->assertRedirect(route('password.otp.verify'));
}

/** @return list<string> metode dan jalur tiap permintaan ke layanan yang terekam, berurutan, tanpa nilai `request_id` */
function deliveryServiceCalls(): array
{
    return Http::recorded()
        ->map(fn (array $pair): string => $pair[0]->method().' '.preg_replace(
            '#/internal/messages/[^/]+$#',
            '/internal/messages/{request_id}',
            (string) parse_url($pair[0]->url(), PHP_URL_PATH),
        ))
        ->values()
        ->all();
}

/** Jawaban layanan yang tidak sah atau tak terjangkau (WhatsappServiceUnavailable di klien). */
dataset('layanan galat', [
    'queue_unavailable 503' => [fn () => fn () => Http::response(['error_code' => 'queue_unavailable'], 503)],
    'gagal sambung' => [fn () => fn () => Http::failedConnection()],
]);

/** Jawaban antrean yang gagal menurut domains/12-whatsapp-service/backend.md §7 A dan klien (WhatsappServiceUnavailable). */
dataset('gagal antre', [
    'queue_unavailable 503' => [fn () => fn () => Http::response(['error_code' => 'queue_unavailable'], 503)],
    'gagal sambung' => [fn () => fn () => Http::failedConnection()],
    'tanda tangan ditolak 401' => [fn () => fn () => Http::response(['error_code' => 'invalid_signature'], 401)],
    'jawaban tak dikenal' => [fn () => fn () => Http::response(['state' => 'queued'], 202)],
]);

it('kasus 3, domains/12-whatsapp-service/spec.md §4.11 butir 3, D-805: nomor terdaftar → tepat satu pesan otp dari nomor utama berisi nama klinik dan kode yang cocok dengan hash, tanpa job', function () {
    User::factory()->create(['phone' => DELIVERY_PHONE]);

    deliveryRequest('0812 3456 7890')
        ->assertRedirect(route('password.otp.verify'))
        ->assertSessionHasNoErrors();

    $messages = whatsappEnqueuedMessages();
    $otp = whatsappLastEnqueuedOtp();
    $challenge = OtpChallenge::query()->sole();

    expect($messages)->toHaveCount(1)
        ->and($messages[0]['kind'])->toBe('otp')
        ->and($messages[0]['sender'])->toBe('main')
        ->and($messages[0]['phone'])->toBe(DELIVERY_PHONE)
        ->and(Str::isUuid($messages[0]['request_id']))->toBeTrue()
        ->and($messages[0]['request_id'])->toBe(session('password_reset.request_id'))
        ->and($messages[0]['message'])->toBe(trans('otp.message', [
            'clinic' => config('app.name'),
            'code' => $otp,
            'minutes' => config('clinic.otp_valid_minutes'),
        ]))
        ->and(Hash::check($otp, $challenge->otp_hash))->toBeTrue()
        ->and(session('password_reset.delivery'))->toBe('sending')
        ->and(whatsappStatusRequestIds())->toBe([]);
    Queue::assertNothingPushed();
});

it('kasus 4, D-807, D-809: antrean gagal menerima OTP nomor terdaftar → tantangan tetap sah, hasil gagal tampil setelah 5 detik tanpa panggilan cek', function (Closure $failure) {
    User::factory()->create(['phone' => DELIVERY_PHONE]);
    $this->enqueueResponse = $failure;

    deliveryRequest()->assertRedirect(route('password.otp.verify'));

    expect(OtpChallenge::query()->sole()->status)->toBe(OtpStatus::Pending)
        ->and(session('password_reset.delivery'))->toBe('failed');

    $this->travel(4)->seconds();
    expect(deliveryVerifyProps()['otpDelivery'])->toBe(['state' => 'sending']);
    $this->travel(1)->seconds();
    expect(deliveryVerifyProps()['otpDelivery'])->toBe(['state' => 'failed'])
        ->and(whatsappStatusRequestIds())->toBe([]);
})->with('gagal antre');

it('kasus 5 dan 7, D-810, D-817: nomor tak terdaftar atau akun nonaktif dengan antrean siap → tanpa pesan, satu cek kesiapan untuk request_id sendiri, hasil terkirim setelah 5 detik dengan dua panggilan yang sama dengan nomor terdaftar (status request_id lalu sesi nomor utama) tiap penilaian', function (bool $inactive) {
    if ($inactive) {
        User::factory()->create(['phone' => DELIVERY_PHONE, 'account_status' => AccountStatus::Inactive]);
    }

    deliveryRequest()->assertRedirect(route('password.otp.verify'));

    expect(whatsappEnqueuedMessages())->toBe([])
        ->and(whatsappStatusRequestIds())->toBe([session('password_reset.request_id')])
        ->and(Str::isUuid(session('password_reset.request_id')))->toBeTrue()
        ->and(session('password_reset.delivery'))->toBe('sent')
        ->and(OtpChallenge::query()->count())->toBe(0);
    $calls = Http::recorded()->count();

    $this->travel(4)->seconds();
    expect(deliveryVerifyProps()['otpDelivery'])->toBe(['state' => 'sending']);
    deliveryPoll()->assertExactJson(['state' => 'sending']);
    expect(Http::recorded()->count())->toBe($calls);
    $this->travel(1)->seconds();
    expect(deliveryVerifyProps()['otpDelivery'])->toBe(['state' => 'sent']);
    deliveryPoll()->assertExactJson(['state' => 'sent']);

    expect(Http::recorded()->count())->toBe($calls + 4)
        ->and(array_slice(deliveryServiceCalls(), $calls))->toBe([
            'GET /internal/messages/{request_id}', 'GET /internal/sessions',
            'GET /internal/messages/{request_id}', 'GET /internal/sessions',
        ]);
})->with(['tak terdaftar' => false, 'akun nonaktif' => true]);

it('kasus 6, D-810: nomor tak terdaftar dan antrean tidak siap → hasil gagal setelah 5 detik', function (Closure $status) {
    $this->statusResponse = $status;

    deliveryRequest()->assertRedirect(route('password.otp.verify'));

    expect(session('password_reset.delivery'))->toBe('failed');
    $this->travel(5)->seconds();
    expect(deliveryVerifyProps()['otpDelivery'])->toBe(['state' => 'failed']);
})->with([
    'queue_unavailable 503' => [fn () => fn () => Http::response(['error_code' => 'queue_unavailable'], 503)],
    'gagal sambung' => [fn () => fn () => Http::failedConnection()],
    'pesan dikenal layanan' => [fn () => fn (Request $request) => whatsappMessageStatus($request, 'queued')],
]);

it('kasus 9, 12/spec §4.11 butir 6, D-810: jawaban rute cek identik dan props verifikasi berkunci sama untuk pasangan terdaftar dan tak terdaftar', function (string $pair) {
    /** @return array{polls: list<array{int, string|null, string}>, keys: list<string>, delivery: mixed} */
    $observe = function (bool $registered, string $phone, string $ip) use ($pair): array {
        $this->travelTo(CarbonImmutable::parse('2026-12-18 10:00:00', 'UTC'));
        $this->flushSession();
        if ($registered) {
            User::factory()->create(['phone' => $phone]);
        }
        if ($pair === 'sukses') {
            $this->enqueueResponse = fn (Request $request) => whatsappEnqueueAccepted($request);
            $this->statusResponse = fn (Request $request) => $registered
                ? whatsappMessageStatus($request, 'accepted_by_client')
                : whatsappMessageNotFound();
        } else {
            $this->enqueueResponse = fn () => Http::response(['error_code' => 'queue_unavailable'], 503);
            $this->statusResponse = fn () => Http::response(['error_code' => 'queue_unavailable'], 503);
        }

        deliveryRequest($phone, $ip)->assertRedirect(route('password.otp.verify'));

        $polls = [];
        foreach ([0, 4, 2] as $seconds) {
            $this->travel($seconds)->seconds();
            $response = deliveryPoll();
            $polls[] = [$response->status(), $response->headers->get('Content-Type'), $response->getContent()];
        }
        $props = deliveryVerifyProps();
        $keys = array_keys($props);
        sort($keys);

        return ['polls' => $polls, 'keys' => $keys, 'delivery' => $props['otpDelivery']];
    };

    $registered = $observe(true, DELIVERY_PHONE, '10.0.0.1');
    $unregistered = $observe(false, DELIVERY_OTHER_PHONE, '10.0.0.2');

    expect($registered)->toBe($unregistered)
        ->and($registered['delivery'])->toBe(['state' => $pair === 'sukses' ? 'sent' : 'failed']);
})->with(['sukses', 'gagal']);

it('kasus 12, D-803: permintaan baru setelah jeda membuat tantangan lama kedaluwarsa, sesi memegang request_id baru, dan kode lama ditolak', function () {
    User::factory()->create(['phone' => DELIVERY_PHONE]);
    $this->statusResponse = fn (Request $request) => whatsappMessageStatus($request, 'accepted_by_client');

    deliveryRequest();
    $firstRequestId = session('password_reset.request_id');
    $firstOtp = whatsappLastEnqueuedOtp();

    $this->travel(config('clinic.otp_resend_seconds')[0])->seconds();
    deliveryRequest()->assertRedirect(route('password.otp.verify'));
    $secondRequestId = session('password_reset.request_id');

    $this->travel(6)->seconds();
    deliveryPoll()->assertExactJson(['state' => 'sent']);

    expect(OtpChallenge::query()->orderBy('id')->pluck('status')->all())->toBe([OtpStatus::Expired, OtpStatus::Pending])
        ->and($secondRequestId)->not->toBe($firstRequestId)
        ->and(whatsappStatusRequestIds())->toBe([$secondRequestId]);

    $this->from(route('password.otp.verify'))
        ->post(route('password.otp.verify.store'), ['code' => $firstOtp])
        ->assertSessionHasErrors(['code' => trans('otp.code_invalid')]);
});

it('kasus 14, 04-security-privacy.md §Privasi (OTP): nomor, kode, isi pesan, dan request_id tidak ada di props, respons, log, maupun activity_log', function (string $scenario) {
    if ($scenario !== 'tak terdaftar') {
        User::factory()->create(['phone' => DELIVERY_PHONE]);
    }
    if ($scenario === 'gagal antre') {
        $this->enqueueResponse = fn () => Http::response(['error_code' => 'queue_unavailable'], 503);
    }
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        $logged[] = $event->message.' '.json_encode($event->context);
    });

    $request = deliveryRequest();
    $verify = $this->get(route('password.otp.verify'));
    $this->travel(6)->seconds();
    $verifyLater = $this->get(route('password.otp.verify'));

    $message = whatsappEnqueuedMessages()[0]['message'] ?? null;
    $secrets = array_filter([
        'nomor lengkap' => DELIVERY_PHONE,
        'nomor tampil' => DELIVERY_DISPLAY_PHONE,
        'kode' => $message === null ? null : whatsappLastEnqueuedOtp(),
        'isi pesan' => $message,
        'request_id' => session('password_reset.request_id'),
    ]);
    $places = [
        'respons minta' => $request->getContent(),
        'halaman verifikasi' => $verify->getContent(),
        'halaman verifikasi 6 detik' => $verifyLater->getContent(),
        'log' => implode(PHP_EOL, $logged),
        'activity_log.properties' => DB::table('activity_log')->pluck('properties')->toJson(),
    ];

    expect($secrets)->toHaveKey('request_id');
    foreach ($secrets as $what => $secret) {
        foreach ($places as $where => $content) {
            // Rahasia ($what) tidak boleh muncul di tempat ($where) ini.
            expect($content)->not->toContain($secret);
        }
    }
})->with(['terdaftar sukses', 'gagal antre', 'tak terdaftar']);

it('kasus 16, D-809: memuat ulang halaman verifikasi memberi otpDelivery yang sama dengan jawaban rute cek pada saat yang sama', function (string $state) {
    User::factory()->create(['phone' => DELIVERY_PHONE]);
    $this->statusResponse = fn (Request $request) => whatsappMessageStatus($request, $state);

    deliveryRequest();
    $this->travel(6)->seconds();

    $polled = deliveryPoll()->assertOk()->json();
    expect(deliveryVerifyProps()['otpDelivery'])->toBe($polled)
        ->and($polled)->toBe(['state' => match ($state) {
            'accepted_by_client' => 'sent',
            'queued' => 'sending',
            default => 'failed',
        }]);
})->with(['accepted_by_client', 'queued', 'failed']);

it('domains/01-auth-account/ui.md §5, D-814: props verifikasi memuat otpDelivery dan kontak bantuan klinik', function (?string $phone, ?string $hours) {
    if ($phone !== null) {
        SystemSetting::factory()->create(['key' => SystemSettingKey::HelpContactPhone->value, 'value' => $phone]);
    }
    if ($hours !== null) {
        SystemSetting::factory()->create(['key' => SystemSettingKey::HelpContactHours->value, 'value' => $hours]);
    }
    User::factory()->create(['phone' => DELIVERY_PHONE]);

    deliveryRequest();
    $props = deliveryVerifyProps();

    expect($props['otpDelivery'])->toBe(['state' => 'sending'])
        ->and($props['helpContact'])->toBe(['help_contact_phone' => $phone, 'help_contact_hours' => $hours])
        ->and(array_keys($props))->not->toContain('requestId')
        ->not->toContain('request_id')
        ->not->toContain('delivery')
        ->not->toContain('phone')
        ->not->toContain('otp');
})->with([
    'tanpa kontak' => [null, null],
    'nomor dan jam' => ['+62 21-555 0101', 'Senin–Jumat 08.00–16.00'],
]);

it('P5, D-805: sesi pemulihan lama atau tidak lengkap mengarahkan halaman verifikasi ke Lupa password', function (array $session) {
    $this->withSession(['password_reset' => $session])
        ->get(route('password.otp.verify'))
        ->assertRedirect(route('password.request'));
})->with([
    'bentuk lama tanpa request_id' => [['phone' => DELIVERY_PHONE, 'requested_at' => 1797588000]],
    'tanpa delivery' => [['phone' => DELIVERY_PHONE, 'requested_at' => 1797588000, 'request_id' => '0b7f5a5e-3c1d-4f2a-9e8b-2f6a1c9d7e40']],
    'delivery tak dikenal' => [['phone' => DELIVERY_PHONE, 'requested_at' => 1797588000, 'request_id' => '0b7f5a5e-3c1d-4f2a-9e8b-2f6a1c9d7e40', 'delivery' => 'queued']],
]);

it('D-817, D-819, A-t1, 12/spec §4.11 butir 3 dan 6: sesudah 5 detik dan juga sesudah batas tunggu nomor terdaftar dan tak terdaftar menjalankan permintaan layanan yang sama (jumlah, metode, jalur, urutan) pada rute cek dan props verifikasi, dan menjawab sama', function (string $via, int $seconds) {
    $observe = function (bool $registered, string $phone, string $ip) use ($via, $seconds): array {
        $this->travelTo(CarbonImmutable::parse('2026-12-18 10:00:00', 'UTC'));
        $this->flushSession();
        $this->statusResponse = fn (Request $request) => $registered
            ? whatsappMessageStatus($request, 'accepted_by_client')
            : whatsappMessageNotFound();
        if ($registered) {
            User::factory()->create(['phone' => $phone]);
        }
        deliveryRequest($phone, $ip)->assertRedirect(route('password.otp.verify'));

        $this->travel($seconds)->seconds();
        $before = count(deliveryServiceCalls());
        $answer = $via === 'rute cek' ? deliveryPoll()->assertOk()->json() : deliveryVerifyProps()['otpDelivery'];

        return ['answer' => $answer, 'calls' => array_slice(deliveryServiceCalls(), $before)];
    };

    $registered = $observe(true, DELIVERY_PHONE, '10.0.0.1');
    $unregistered = $observe(false, DELIVERY_OTHER_PHONE, '10.0.0.2');

    expect($registered['answer'])->toBe(['state' => 'sent'])
        ->and($unregistered['answer'])->toBe(['state' => 'sent'])
        ->and($registered['calls'])->toBe(['GET /internal/messages/{request_id}', 'GET /internal/sessions'])
        ->and($unregistered['calls'])->toBe($registered['calls']);
})->with(['rute cek', 'props verifikasi'])->with(['di 6 detik' => 6, 'di 61 detik' => 61]);

it('D-817, A-t2, kasus batas: antrean atau layanan galat sesudah permintaan → nomor terdaftar dan tak terdaftar sama-sama sedang mengirim sampai 59 detik dan gagal di 60 detik', function (bool $registered, Closure $failure) {
    deliveryStart($registered);
    $this->statusResponse = $failure;

    $this->travel(6)->seconds();
    $before = count(deliveryServiceCalls());
    deliveryPoll()->assertExactJson(['state' => 'sending']);
    expect(array_slice(deliveryServiceCalls(), $before))->toBe(['GET /internal/messages/{request_id}', 'GET /internal/sessions']);
    expect(deliveryVerifyProps()['otpDelivery'])->toBe(['state' => 'sending']);
    $this->travel(53)->seconds();
    deliveryPoll()->assertExactJson(['state' => 'sending']);
    $this->travel(1)->seconds();
    deliveryPoll()->assertExactJson(['state' => 'failed']);
    expect(deliveryVerifyProps()['otpDelivery'])->toBe(['state' => 'failed']);
})->with([
    'terdaftar' => true,
    'tak terdaftar' => false,
])->with('layanan galat');

it('D-821, A-t3: saat nomor utama putus sesudah permintaan, hanya status pesan menentukan hasil nomor tak terdaftar', function (string $connection, bool $statusFails) {
    deliveryStart(false);
    $this->sessionsResponse = fn () => whatsappMainSessionResponse(['connection' => $connection]);
    if ($statusFails) {
        $this->statusResponse = fn () => Http::failedConnection();
    }

    $this->travel(6)->seconds();
    $expected = ['state' => $statusFails ? 'sending' : 'sent'];
    deliveryPoll()->assertExactJson($expected);
    expect(deliveryVerifyProps()['otpDelivery'])->toBe($expected);
})->with([
    'disconnected' => ['disconnected', false],
    'needs_pairing' => ['needs_pairing', false],
    'disconnected dan status pesan galat' => ['disconnected', true],
    'needs_pairing dan status pesan galat' => ['needs_pairing', true],
]);

it('D-817, A-t3: nomor utama putus sesudah permintaan tidak mengubah nomor terdaftar yang pesannya masih antre', function () {
    deliveryStart(true);
    $this->statusResponse = fn (Request $request) => whatsappMessageStatus($request, 'queued');
    $this->sessionsResponse = fn () => whatsappMainSessionResponse(['connection' => 'disconnected']);

    $this->travel(6)->seconds();

    deliveryPoll()->assertExactJson(['state' => 'sending']);
});

it('D-817, A-t4: sesi nomor utama galat tidak mengubah hasil nomor terdaftar, dan menjalankan panggilan yang sama dengan nomor tak terdaftar', function (Closure $failure) {
    deliveryStart(true);
    $this->statusResponse = fn (Request $request) => whatsappMessageStatus($request, 'accepted_by_client');
    $this->sessionsResponse = $failure;
    $this->travel(6)->seconds();
    $before = count(deliveryServiceCalls());

    deliveryPoll()->assertExactJson(['state' => 'sent']);

    expect(array_slice(deliveryServiceCalls(), $before))->toBe(['GET /internal/messages/{request_id}', 'GET /internal/sessions']);
})->with('layanan galat');

it('D-817, 12/spec §4.11 butir 5: nomor tak terdaftar dengan request_id yang dikenal layanan → sedang mengirim sampai batas tunggu, lalu gagal', function () {
    deliveryStart(false);
    $this->statusResponse = fn (Request $request) => whatsappMessageStatus($request, 'queued');

    $this->travel(6)->seconds();
    deliveryPoll()->assertExactJson(['state' => 'sending']);
    $this->travel(53)->seconds();
    deliveryPoll()->assertExactJson(['state' => 'sending']);
    $this->travel(1)->seconds();
    deliveryPoll()->assertExactJson(['state' => 'failed']);
});

it('D-821, C-t3: sesi nomor utama galat dan status pesan 404 menghasilkan terkirim sejak detik kelima untuk nomor tak terdaftar', function (Closure $failure) {
    deliveryStart(false);
    $this->sessionsResponse = $failure;

    $this->travel(5)->seconds();
    deliveryPoll()->assertExactJson(['state' => 'sent']);
    $this->travel(1)->seconds();
    deliveryPoll()->assertExactJson(['state' => 'sent']);
    $this->travel(53)->seconds();
    deliveryPoll()->assertExactJson(['state' => 'sent']);
    expect(deliveryVerifyProps()['otpDelivery'])->toBe(['state' => 'sent']);
    $this->travel(1)->seconds();
    deliveryPoll()->assertExactJson(['state' => 'sent']);
    expect(deliveryVerifyProps()['otpDelivery'])->toBe(['state' => 'sent']);
    $this->travel(15)->seconds();
    deliveryPoll()->assertExactJson(['state' => 'sent']);
})->with('layanan galat');

it('D-819, C-t3: nomor tak terdaftar dengan status request_id galat sesudah batas tunggu → gagal, apa pun status nomor utama', function (string $connection, Closure $failure) {
    deliveryStart(false);
    $this->statusResponse = $failure;
    $this->sessionsResponse = fn () => whatsappMainSessionResponse(['connection' => $connection]);

    $this->travel(61)->seconds();

    deliveryPoll()->assertExactJson(['state' => 'failed']);
    expect(deliveryVerifyProps()['otpDelivery'])->toBe(['state' => 'failed']);
})->with(['connected', 'disconnected', 'needs_pairing'])->with('layanan galat');

it('D-819, C-t1: nomor tak terdaftar yang nomor utamanya putus sesudah batas tunggu (61 detik) → terkirim karena status request_id 404, lewat rute cek dan props verifikasi', function (string $connection, string $via) {
    deliveryStart(false);
    $this->sessionsResponse = fn () => whatsappMainSessionResponse(['connection' => $connection]);

    $this->travel(61)->seconds();
    $before = count(deliveryServiceCalls());
    $answer = $via === 'rute cek' ? deliveryPoll()->assertOk()->json() : deliveryVerifyProps()['otpDelivery'];

    expect($answer)->toBe(['state' => 'sent'])
        ->and(array_slice(deliveryServiceCalls(), $before))->toBe(['GET /internal/messages/{request_id}', 'GET /internal/sessions']);
})->with(['disconnected', 'needs_pairing'])->with(['rute cek', 'props verifikasi']);

it('D-821, C-t2: nomor utama putus dan status pesan 404 mengunci hasil terkirim di 59 detik hingga lewat batas tunggu', function (string $connection) {
    expect(config('clinic.otp_delivery_wait_seconds'))->toBe(60);
    deliveryStart(false);
    $this->sessionsResponse = fn () => whatsappMainSessionResponse(['connection' => $connection]);

    $this->travel(59)->seconds();
    deliveryPoll()->assertExactJson(['state' => 'sent']);
    expect(deliveryVerifyProps()['otpDelivery'])->toBe(['state' => 'sent']);
    $this->travel(1)->seconds();
    deliveryPoll()->assertExactJson(['state' => 'sent']);
    expect(deliveryVerifyProps()['otpDelivery'])->toBe(['state' => 'sent']);
    $this->travel(15)->seconds();
    deliveryPoll()->assertExactJson(['state' => 'sent']);
})->with(['disconnected', 'needs_pairing']);

it('D-819, C-t4: nomor terdaftar yang pesannya sudah diterima klien tetap terkirim walau nomor utama putus, di dalam batas tunggu (6 detik) maupun sesudahnya (61 detik)', function (string $connection, int $seconds) {
    deliveryStart(true);
    $this->statusResponse = fn (Request $request) => whatsappMessageStatus($request, 'accepted_by_client');
    $this->sessionsResponse = fn () => whatsappMainSessionResponse(['connection' => $connection]);

    $this->travel($seconds)->seconds();

    deliveryPoll()->assertExactJson(['state' => 'sent']);
    expect(deliveryVerifyProps()['otpDelivery'])->toBe(['state' => 'sent']);
})->with(['disconnected', 'needs_pairing'])->with(['di 6 detik' => 6, 'di 61 detik' => 61]);

/** Jawaban penilaian hasil kirim lewat rute cek atau props halaman verifikasi. */
function deliveryAnswer(string $via): array
{
    return $via === 'rute cek' ? deliveryPoll()->assertOk()->json() : deliveryVerifyProps()['otpDelivery'];
}

it('D-821, D-t1, E-t3: kegagalan pesan terdaftar atau galat status sampai batas tunggu untuk nomor tak terdaftar tetap terkunci setelah pulih', function (bool $registered, string $via) {
    deliveryStart($registered);
    $this->statusResponse = fn (Request $request) => $registered
        ? whatsappMessageStatus($request, 'connection_disconnected')
        : Http::failedConnection();
    $this->sessionsResponse = fn () => whatsappMainSessionResponse(['connection' => 'disconnected']);

    $this->travel(6)->seconds();
    if (! $registered) {
        expect(deliveryAnswer($via))->toBe(['state' => 'sending']);
        $this->travel(53)->seconds();
        expect(deliveryAnswer($via))->toBe(['state' => 'sending'])
            ->and(session('password_reset'))->not->toHaveKey('delivery_result');
        $this->travel(1)->seconds();
    }
    expect(deliveryAnswer($via))->toBe(['state' => 'failed'])
        ->and(session('password_reset.delivery_result'))->toBe('failed');

    $this->sessionsResponse = fn () => whatsappMainSessionResponse(['connection' => 'connected']);
    $this->statusResponse = fn (Request $request) => $registered
        ? whatsappMessageStatus($request, 'accepted_by_client')
        : whatsappMessageNotFound();
    $this->travel(10)->seconds();

    expect(deliveryAnswer($via))->toBe(['state' => 'failed'])
        ->and(session('password_reset.delivery_result'))->toBe('failed');
})->with(['terdaftar' => true, 'tak terdaftar' => false])->with(['rute cek', 'props verifikasi']);

it('D-821, D-820, D-t2: hasil yang sudah beku tidak berubah sesudah batas tunggu, apa pun jawaban layanan berikutnya', function (string $scenario, string $via) {
    $registered = $scenario === 'terdaftar sent lalu layanan galat';
    deliveryStart($registered);
    $this->statusResponse = fn (Request $request) => $registered
        ? whatsappMessageStatus($request, 'accepted_by_client')
        : whatsappMessageNotFound();
    $this->sessionsResponse = fn () => whatsappMainSessionResponse([
        'connection' => $scenario === 'tak terdaftar failed lalu pulih' ? 'disconnected' : 'connected',
    ]);
    $frozen = $scenario === 'tak terdaftar failed lalu pulih' ? 'failed' : 'sent';

    if ($frozen === 'failed') {
        $this->statusResponse = fn () => Http::failedConnection();
        $this->travel(60)->seconds();
    } else {
        $this->travel(6)->seconds();
    }
    expect(deliveryAnswer($via))->toBe(['state' => $frozen]);

    if ($scenario === 'terdaftar sent lalu layanan galat') {
        $this->statusResponse = fn () => Http::failedConnection();
        $this->sessionsResponse = fn () => Http::failedConnection();
    } else {
        $this->statusResponse = fn () => whatsappMessageNotFound();
        $connection = $scenario === 'tak terdaftar failed lalu pulih' ? 'connected' : 'disconnected';
        $this->sessionsResponse = fn () => whatsappMainSessionResponse(['connection' => $connection]);
    }
    $this->travel($frozen === 'failed' ? 1 : 55)->seconds();

    expect(deliveryAnswer($via))->toBe(['state' => $frozen]);
    $this->travel(30)->seconds();
    expect(deliveryAnswer($via))->toBe(['state' => $frozen]);
})->with([
    'tak terdaftar failed lalu pulih',
    'tak terdaftar sent lalu nomor utama putus',
    'terdaftar sent lalu layanan galat',
])->with(['rute cek', 'props verifikasi']);

it('D-820, D-t3, 12/spec §4.11 butir 4 dan 6: jumlah, jenis, dan urutan panggilan ke layanan sama untuk nomor terdaftar dan tak terdaftar sebelum dan sesudah hasil beku', function () {
    $observe = function (bool $registered, string $phone, string $ip): array {
        $this->travelTo(CarbonImmutable::parse('2026-12-18 10:00:00', 'UTC'));
        $this->flushSession();
        $start = now()->getTimestamp();
        $this->statusResponse = fn (Request $request) => $registered
            ? whatsappMessageStatus($request, now()->getTimestamp() - $start < 10 ? 'queued' : 'accepted_by_client')
            : whatsappMessageNotFound();
        if ($registered) {
            User::factory()->create(['phone' => $phone]);
        }
        deliveryRequest($phone, $ip)->assertRedirect(route('password.otp.verify'));

        $steps = [];
        foreach ([6, 6, 8, 41] as $index => $seconds) {
            $this->travel($seconds)->seconds();
            $before = count(deliveryServiceCalls());
            $answer = deliveryAnswer($index % 2 === 0 ? 'rute cek' : 'props verifikasi');
            $steps[] = ['answer' => $answer['state'], 'calls' => array_slice(deliveryServiceCalls(), $before)];
        }

        return ['steps' => $steps, 'frozen' => session('password_reset.delivery_result')];
    };

    $registered = $observe(true, DELIVERY_PHONE, '10.0.0.1');
    $unregistered = $observe(false, DELIVERY_OTHER_PHONE, '10.0.0.2');

    expect(array_column($registered['steps'], 'answer'))->toBe(['sending', 'sent', 'sent', 'sent'])
        ->and(array_column($unregistered['steps'], 'answer'))->toBe(['sent', 'sent', 'sent', 'sent'])
        ->and($registered['frozen'])->toBe('sent')
        ->and($unregistered['frozen'])->toBe('sent');
    foreach (array_keys($registered['steps']) as $index) {
        expect($registered['steps'][$index]['calls'])->toBe(['GET /internal/messages/{request_id}', 'GET /internal/sessions'])
            ->and($unregistered['steps'][$index]['calls'])->toBe($registered['steps'][$index]['calls']);
    }
});

it('D-820, D-t4: permintaan kode baru menghapus hasil beku sehingga hasil berikutnya dinilai lagi dari permintaan baru', function (bool $registered) {
    deliveryStart($registered);
    $this->statusResponse = fn (Request $request) => $registered
        ? whatsappMessageStatus($request, 'accepted_by_client')
        : whatsappMessageNotFound();
    $this->travel(6)->seconds();
    deliveryPoll()->assertExactJson(['state' => 'sent']);
    expect(session('password_reset.delivery_result'))->toBe('sent');
    $firstRequestId = session('password_reset.request_id');

    $this->statusResponse = fn (Request $request) => $registered
        ? whatsappMessageStatus($request, 'failed')
        : Http::failedConnection();
    $this->travel(config('clinic.otp_resend_seconds')[0])->seconds();
    deliveryRequest()->assertRedirect(route('password.otp.verify'));

    expect(session('password_reset.request_id'))->not->toBe($firstRequestId)
        ->and(session()->has('password_reset.delivery_result'))->toBeFalse();
    $this->travel(6)->seconds();
    deliveryPoll()->assertExactJson(['state' => 'failed']);
    expect(session('password_reset.delivery_result'))->toBe('failed');
})->with(['terdaftar' => true, 'tak terdaftar' => false]);

it('D-820, D-t4: permintaan yang gagal cek awal tidak menyentuh sesi, hasil beku tetap menempel pada request_id lamanya', function () {
    deliveryStart(true);
    $this->statusResponse = fn (Request $request) => whatsappMessageStatus($request, 'accepted_by_client');
    $this->travel(6)->seconds();
    deliveryPoll()->assertExactJson(['state' => 'sent']);
    $session = session('password_reset');
    expect($session['delivery_result'])->toBe('sent');

    $this->sessionsResponse = fn () => whatsappMainSessionResponse(['connection' => 'disconnected']);
    $this->travel(config('clinic.otp_resend_seconds')[0])->seconds();
    deliveryRequest()->assertRedirect(route('password.request'));

    expect(session('password_reset'))->toBe($session);
});

it('D-820, D-t5, 04-security-privacy.md §Privasi (OTP): hasil beku tidak ada di props, respons rute cek, atau log; props dan respons tetap hanya state', function (bool $registered) {
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        $logged[] = $event->message.' '.json_encode($event->context);
    });
    deliveryStart($registered);
    $this->statusResponse = fn (Request $request) => $registered
        ? whatsappMessageStatus($request, 'accepted_by_client')
        : whatsappMessageNotFound();
    $this->travel(6)->seconds();

    $poll = deliveryPoll()->assertOk()->assertExactJson(['state' => 'sent']);
    $props = deliveryVerifyProps();
    expect(session('password_reset.delivery_result'))->toBe('sent')
        ->and($props['otpDelivery'])->toBe(['state' => 'sent'])
        ->and(json_encode($props))->not->toContain('delivery_result')->not->toContain('deliveryResult')
        ->and($poll->getContent())->not->toContain('delivery_result')
        ->and(implode(PHP_EOL, $logged))->not->toContain('delivery_result');
})->with(['terdaftar' => true, 'tak terdaftar' => false]);

it('D-820, D-t7, D-805: menulis hasil beku hanya menambah kunci delivery_result dan tidak mengubah phone, requested_at, request_id, atau delivery', function (string $via) {
    deliveryStart(false);
    $before = session('password_reset');
    $this->travel(6)->seconds();

    deliveryAnswer($via);

    expect($before)->not->toHaveKey('delivery_result')
        ->and(session('password_reset'))->toBe([...$before, 'delivery_result' => 'sent']);
})->with(['rute cek', 'props verifikasi']);

it('D-821, E-t1: status pesan 404 untuk nomor tak terdaftar mengunci hasil terkirim walau nomor utama bermasalah', function (string $connection, int $seconds, string $via) {
    deliveryStart(false);
    $this->sessionsResponse = $connection === 'galat'
        ? fn () => Http::failedConnection()
        : fn () => whatsappMainSessionResponse(['connection' => $connection]);

    $this->travel($seconds)->seconds();
    expect(deliveryAnswer($via))->toBe(['state' => 'sent'])
        ->and(session('password_reset.delivery_result'))->toBe('sent');

    $this->statusResponse = fn () => Http::failedConnection();
    $this->travel(61 - $seconds)->seconds();
    deliveryPoll()->assertExactJson(['state' => 'sent']);
    expect(deliveryVerifyProps()['otpDelivery'])->toBe(['state' => 'sent'])
        ->and(session('password_reset.delivery_result'))->toBe('sent');
})->with(['disconnected', 'needs_pairing', 'galat'])->with([6, 59])->with(['rute cek', 'props verifikasi']);

it('D-821, E-t2: nomor utama putus sesudah pesan diterima, kedua jenis nomor mengunci hasil terkirim dengan panggilan yang sama', function () {
    User::factory()->create(['phone' => DELIVERY_PHONE]);
    $start = now();
    $calls = [];
    foreach ([DELIVERY_PHONE, DELIVERY_OTHER_PHONE] as $phone) {
        $this->flushSession();
        $this->travelTo($start);
        $this->sessionsResponse = fn () => whatsappMainSessionResponse(['connection' => 'connected']);
        $this->statusResponse = fn () => whatsappMessageNotFound();
        deliveryRequest($phone)->assertRedirect(route('password.otp.verify'));

        $this->travel(1)->seconds();
        if ($phone === DELIVERY_PHONE) {
            $this->statusResponse = fn (Request $request) => whatsappMessageStatus($request, 'accepted_by_client');
        }
        $this->travel(19)->seconds();
        $this->sessionsResponse = fn () => whatsappMainSessionResponse(['connection' => 'disconnected']);
        $this->travel(5)->seconds();

        $before = count(deliveryServiceCalls());
        deliveryPoll()->assertOk()->assertExactJson(['state' => 'sent']);
        expect(session('password_reset.delivery_result'))->toBe('sent');
        $this->statusResponse = fn () => Http::response(['error_code' => 'queue_unavailable'], 503);
        $this->travel(36)->seconds();
        expect(deliveryVerifyProps()['otpDelivery'])->toBe(['state' => 'sent'])
            ->and(session('password_reset.delivery_result'))->toBe('sent');
        $calls[] = array_slice(deliveryServiceCalls(), $before);
    }

    expect($calls[0])->toBe([
        'GET /internal/messages/{request_id}', 'GET /internal/sessions',
        'GET /internal/messages/{request_id}', 'GET /internal/sessions',
    ])->and($calls[1])->toBe($calls[0]);
});

it('D-821, E-t4: nilai delivery_result yang belum final atau tidak dikenal diganti hasil penilaian pertama', function (mixed $invalid, string $via) {
    deliveryStart(false);
    $this->withSession(['password_reset.delivery_result' => $invalid]);
    expect(session('password_reset.delivery_result'))->toBe($invalid);
    $this->sessionsResponse = fn () => Http::failedConnection();

    $this->travel(6)->seconds();
    expect(deliveryAnswer($via))->toBe(['state' => 'sent'])
        ->and(session('password_reset.delivery_result'))->toBe('sent');
})->with([
    'belum final' => ['sending'],
    'teks asing' => ['xyz'],
    'angka' => [1],
    'array' => [['failed']],
])->with(['rute cek', 'props verifikasi']);

it('D-948, D-807: waktu habis atau jawaban tak dikenal pada antrean OTP tidak diulang klien: tepat satu POST /internal/messages untuk nomor terdaftar', function (Closure $failure) {
    User::factory()->create(['phone' => DELIVERY_PHONE]);
    $this->enqueueResponse = $failure;

    deliveryRequest()->assertRedirect(route('password.otp.verify'));

    expect(array_count_values(deliveryServiceCalls())['POST /internal/messages'])->toBe(1);
})->with('gagal antre');
