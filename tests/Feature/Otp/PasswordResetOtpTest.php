<?php

use App\Actions\Otp\RequestPasswordResetOtp;
use App\Enums\AccountStatus;
use App\Enums\OtpStatus;
use App\Jobs\SendPasswordResetOtp;
use App\Models\OtpChallenge;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/*
| Bagian "minta OTP" alur lupa password (MT-T7.3-01). Harapan dari: PRD §5.7 (butir 2, 4, 7), AUTH-10, AUTH-11,
| 03-system-design.md §5.6, 07-security.md §3 dan §7, 08-testing.md TC-33, serta keputusan D-199.
| Bagian verifikasi OTP dan reset password ditambahkan MT-T7.3-02 ke file ini (harapan bagian ini tidak diubah).
*/

const OTP_TEST_WA_URL = 'http://whatsapp.test:3001';
const OTP_TEST_PHONE = '6281234567890';
const OTP_TEST_MASKED_PHONE = '0812••••7890';
const OTP_TEST_NEUTRAL_MESSAGE = 'Jika nomor terdaftar, kode dikirim lewat WhatsApp.';

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-11-13 10:00:00', 'UTC'));
    config([
        'services.whatsapp.url' => OTP_TEST_WA_URL,
        'services.whatsapp.secret' => 'rahasia-uji-otp',
    ]);
    Http::preventStrayRequests();
    $this->healthResponse = fn () => Http::response(['connection' => 'connected']);
    Http::fake([OTP_TEST_WA_URL.'/internal/health' => fn () => ($this->healthResponse)()]);
    Queue::fake();
});

function otpRequest(string $phone = OTP_TEST_PHONE, string $ip = '10.0.0.1'): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])
        ->from(route('password.request'))
        ->post(route('password.otp.request'), ['phone' => $phone]);
}

/** @return list<SendPasswordResetOtp> */
function otpPushedJobs(): array
{
    return Queue::pushed(SendPasswordResetOtp::class)->all();
}

