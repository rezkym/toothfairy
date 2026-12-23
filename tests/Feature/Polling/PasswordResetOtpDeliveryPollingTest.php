<?php

use App\Http\Requests\Auth\VerifyPasswordResetOtpRequest;
use App\Models\OtpChallenge;
use App\Models\User;
use App\Support\OtpResendCooldown;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;

/*
| Rute cek hasil kirim OTP pemulihan password (D-804, D-809, D-811). Harapan dari: domains/12-whatsapp-service/spec.md §4.11 butir 4–6,
| 04-security-privacy.md §Polling dan §Privasi (OTP), 02-architecture.md §Polling, keputusan user 18 Des 2026 (B1–B3).
| Kasus batas: spec tukang 2 G5-otp §5 (nomor kasus di judul).
*/

const POLL_OTP_WA_URL = 'http://whatsapp.test:3001';
const POLL_OTP_PHONE = '6281234567890';

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-18 10:00:00', 'UTC'));
    config(['services.whatsapp.url' => POLL_OTP_WA_URL, 'services.whatsapp.secret' => 'rahasia-uji-otp-cek']);
    Http::preventStrayRequests();
    $this->statusResponse = fn (Request $request) => whatsappMessageNotFound();
    Http::fake([
        POLL_OTP_WA_URL.'/internal/sessions' => fn () => whatsappMainSessionResponse(['connection' => 'connected']),
        POLL_OTP_WA_URL.'/internal/messages' => fn (Request $request) => whatsappEnqueueAccepted($request),
        POLL_OTP_WA_URL.'/internal/messages/*' => fn (Request $request) => ($this->statusResponse)($request),
    ]);
    Queue::fake();
});

/** Nomor terdaftar meminta kode: OTP masuk antrean, sesi `password_reset` berisi `delivery` = sending. */
function pollOtpRegisteredRequest(): void
{
    User::factory()->create(['phone' => POLL_OTP_PHONE]);
    test()->from(route('password.request'))
        ->post(route('password.otp.request'), ['phone' => POLL_OTP_PHONE])
        ->assertRedirect(route('password.otp.verify'));
}

function pollOtpCheck(string $query = ''): TestResponse
{
    return test()->getJson(route('polling.password-reset.otp-delivery').$query);
}

it('kasus 8, D-809: penilaian nomor terdaftar menurut status pesan di antrean dan lama menunggu', function (?string $state, int $seconds, string $expected) {
    pollOtpRegisteredRequest();
    $this->statusResponse = match ($state) {
        null => fn () => whatsappMessageNotFound(),
        'tak terjangkau' => fn () => Http::failedConnection(),
        default => fn (Request $request) => whatsappMessageStatus($request, $state),
    };

    $this->travel($seconds)->seconds();

    pollOtpCheck()->assertOk()->assertExactJson(['state' => $expected]);
    expect(whatsappStatusRequestIds())->toBe([session('password_reset.request_id')]);
})->with([
    'accepted_by_client' => ['accepted_by_client', 5, 'sent'],
    'failed' => ['failed', 5, 'failed'],
    'connection_disconnected' => ['connection_disconnected', 5, 'failed'],
    'tidak dikenal layanan (404)' => [null, 5, 'failed'],
    'queued di 59 detik' => ['queued', 59, 'sending'],
    'queued di 60 detik' => ['queued', 60, 'failed'],
    'attempted di 59 detik' => ['attempted', 59, 'sending'],
    'attempted di 60 detik' => ['attempted', 60, 'failed'],
    'accepted_by_client di 75 detik' => ['accepted_by_client', 75, 'sent'],
    'layanan tak terjangkau di 30 detik' => ['tak terjangkau', 30, 'sending'],
    'layanan tak terjangkau di 60 detik' => ['tak terjangkau', 60, 'failed'],
]);

it('kasus 8, D-809: sebelum 5 detik hasil tetap sedang dikirim tanpa menghubungi layanan', function () {
    pollOtpRegisteredRequest();
    $this->statusResponse = fn (Request $request) => whatsappMessageStatus($request, 'accepted_by_client');

    $this->travel(4)->seconds();

    pollOtpCheck()->assertOk()->assertExactJson(['state' => 'sending']);
    expect(whatsappStatusRequestIds())->toBe([]);
});

