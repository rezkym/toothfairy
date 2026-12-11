<?php

use App\Enums\OtpStatus;
use App\Enums\WhatsappDeliveryState;
use App\Integrations\WhatsappServiceClient;
use App\Jobs\SendPasswordResetOtp;
use App\Models\OtpChallenge;
use App\Models\User;
use App\Models\WhatsappDeliveryAttempt;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/*
| Job kirim OTP (MT-T7.3-01). Harapan dari: domains/01-auth-account/spec.md §Pemulihan dengan Kode OTP dan domains/12-whatsapp-service/backend.md §6 (maks 2 retry atas kegagalan sementara,
| kegagalan permanen tidak di-retry), domains/12-whatsapp-service/backend.md §6 (backoff 10 dtk, 30 dtk; teks pesan DL-34) dan §7
| (kegagalan sementara = disconnected/send_failed/send_timeout), domains/12-whatsapp-service/data.md §1 (request_id sama untuk
| semua percobaan, attempt_number 1..3, error_code tanpa OTP), 04-security-privacy.md §Privasi (OTP), domains/01-auth-account/tests.md §1 TC-32, keputusan D-199.
*/

const OTP_JOB_WA_URL = 'http://whatsapp.test:3001';
const OTP_JOB_SEND_URL = OTP_JOB_WA_URL.'/internal/messages/send-otp';
const OTP_JOB_CODE = '482913';
const OTP_JOB_REQUEST_ID = '0b7e3f52-6c1d-4a8e-9f21-3d5c8e7a1b40';

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-13 10:00:00', 'UTC'));
    config([
        'services.whatsapp.url' => OTP_JOB_WA_URL,
        'services.whatsapp.secret' => 'rahasia-uji-otp',
    ]);
    Http::preventStrayRequests();
    $this->challenge = OtpChallenge::factory()->for(User::factory()->create(['phone' => '6281234567890']))->create();
});

function otpJob(OtpChallenge $challenge): SendPasswordResetOtp
{
    return new SendPasswordResetOtp($challenge->id, OTP_JOB_REQUEST_ID, OTP_JOB_CODE);
}

/** Menjalankan satu percobaan (percobaan ke-`$attempt`) dan mengembalikan job untuk asersi release/fail. */
function otpRunAttempt(SendPasswordResetOtp $job, int $attempt = 1): SendPasswordResetOtp
{
    $job->withFakeQueueInteractions();
    $job->job->attempts = $attempt;
    $job->handle(app(WhatsappServiceClient::class));

    return $job;
}

/** @param array{0: int, 1: array<string, string>} $response */
function otpFakeSend(array $response): void
{
    Http::fake([OTP_JOB_SEND_URL => Http::response($response[1], $response[0])]);
}

it('OPS-03, domains/12-whatsapp-service/backend.md §6: job antrean terenkripsi, tries 3, backoff 10 lalu 30 detik', function () {
    $job = otpJob($this->challenge);

    expect($job)->toBeInstanceOf(ShouldQueue::class)
        ->toBeInstanceOf(ShouldBeEncrypted::class)
        ->and($job->tries())->toBe(3)
        ->and($job->backoff())->toBe([10, 30]);
});

it('DL-28, 04-security-privacy.md §Privasi (OTP): payload job di tabel jobs terenkripsi, OTP asli tidak terbaca', function () {
    config(['queue.default' => 'database']);

    dispatch(otpJob($this->challenge));

    $payload = DB::table('jobs')->sole()->payload;

    expect($payload)->not->toContain(OTP_JOB_CODE)
        ->and(DB::table('jobs')->sole()->queue)->toBe('otp');
});

it('AUTH-11, OPS-03: pesan memuat kode dengan teks draf DL-34 dan masa berlaku dari config', function () {
    config(['clinic.otp_valid_minutes' => 7, 'app.name' => 'Klinik Gigi Dr. Edrizal']);
    otpFakeSend([200, ['request_id' => OTP_JOB_REQUEST_ID, 'state' => 'accepted_by_client']]);

    otpRunAttempt(otpJob($this->challenge));

    Http::assertSent(function (Request $request): bool {
        $body = $request->data();

        return $request->url() === OTP_JOB_SEND_URL
            && $body['request_id'] === OTP_JOB_REQUEST_ID
            && $body['phone'] === '6281234567890'
            && $body['message'] === 'Kode pemulihan akun Klinik Gigi Dr. Edrizal: '.OTP_JOB_CODE.'. Berlaku 7 menit. Jangan berikan kode ini kepada siapa pun.';
    });
});

it('D-278 (3): nama klinik di pesan kode pemulihan mengikuti config app.name, bukan teks tertulis mati', function () {
    config(['app.name' => 'Klinik Uji Nama']);
    otpFakeSend([200, ['request_id' => OTP_JOB_REQUEST_ID, 'state' => 'accepted_by_client']]);

    otpRunAttempt(otpJob($this->challenge));

    Http::assertSent(fn (Request $request): bool => str_starts_with($request->data()['message'], 'Kode pemulihan akun Klinik Uji Nama: '.OTP_JOB_CODE.'.')
        && ! str_contains($request->data()['message'], 'Poli Gigi'));
});