it('AUTH-10: GET /forgot-password menampilkan halaman auth/forgot-password untuk tamu', function () {
    $this->get(route('password.request'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/forgot-password', false));
});

it('AUTH-10: pengguna yang sudah login tidak bisa membuka halaman lupa password maupun meminta OTP', function () {
    $user = User::factory()->withCurrentConsent()->create();

    $this->actingAs($user)->get(route('password.request'))->assertRedirect(route('dashboard'));
    $this->actingAs($user)->post(route('password.otp.request'), ['phone' => OTP_TEST_PHONE])
        ->assertRedirect(route('dashboard'));

    expect(OtpChallenge::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('PRD §5.7 butir 7, 07 §3: respons sama persis untuk nomor terdaftar, tidak terdaftar, dan akun nonaktif', function (string $scenario) {
    if ($scenario === 'terdaftar') {
        User::factory()->create(['phone' => OTP_TEST_PHONE]);
    }
    if ($scenario === 'nonaktif') {
        User::factory()->create(['phone' => OTP_TEST_PHONE, 'account_status' => AccountStatus::Inactive]);
    }

    $response = otpRequest('0812 3456-7890');

    $response->assertRedirect(route('password.otp.verify'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('password_reset.phone', OTP_TEST_PHONE);

    $this->get($response->headers->get('Location'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/verify-otp', false)
            ->where('maskedPhone', OTP_TEST_MASKED_PHONE)
            ->where('resendAfterSeconds', config('clinic.otp_resend_seconds'))
            ->hasFlash('toast', ['type' => 'info', 'message' => OTP_TEST_NEUTRAL_MESSAGE])
            ->missingFlash('deliveryProblem'));
})->with(['terdaftar', 'tidak terdaftar', 'nonaktif']);

it('AUTH-10: format nomor salah mendapat pesan normalisasi, tanpa challenge, job, atau cek layanan WhatsApp', function () {
    otpRequest('bukan-nomor')
        ->assertRedirect(route('password.request'))
        ->assertSessionHasErrors(['phone' => 'Nomor HP tidak valid. Contoh: 0812 3456 7890.']);

    expect(OtpChallenge::query()->count())->toBe(0);
    Queue::assertNothingPushed();
    Http::assertNothingSent();
});

it('AUTH-11, DL-34: nomor terdaftar mendapat challenge pending 6 digit yang hanya tersimpan sebagai hash', function () {
    $user = User::factory()->create(['phone' => OTP_TEST_PHONE]);

    otpRequest('+62 812 3456 7890');

    $challenge = OtpChallenge::query()->sole();
    $job = otpPushedJobs()[0];

    expect($challenge->user_id)->toBe($user->id)
        ->and($challenge->phone)->toBe(OTP_TEST_PHONE)
        ->and($challenge->status)->toBe(OtpStatus::Pending)
        ->and($challenge->attempt_count)->toBe(0)
        ->and($challenge->expires_at->equalTo(now()->addMinutes(config('clinic.otp_valid_minutes'))))->toBeTrue()
        ->and($challenge->verified_at)->toBeNull()
        ->and($challenge->reset_token_hash)->toBeNull()
        ->and($job->otp)->toMatch('/^\d{6}$/')
        ->and($challenge->otp_hash)->not->toBe($job->otp)
        ->and(Hash::check($job->otp, $challenge->otp_hash))->toBeTrue();
});

it('DL-34: kode OTP selalu 6 digit termasuk nol di depan', function () {
    $user = User::factory()->create(['phone' => OTP_TEST_PHONE]);
    $action = app(RequestPasswordResetOtp::class);

    for ($index = 0; $index < 150; $index++) {
        $action->handle(OTP_TEST_PHONE);
    }

    $codes = collect(otpPushedJobs())->map(fn (SendPasswordResetOtp $job): string => $job->otp);

    expect($codes)->toHaveCount(150)
        ->and($codes->every(fn (string $code): bool => preg_match('/^\d{6}$/', $code) === 1))->toBeTrue()
        ->and($codes->contains(fn (string $code): bool => str_starts_with($code, '0')))->toBeTrue()
        ->and(OtpChallenge::query()->where('user_id', $user->id)->count())->toBe(150);
});

it('OPS-03, DL-28: job dikirim ke queue otp membawa ID challenge dan request_id UUID', function () {
    User::factory()->create(['phone' => OTP_TEST_PHONE]);

    otpRequest();

    $challenge = OtpChallenge::query()->sole();
    Queue::assertPushedOn('otp', SendPasswordResetOtp::class, fn (SendPasswordResetOtp $job): bool => $job->otpChallengeId === $challenge->id
        && Str::isUuid($job->requestId));
    Queue::assertPushed(SendPasswordResetOtp::class, 1);
});

it('PRD §5.7: nomor tidak terdaftar atau akun nonaktif tidak membuat challenge atau job', function (bool $inactive) {
    if ($inactive) {
        User::factory()->create(['phone' => OTP_TEST_PHONE, 'account_status' => AccountStatus::Inactive]);
    }

    otpRequest();

    expect(OtpChallenge::query()->count())->toBe(0);
    Queue::assertNothingPushed();
})->with([false, true]);

it('D-199: nomor tidak terdaftar tetap membuat hash (pemerataan waktu) dan membuangnya', function () {
    Hash::shouldReceive('make')->once()->andReturn('hash-uji');

    otpRequest()->assertRedirect(route('password.otp.verify'));

    expect(OtpChallenge::query()->count())->toBe(0);
});

it('AUTH-11: challenge lama (pending dan verified) menjadi expired, status lain dan milik user lain tidak berubah', function () {
    $user = User::factory()->create(['phone' => OTP_TEST_PHONE]);
    $other = User::factory()->create();
    $pending = OtpChallenge::factory()->for($user)->create();
    $verified = OtpChallenge::factory()->for($user)->create(['status' => OtpStatus::Verified]);
    $used = OtpChallenge::factory()->for($user)->create(['status' => OtpStatus::Used]);
    $locked = OtpChallenge::factory()->for($user)->create(['status' => OtpStatus::Locked]);
    $expired = OtpChallenge::factory()->for($user)->create(['status' => OtpStatus::Expired]);
    $othersPending = OtpChallenge::factory()->for($other)->create();

    otpRequest();

    expect($pending->refresh()->status)->toBe(OtpStatus::Expired)
        ->and($verified->refresh()->status)->toBe(OtpStatus::Expired)
        ->and($used->refresh()->status)->toBe(OtpStatus::Used)
        ->and($locked->refresh()->status)->toBe(OtpStatus::Locked)
        ->and($expired->refresh()->status)->toBe(OtpStatus::Expired)
        ->and($othersPending->refresh()->status)->toBe(OtpStatus::Pending)
        ->and(OtpChallenge::query()->count())->toBe(7)
        ->and(OtpChallenge::query()->where('status', OtpStatus::Pending)->where('user_id', $user->id)->count())->toBe(1);
});

it('07 §3: kode OTP asli tidak ada di database, activitylog, session, respons, maupun props halaman', function () {
    User::factory()->create(['phone' => OTP_TEST_PHONE]);

    $response = otpRequest();
    $page = $this->get($response->headers->get('Location'));
    $otp = otpPushedJobs()[0]->otp;

    $stored = [
        'otp_challenges' => DB::table('otp_challenges')->get()->toJson(),
        'whatsapp_delivery_attempts' => DB::table('whatsapp_delivery_attempts')->get()->toJson(),
        'activity_log' => DB::table('activity_log')->get()->toJson(),
        'session' => json_encode(session()->all()),
        'respons minta' => $response->getContent(),
        'halaman verifikasi' => $page->getContent(),
    ];

    foreach ($stored as $where => $content) {
        expect($content)->not->toContain($otp, "OTP asli ditemukan di {$where}.");
    }
});

it('07 §7: audit auth hanya untuk nomor terdaftar dan aktif, tanpa nomor, OTP, request_id, atau IP', function () {
    $user = User::factory()->create(['phone' => OTP_TEST_PHONE]);

    otpRequest();
    otpRequest('081299990000', '10.0.0.9');

    $activity = Activity::query()->sole();
    $job = otpPushedJobs()[0];

    expect($activity->log_name)->toBe('auth')
        ->and($activity->description)->toBe('request_password_reset_otp')
        ->and($activity->causer_id)->toBeNull()
        ->and($activity->subject_type)->toBe($user->getMorphClass())
        ->and($activity->subject_id)->toBe($user->id)
        ->and($activity->properties->toArray())->toEqual([
            'user_id' => $user->id,
            'result' => 'requested',
            'method' => 'whatsapp_otp',
        ])
        ->and($activity->toJson())->not->toContain(OTP_TEST_PHONE, $job->otp, $job->requestId, '10.0.0.1');
});

it('AUTH-11, TC-33: kirim ulang sebelum 60 detik ditolak dengan sisa detik, tanpa challenge atau job baru', function () {
    User::factory()->create(['phone' => OTP_TEST_PHONE]);
    otpRequest();
    $this->travel(17)->seconds();

    otpRequest('0812 3456 7890')
        ->assertRedirect(route('password.request'))
        ->assertSessionHasErrors(['throttle' => 'Kirim ulang kode tersedia dalam 43 detik.']);

    expect(OtpChallenge::query()->count())->toBe(1);
    Queue::assertPushed(SendPasswordResetOtp::class, 1);
});

it('AUTH-11, TC-33: jeda 60 detik berlaku sama untuk nomor tidak terdaftar (tidak membocorkan akun)', function () {
    otpRequest();
    $this->travel(17)->seconds();

    otpRequest()->assertSessionHasErrors(['throttle' => 'Kirim ulang kode tersedia dalam 43 detik.']);
});

it('AUTH-11: pada detik ke-60 permintaan berikutnya diterima lagi dan challenge lama kedaluwarsa', function () {
    User::factory()->create(['phone' => OTP_TEST_PHONE]);
    otpRequest();
    $this->travel(59)->seconds();
    otpRequest()->assertSessionHasErrors('throttle');

    $this->travel(1)->seconds();
    otpRequest()->assertSessionHasNoErrors()->assertRedirect(route('password.otp.verify'));

    expect(OtpChallenge::query()->where('status', OtpStatus::Pending)->count())->toBe(1)
        ->and(OtpChallenge::query()->where('status', OtpStatus::Expired)->count())->toBe(1);
});

it('DL-28, TC-33: batas otp-request per nomor 5 per jam, pesan sisa detik, berlaku juga untuk nomor tak terdaftar', function (bool $registered) {
    if ($registered) {
        User::factory()->create(['phone' => OTP_TEST_PHONE]);
    }

    foreach (range(1, config('clinic.otp_requests_per_hour')) as $attempt) {
        otpRequest(ip: '10.0.0.'.$attempt)->assertSessionHasNoErrors();
        $this->travel(61)->seconds();
    }

    otpRequest(ip: '10.0.0.77')
        ->assertSessionHasErrors(['throttle' => 'Terlalu banyak permintaan kode. Coba lagi dalam 3295 detik.']);
    expect(OtpChallenge::query()->count())->toBe($registered ? 5 : 0);
})->with([true, false]);

it('DL-28: permintaan yang ditolak jeda tidak menghabiskan kuota per jam', function () {
    otpRequest()->assertSessionHasNoErrors();
    foreach (range(1, 3) as $rejected) {
        $this->travel(10)->seconds();
        otpRequest()->assertSessionHasErrors('throttle');
    }
    $this->travel(31)->seconds();

    foreach (range(1, config('clinic.otp_requests_per_hour') - 1) as $attempt) {
        otpRequest()->assertSessionHasNoErrors();
        $this->travel(61)->seconds();
    }
});

it('DL-28: variasi penulisan nomor berbagi batas yang sama', function () {
    otpRequest('081234567890')->assertSessionHasNoErrors();

    foreach (['+6281234567890', '81234567890', '6281234567890'] as $variant) {
        otpRequest($variant)->assertSessionHasErrors('throttle');
    }
});

it('DL-28, TC-33: batas otp-request per IP 5 per jam walau nomor berbeda-beda; IP lain tidak terpengaruh', function () {
    foreach (range(1, config('clinic.otp_requests_per_hour')) as $index) {
        otpRequest('08123450000'.$index, '10.0.1.1')->assertSessionHasNoErrors();
    }

    otpRequest('081234500009', '10.0.1.1')
        ->assertSessionHasErrors(['throttle' => 'Terlalu banyak permintaan kode. Coba lagi dalam 3600 detik.']);

    otpRequest('081234500009', '10.0.1.2')->assertSessionHasNoErrors();
});

it('DL-28: format nomor salah hanya dihitung ke batas IP dan tidak merusak limiter', function () {
    foreach (range(1, config('clinic.otp_requests_per_hour')) as $index) {
        otpRequest('abc', '10.0.2.1')->assertSessionHasErrors('phone');
    }

    otpRequest('081234567890', '10.0.2.1')->assertSessionHasErrors('throttle');
    otpRequest('081234567890', '10.0.2.2')->assertSessionHasNoErrors();
});

it('DL-28: respons throttle berbentuk 422 JSON dengan key throttle', function () {
    $this->postJson(route('password.otp.request'), ['phone' => OTP_TEST_PHONE]);

    $this->postJson(route('password.otp.request'), ['phone' => OTP_TEST_PHONE])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['throttle' => 'Kirim ulang kode tersedia dalam 60 detik.']);
});

it('OPS-08, D-199: layanan WhatsApp bermasalah → tanpa challenge/job, kembali ke forgot-password dengan flash deliveryProblem', function (string $scenario, bool $registered) {
    if ($registered) {
        User::factory()->create(['phone' => OTP_TEST_PHONE]);
    }
    match ($scenario) {
        'disconnected' => $this->healthResponse = fn () => Http::response(['connection' => 'disconnected']),
        'needs_pairing' => $this->healthResponse = fn () => Http::response(['connection' => 'needs_pairing']),
        'tidak terjangkau' => $this->healthResponse = fn () => Http::failedConnection(),
        'signature ditolak' => $this->healthResponse = fn () => Http::response(['error_code' => 'invalid_signature'], 401),
        'belum dikonfigurasi' => config(['services.whatsapp.secret' => '']),
    };

    $response = otpRequest();

    $response->assertRedirect(route('password.request'))->assertSessionHasNoErrors();
    $this->get($response->headers->get('Location'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/forgot-password', false)
            ->hasFlash('deliveryProblem', true)
            ->missingFlash('toast'));
    expect(OtpChallenge::query()->count())->toBe(0)
        ->and(Activity::query()->count())->toBe(0);
    Queue::assertNothingPushed();
})->with([
    'disconnected' => ['disconnected', true],
    'needs_pairing' => ['needs_pairing', false],
    'tidak terjangkau' => ['tidak terjangkau', true],
    'signature ditolak' => ['signature ditolak', false],
    'belum dikonfigurasi' => ['belum dikonfigurasi', true],
]);

it('OPS-08: layanan sehat → tanpa flash deliveryProblem dan health dicek tepat sekali per permintaan', function () {
    User::factory()->create(['phone' => OTP_TEST_PHONE]);

    otpRequest();

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
        && $request->url() === OTP_TEST_WA_URL.'/internal/health');
});

it('AUTH-10, D-199: halaman verify-otp hanya berisi maskedPhone dan resendAfterSeconds dari cache, sama untuk nomor tak terdaftar', function () {
    otpRequest();
    $this->travel(17)->seconds();

    $this->get(route('password.otp.verify'))
        ->assertOk()
        ->assertInertia(function (Assert $page): void {
            $props = $page->toArray()['props'];

            expect(array_intersect_key($props, array_flip(['maskedPhone', 'resendAfterSeconds'])))->toBe([
                'maskedPhone' => OTP_TEST_MASKED_PHONE,
                'resendAfterSeconds' => 43,
            ])->and(array_keys($props))->not->toContain('challenge', 'status', 'attemptsLeft', 'otp', 'phone');
        });

    $this->travel(43)->seconds();
    $this->get(route('password.otp.verify'))
        ->assertInertia(fn (Assert $page) => $page->where('resendAfterSeconds', 0));
});

it('AUTH-10: halaman verify-otp tanpa nomor di session diarahkan kembali ke forgot-password', function () {
    $this->get(route('password.otp.verify'))->assertRedirect(route('password.request'));
});

it('AUTH-10: pengguna login diarahkan dari halaman verify-otp ke dashboard', function () {
    $this->actingAs(User::factory()->withCurrentConsent()->create())
        ->get(route('password.otp.verify'))
        ->assertRedirect(route('dashboard'));
});

it('DL-01, 03 §5.6: route reset password lewat email tetap tidak ada', function () {
    expect(Route::has('password.email'))->toBeFalse()
        ->and(Route::has('password.reset'))->toBeFalse();
});