it('kasus 10, D-804, P5: tanpa sesi pemulihan atau dengan sesi tidak lengkap rute cek mengarah ke Lupa password', function (?array $session) {
    if ($session !== null) {
        $this->withSession(['password_reset' => $session]);
    }

    pollOtpCheck()->assertRedirect(route('password.request'));
    Http::assertNothingSent();
})->with([
    'tanpa sesi' => [null],
    'bentuk lama tanpa request_id' => [['phone' => POLL_OTP_PHONE, 'requested_at' => 1797588000]],
    'delivery tak dikenal' => [['phone' => POLL_OTP_PHONE, 'requested_at' => 1797588000, 'request_id' => '0b7f5a5e-3c1d-4f2a-9e8b-2f6a1c9d7e40', 'delivery' => 'queued']],
]);

it('kasus 10, D-804: pengguna yang sudah login dialihkan oleh guest', function () {
    $this->actingAs(User::factory()->withCurrentConsent()->create());

    pollOtpCheck()->assertRedirect(route('dashboard'));
});

it('kasus 10, D-804, D-811: request_id di query diabaikan; rute cek menilai sesi sendiri dan menjawab hanya kunci state', function () {
    pollOtpRegisteredRequest();
    $this->travel(6)->seconds();

    pollOtpCheck('?request_id=4a1c2b3d-0000-4000-8000-000000000001&phone=6281111111111')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertExactJson(['state' => 'failed']);

    expect(whatsappStatusRequestIds())->toBe([session('password_reset.request_id')]);
});

it('kasus 10, D-804, 04-security-privacy.md §Pembatas laju: permintaan ke-121 dalam satu menit dari IP yang sama ditolak 429', function () {
    pollOtpRegisteredRequest();
    expect(config('clinic.polling_requests_per_minute'))->toBe(120);

    for ($attempt = 0; $attempt < 120; $attempt++) {
        pollOtpCheck()->assertOk();
    }

    pollOtpCheck()->assertTooManyRequests();
});

it('kasus 11 dan 17, D-804, D-820: rute cek hanya menulis hasil beku ke sesi pemanggil sendiri — isi sesi pemulihan lain, tantangan, audit, dan pembatas OTP tidak berubah', function () {
    pollOtpRegisteredRequest();
    $this->statusResponse = fn (Request $request) => whatsappMessageStatus($request, 'accepted_by_client');
    $this->travel(6)->seconds();
    $snapshot = fn (): array => [
        'password_reset' => Arr::except(session('password_reset'), ['delivery_result']),
        'otp_challenges' => DB::table('otp_challenges')->get()->toJson(),
        'activity_log' => DB::table('activity_log')->count(),
        'jeda kirim ulang' => OtpResendCooldown::remainingSeconds(POLL_OTP_PHONE),
        'permintaan per jam' => OtpResendCooldown::acceptedRequests(POLL_OTP_PHONE),
        'sisa percobaan' => RateLimiter::remaining(
            VerifyPasswordResetOtpRequest::throttleKey(POLL_OTP_PHONE, session('password_reset.requested_at')),
            config('clinic.otp_max_attempts'),
        ),
    ];
    $before = $snapshot();

    pollOtpCheck()->assertOk()->assertExactJson(['state' => 'sent']);
    pollOtpCheck()->assertOk()->assertExactJson(['state' => 'sent']);

    expect($snapshot())->toBe($before)
        ->and(session('password_reset.delivery_result'))->toBe('sent')
        ->and(OtpChallenge::query()->count())->toBe(1);
});

it('kasus 14, 04-security-privacy.md §Privasi (OTP): jawaban rute cek dan log tanpa nomor, kode, isi pesan, atau request_id', function (string $state) {
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        $logged[] = $event->message.' '.json_encode($event->context);
    });
    pollOtpRegisteredRequest();
    $this->statusResponse = fn (Request $request) => whatsappMessageStatus($request, $state);
    $message = whatsappEnqueuedMessages()[0]['message'];
    $secrets = [
        'nomor lengkap' => POLL_OTP_PHONE,
        'nomor tampil' => '0812 3456 7890',
        'kode' => whatsappLastEnqueuedOtp(),
        'isi pesan' => $message,
        'request_id' => session('password_reset.request_id'),
    ];

    $answers = [];
    foreach ([0, 6] as $seconds) {
        $this->travel($seconds)->seconds();
        $answers[] = pollOtpCheck()->assertOk()->getContent();
    }
    $places = ['jawaban rute cek' => implode(PHP_EOL, $answers), 'log' => implode(PHP_EOL, $logged)];

    foreach ($secrets as $what => $secret) {
        foreach ($places as $where => $content) {
            // Rahasia ($what) tidak boleh muncul di tempat ($where) ini.
            expect($content)->not->toContain($secret);
        }
    }
})->with(['accepted_by_client', 'queued', 'failed']);