it('OPS-03: accepted_by_client mencatat percobaan 1 dan selesai tanpa retry', function () {
    otpFakeSend([200, ['request_id' => OTP_JOB_REQUEST_ID, 'state' => 'accepted_by_client']]);

    $job = otpRunAttempt(otpJob($this->challenge));

    $job->assertNotReleased()->assertNotFailed();
    $attempt = WhatsappDeliveryAttempt::query()->sole();
    expect($attempt->otp_challenge_id)->toBe($this->challenge->id)
        ->and($attempt->request_id)->toBe(OTP_JOB_REQUEST_ID)
        ->and($attempt->attempt_number)->toBe(1)
        ->and($attempt->delivery_state)->toBe(WhatsappDeliveryState::AcceptedByClient)
        ->and($attempt->error_code)->toBeNull()
        ->and($this->challenge->refresh()->status)->toBe(OtpStatus::Pending);
});

it('AUTH-11, TC-32: kegagalan sementara di-retry dua kali dengan backoff 10 lalu 30 detik, percobaan ke-3 berhenti', function (int $status, array $body, WhatsappDeliveryState $state, string $errorCode) {
    otpFakeSend([$status, $body + ['request_id' => OTP_JOB_REQUEST_ID]]);
    $job = otpJob($this->challenge);

    otpRunAttempt($job, 1)->assertReleased(10)->assertNotFailed();
    otpRunAttempt($job, 2)->assertReleased(30)->assertNotFailed();
    otpRunAttempt($job, 3)->assertNotReleased()->assertNotFailed();

    $attempts = WhatsappDeliveryAttempt::query()->orderBy('attempt_number')->get();
    expect($attempts->pluck('attempt_number')->all())->toBe([1, 2, 3])
        ->and($attempts->pluck('request_id')->unique()->all())->toBe([OTP_JOB_REQUEST_ID])
        ->and($attempts->pluck('delivery_state')->unique()->all())->toBe([$state])
        ->and($attempts->pluck('error_code')->unique()->all())->toBe([$errorCode])
        ->and($this->challenge->refresh()->status)->toBe(OtpStatus::Pending);
    Http::assertSentCount(3);
})->with([
    'disconnected' => [503, ['state' => 'connection_disconnected', 'error_code' => 'disconnected'], WhatsappDeliveryState::ConnectionDisconnected, 'disconnected'],
    'send_failed' => [502, ['state' => 'failed', 'error_code' => 'send_failed'], WhatsappDeliveryState::Failed, 'send_failed'],
    'send_timeout' => [504, ['state' => 'failed', 'error_code' => 'send_timeout'], WhatsappDeliveryState::Failed, 'send_timeout'],
]);

it('domains/12-whatsapp-service/backend.md §7, TC-32: kegagalan permanen tidak di-retry, tercatat satu baris, tanpa fail()', function (int $status, array $body, WhatsappDeliveryState $state, string $errorCode) {
    otpFakeSend([$status, $body + ['request_id' => OTP_JOB_REQUEST_ID]]);

    $job = otpRunAttempt(otpJob($this->challenge));

    $job->assertNotReleased()->assertNotFailed();
    $attempt = WhatsappDeliveryAttempt::query()->sole();
    expect($attempt->attempt_number)->toBe(1)
        ->and($attempt->delivery_state)->toBe($state)
        ->and($attempt->error_code)->toBe($errorCode);
    Http::assertSentCount(1);
})->with([
    'needs_pairing' => [503, ['state' => 'connection_disconnected', 'error_code' => 'needs_pairing'], WhatsappDeliveryState::ConnectionDisconnected, 'needs_pairing'],
    'invalid_phone' => [422, ['state' => 'failed', 'error_code' => 'invalid_phone'], WhatsappDeliveryState::Failed, 'invalid_phone'],
    'invalid_message' => [422, ['state' => 'failed', 'error_code' => 'invalid_message'], WhatsappDeliveryState::Failed, 'invalid_message'],
    'internal_error' => [500, ['state' => 'failed', 'error_code' => 'internal_error'], WhatsappDeliveryState::Failed, 'internal_error'],
]);

it('D-199: layanan tidak terjangkau (connection_failed) dianggap sementara dan di-retry', function () {
    Http::fake([OTP_JOB_SEND_URL => Http::failedConnection()]);
    $job = otpJob($this->challenge);

    otpRunAttempt($job, 1)->assertReleased(10)->assertNotFailed();
    otpRunAttempt($job, 2)->assertReleased(30);
    otpRunAttempt($job, 3)->assertNotReleased()->assertNotFailed();

    $attempts = WhatsappDeliveryAttempt::query()->orderBy('attempt_number')->get();
    expect($attempts->pluck('attempt_number')->all())->toBe([1, 2, 3])
        ->and($attempts->pluck('delivery_state')->unique()->all())->toBe([WhatsappDeliveryState::Failed])
        ->and($attempts->pluck('error_code')->unique()->all())->toBe(['connection_failed']);
});

it('D-199: not_configured, invalid_signature, unexpected_response permanen: tercatat, tanpa retry', function (string $scenario, string $errorCode) {
    match ($scenario) {
        'not_configured' => config(['services.whatsapp.secret' => '']),
        'invalid_signature' => otpFakeSend([401, ['error_code' => 'invalid_signature']]),
        'unexpected_response' => otpFakeSend([404, ['error_code' => 'not_found']]),
    };

    $job = otpRunAttempt(otpJob($this->challenge));

    $job->assertNotReleased()->assertNotFailed();
    $attempt = WhatsappDeliveryAttempt::query()->sole();
    expect($attempt->delivery_state)->toBe(WhatsappDeliveryState::Failed)
        ->and($attempt->error_code)->toBe($errorCode)
        ->and($attempt->attempt_number)->toBe(1);
})->with([
    ['not_configured', 'not_configured'],
    ['invalid_signature', 'invalid_signature'],
    ['unexpected_response', 'unexpected_response'],
]);

it('A6: exception tak terduga tidak ditelan (dibiarkan naik agar Laravel menjalankan retry dan backoff)', function () {
    Http::fake([OTP_JOB_SEND_URL => fn () => throw new RuntimeException('bug')]);

    expect(fn () => otpRunAttempt(otpJob($this->challenge)))->toThrow(RuntimeException::class, 'bug');
    expect(WhatsappDeliveryAttempt::query()->count())->toBe(0);
});

it('domains/12-whatsapp-service/data.md §1: request_id sama di semua percobaan dan attempt_number naik, juga di request ke service', function () {
    Http::fakeSequence(OTP_JOB_SEND_URL)
        ->push(['request_id' => OTP_JOB_REQUEST_ID, 'state' => 'failed', 'error_code' => 'send_failed'], 502)
        ->push(['request_id' => OTP_JOB_REQUEST_ID, 'state' => 'accepted_by_client'], 200);
    $job = otpJob($this->challenge);

    otpRunAttempt($job, 1)->assertReleased(10);
    otpRunAttempt($job, 2)->assertNotReleased();

    $attempts = WhatsappDeliveryAttempt::query()->orderBy('attempt_number')->get();
    expect($attempts->pluck('attempt_number')->all())->toBe([1, 2])
        ->and($attempts->pluck('request_id')->unique()->all())->toBe([OTP_JOB_REQUEST_ID])
        ->and($attempts->pluck('delivery_state')->all())->toBe([WhatsappDeliveryState::Failed, WhatsappDeliveryState::AcceptedByClient]);
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => $request->data()['request_id'] === OTP_JOB_REQUEST_ID);
});

it('04-security-privacy.md §Privasi (OTP): baris percobaan, error_code, dan log tidak pernah memuat kode OTP', function () {
    Log::spy();
    Http::fakeSequence(OTP_JOB_SEND_URL)
        ->push(['request_id' => OTP_JOB_REQUEST_ID, 'state' => 'failed', 'error_code' => 'send_failed'], 502)
        ->push(['request_id' => OTP_JOB_REQUEST_ID, 'state' => 'accepted_by_client'], 200);
    $job = otpJob($this->challenge);

    otpRunAttempt($job, 1);
    otpRunAttempt($job, 2);

    expect(DB::table('whatsapp_delivery_attempts')->get()->toJson())->not->toContain(OTP_JOB_CODE)
        ->and(DB::table('activity_log')->get()->toJson())->not->toContain(OTP_JOB_CODE);
    Log::shouldNotHaveReceived('error');
    Log::shouldNotHaveReceived('warning');
});

it('AUTH-11: challenge bukan pending tidak dikirim (sudah diganti, dipakai, terkunci, atau terverifikasi)', function (OtpStatus $status) {
    $this->challenge->update(['status' => $status]);

    $job = otpRunAttempt(otpJob($this->challenge));

    $job->assertNotReleased()->assertNotFailed();
    Http::assertNothingSent();
    expect(WhatsappDeliveryAttempt::query()->count())->toBe(0);
})->with([OtpStatus::Expired, OtpStatus::Used, OtpStatus::Locked, OtpStatus::Verified]);

it('AUTH-11: challenge yang sudah lewat masa berlaku (tepat pada expires_at) tidak dikirim', function () {
    $this->challenge->update(['expires_at' => now()]);

    $job = otpRunAttempt(otpJob($this->challenge));

    $job->assertNotReleased()->assertNotFailed();
    Http::assertNothingSent();
    expect(WhatsappDeliveryAttempt::query()->count())->toBe(0);
});

it('AUTH-11: satu detik sebelum expires_at masih dikirim', function () {
    $this->challenge->update(['expires_at' => now()->addSecond()]);
    otpFakeSend([200, ['request_id' => OTP_JOB_REQUEST_ID, 'state' => 'accepted_by_client']]);

    otpRunAttempt(otpJob($this->challenge));

    Http::assertSentCount(1);
});
