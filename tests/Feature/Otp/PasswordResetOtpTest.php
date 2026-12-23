<?php

use App\Actions\Auth\InvalidateOtherSessions;
use App\Actions\Otp\RequestPasswordResetOtp;
use App\Actions\Otp\ResetPasswordWithToken;
use App\Actions\Otp\VerifyPasswordResetOtp;
use App\Enums\AccountStatus;
use App\Enums\OtpStatus;
use App\Models\OtpChallenge;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/*
| Bagian "minta OTP" alur lupa password (MT-T7.3-01). Harapan dari: domains/01-auth-account/spec.md §Pemulihan dengan Kode OTP, AUTH-10, AUTH-11,
| domains/01-auth-account/backend.md §3, 04-security-privacy.md §Privasi (OTP) dan §Audit, domains/01-auth-account/tests.md §1 TC-33, serta keputusan D-199.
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
    $this->healthResponse = fn () => whatsappMainSessionResponse(['connection' => 'connected']);
    // Antrean layanan (D-805, D-810): OTP masuk lewat POST /internal/messages; nomor tak terdaftar memeriksa kesiapan antrean (404 = siap).
    Http::fake([
        OTP_TEST_WA_URL.'/internal/sessions' => fn () => ($this->healthResponse)(),
        OTP_TEST_WA_URL.'/internal/messages' => fn (Request $request) => whatsappEnqueueAccepted($request),
        OTP_TEST_WA_URL.'/internal/messages/*' => fn () => whatsappMessageNotFound(),
    ]);
    Queue::fake();
});

function otpRequest(string $phone = OTP_TEST_PHONE, string $ip = '10.0.0.1'): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])
        ->from(route('password.request'))
        ->post(route('password.otp.request'), ['phone' => $phone]);
}

/** Kode OTP asli tiap pesan yang masuk antrean layanan, berurutan (body `POST /internal/messages`, D-805). @return list<string> */
function otpSentCodes(): array
{
    return array_map(function (array $message): string {
        preg_match('/\b(\d{6})\b/', (string) $message['message'], $match);

        return $match[1];
    }, whatsappEnqueuedMessages());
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

it('domains/01-auth-account/spec.md §Pemulihan dengan Kode OTP, 04-security-privacy.md §Privasi (OTP): respons sama persis untuk nomor terdaftar, tidak terdaftar, dan akun nonaktif', function (string $scenario) {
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
            ->where('resendAfterSeconds', config('clinic.otp_resend_seconds')[0])
            // Tanpa toast: teks netral tampil di halaman Verifikasi kode setelah hasil kiriman ada (keputusan user B2, domains/01-auth-account/ui.md §4, D-814).
            ->missingFlash('toast')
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
    $otp = otpSentCodes()[0];

    expect($challenge->user_id)->toBe($user->id)
        ->and($challenge->phone)->toBe(OTP_TEST_PHONE)
        ->and($challenge->status)->toBe(OtpStatus::Pending)
        ->and($challenge->attempt_count)->toBe(0)
        ->and($challenge->expires_at->equalTo(now()->addMinutes(config('clinic.otp_valid_minutes'))))->toBeTrue()
        ->and($challenge->verified_at)->toBeNull()
        ->and($challenge->reset_token_hash)->toBeNull()
        ->and($otp)->toMatch('/^\d{6}$/')
        ->and($challenge->otp_hash)->not->toBe($otp)
        ->and(Hash::check($otp, $challenge->otp_hash))->toBeTrue();
});

it('DL-34: kode OTP selalu 6 digit termasuk nol di depan', function () {
    $user = User::factory()->create(['phone' => OTP_TEST_PHONE]);
    $action = app(RequestPasswordResetOtp::class);

    for ($index = 0; $index < 150; $index++) {
        $action->handle(OTP_TEST_PHONE, (string) Str::uuid());
    }

    $codes = collect(otpSentCodes());

    expect($codes)->toHaveCount(150)
        ->and($codes->every(fn (string $code): bool => preg_match('/^\d{6}$/', $code) === 1))->toBeTrue()
        ->and($codes->contains(fn (string $code): bool => str_starts_with($code, '0')))->toBeTrue()
        ->and(OtpChallenge::query()->where('user_id', $user->id)->count())->toBe(150);
});

it('OPS-03, DL-28, domains/12-whatsapp-service/spec.md §4.11, D-570, D-805: OTP masuk antrean layanan tepat sekali dengan request_id UUID yang sama dengan sesi, dari nomor utama, tanpa job', function () {
    User::factory()->create(['phone' => OTP_TEST_PHONE]);

    otpRequest();

    $messages = whatsappEnqueuedMessages();
    expect(OtpChallenge::query()->count())->toBe(1)
        ->and($messages)->toHaveCount(1)
        ->and(Str::isUuid($messages[0]['request_id']))->toBeTrue()
        ->and($messages[0]['request_id'])->toBe(session('password_reset.request_id'))
        ->and($messages[0]['sender'])->toBe('main')
        ->and($messages[0]['kind'])->toBe('otp');
    Queue::assertNothingPushed();
});

it('domains/01-auth-account/spec.md §Pemulihan dengan Kode OTP: nomor tidak terdaftar atau akun nonaktif tidak membuat challenge atau job', function (bool $inactive) {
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

it('04-security-privacy.md §Privasi (OTP): kode OTP asli tidak ada di database, activitylog, session, respons, maupun props halaman', function () {
    User::factory()->create(['phone' => OTP_TEST_PHONE]);

    $response = otpRequest();
    $page = $this->get($response->headers->get('Location'));
    $otp = otpSentCodes()[0];

    $stored = [
        'otp_challenges' => DB::table('otp_challenges')->get()->toJson(),
        'whatsapp_delivery_attempts' => DB::table('whatsapp_delivery_attempts')->get()->toJson(),
        'activity_log' => DB::table('activity_log')->get()->toJson(),
        'session' => json_encode(session()->all()),
        'respons minta' => $response->getContent(),
        'halaman verifikasi' => $page->getContent(),
    ];

    foreach ($stored as $where => $content) {
        // OTP asli tidak boleh muncul di tempat ($where) ini.
        expect($content)->not->toContain($otp);
    }
});

it('04-security-privacy.md §Audit: audit auth hanya untuk nomor terdaftar dan aktif, tanpa nomor, OTP, request_id, atau IP', function () {
    $user = User::factory()->create(['phone' => OTP_TEST_PHONE]);

    otpRequest();
    otpRequest('081299990000', '10.0.0.9');

    $activity = Activity::query()->sole();
    $otp = otpSentCodes()[0];
    $requestId = whatsappEnqueuedMessages()[0]['request_id'];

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
        ->and($activity->toJson())->not->toContain(OTP_TEST_PHONE)
        ->not->toContain($otp)
        ->not->toContain($requestId)
        ->not->toContain('10.0.0.1');
});

it('AUTH-11, TC-33: kirim ulang sebelum 30 detik ditolak dengan sisa detik, tanpa challenge atau job baru', function () {
    User::factory()->create(['phone' => OTP_TEST_PHONE]);
    otpRequest();
    $this->travel(17)->seconds();

    otpRequest('0812 3456 7890')
        ->assertRedirect(route('password.request'))
        ->assertSessionHasErrors(['throttle' => 'Kirim ulang kode tersedia dalam 13 detik.']);

    expect(OtpChallenge::query()->count())->toBe(1)
        ->and(whatsappEnqueuedMessages())->toHaveCount(1);
});

it('AUTH-11, TC-33: jeda 30 detik berlaku sama untuk nomor tidak terdaftar (tidak membocorkan akun)', function () {
    otpRequest();
    $this->travel(17)->seconds();

    otpRequest()->assertSessionHasErrors(['throttle' => 'Kirim ulang kode tersedia dalam 13 detik.']);
});

it('AUTH-11, D-654: pada detik ke-30 permintaan berikutnya diterima lagi dan challenge lama kedaluwarsa', function () {
    User::factory()->create(['phone' => OTP_TEST_PHONE]);
    otpRequest();
    $this->travel(29)->seconds();
    otpRequest()->assertSessionHasErrors(['throttle' => 'Kirim ulang kode tersedia dalam 1 detik.']);

    $this->travel(1)->seconds();
    otpRequest()->assertSessionHasNoErrors()->assertRedirect(route('password.otp.verify'));

    expect(OtpChallenge::query()->where('status', OtpStatus::Pending)->count())->toBe(1)
        ->and(OtpChallenge::query()->where('status', OtpStatus::Expired)->count())->toBe(1);
});

it('AUTH-11, D-654, T2: setelah permintaan kedua jeda 60 detik; detik ke-59 ditolak dan detik ke-60 diterima', function () {
    otpRequest()->assertSessionHasNoErrors();
    $this->travel(30)->seconds();
    otpRequest()->assertSessionHasNoErrors();

    $this->travel(59)->seconds();
    otpRequest()->assertSessionHasErrors(['throttle' => 'Kirim ulang kode tersedia dalam 1 detik.']);

    $this->travel(1)->seconds();
    otpRequest()->assertSessionHasNoErrors();
});

it('AUTH-11, D-654, T3: setelah permintaan ketiga jeda 120 detik, dan setelah keempat tetap 120 detik (tahap terakhir)', function () {
    otpRequest()->assertSessionHasNoErrors();
    $this->travel(30)->seconds();
    otpRequest()->assertSessionHasNoErrors();
    $this->travel(60)->seconds();
    otpRequest()->assertSessionHasNoErrors();

    $this->travel(119)->seconds();
    otpRequest()->assertSessionHasErrors(['throttle' => 'Kirim ulang kode tersedia dalam 1 detik.']);
    $this->travel(1)->seconds();
    otpRequest()->assertSessionHasNoErrors();

    $this->travel(119)->seconds();
    otpRequest()->assertSessionHasErrors(['throttle' => 'Kirim ulang kode tersedia dalam 1 detik.']);
    $this->travel(1)->seconds();
    otpRequest()->assertSessionHasNoErrors();
});

it('DL-28, D-654, T4: batas otp-request per nomor 5 per jam, pesan sisa detik, berlaku juga untuk nomor tak terdaftar', function (bool $registered) {
    if ($registered) {
        User::factory()->create(['phone' => OTP_TEST_PHONE]);
    }

    // Diterima pada detik 0, 30, 90, 210, dan 330 (jeda 30, 60, 120, 120 detik di antaranya).
    otpRequest(ip: '10.0.0.1')->assertSessionHasNoErrors();
    foreach ([30, 60, 120, 120] as $gap) {
        $this->travel($gap)->seconds();
        otpRequest(ip: '10.0.0.1')->assertSessionHasNoErrors();
    }

    // Detik 450: jeda kelima sudah lepas, sisa jendela satu jam dihitung dari permintaan pertama (3600 - 450).
    $this->travel(120)->seconds();
    otpRequest(ip: '10.0.0.77')
        ->assertSessionHasErrors(['throttle' => 'Terlalu banyak permintaan kode. Coba lagi dalam 3150 detik.']);
    expect(OtpChallenge::query()->count())->toBe($registered ? 5 : 0);
})->with([true, false]);

it('DL-28, D-654, T6: permintaan yang ditolak jeda tidak menghabiskan kuota per jam', function () {
    otpRequest()->assertSessionHasNoErrors();
    foreach (range(1, 3) as $rejected) {
        $this->travel(9)->seconds();
        otpRequest()->assertSessionHasErrors('throttle');
    }
    $this->travel(3)->seconds();

    // Detik 30: diterima (kedua). Tiga permintaan berikutnya mengikuti jeda 60, 120, dan 120 detik.
    otpRequest()->assertSessionHasNoErrors();
    foreach ([60, 120, 120] as $gap) {
        $this->travel($gap)->seconds();
        otpRequest()->assertSessionHasNoErrors();
    }
});

it('AUTH-11, D-654, T7: tahap kembali ke 30 detik setelah jendela satu jam nomor itu berakhir', function () {
    foreach ([0, 30, 60, 120, 120] as $gap) {
        $this->travel($gap)->seconds();
        otpRequest()->assertSessionHasNoErrors();
    }

    // Satu jam sejak permintaan pertama (10.00.00): jendela berakhir, hitungan kembali dari awal.
    $this->travelTo(CarbonImmutable::parse('2026-11-13 11:00:00', 'UTC'));
    otpRequest()->assertSessionHasNoErrors();
    $this->travel(29)->seconds();
    otpRequest()->assertSessionHasErrors(['throttle' => 'Kirim ulang kode tersedia dalam 1 detik.']);
    $this->travel(1)->seconds();
    otpRequest()->assertSessionHasNoErrors();
});

it('AUTH-11, D-654, T8: jeda, pesan, dan hitung mundur identik untuk nomor terdaftar dan tidak terdaftar', function (bool $registered) {
    if ($registered) {
        User::factory()->create(['phone' => OTP_TEST_PHONE]);
    }
    $countdowns = [];

    // Tiga permintaan diterima, masing-masing diulang satu detik sebelum jedanya lepas.
    foreach ([30, 60, 120] as $cooldown) {
        otpRequest()->assertSessionHasNoErrors();
        $countdowns[] = $this->get(route('password.otp.verify'))->inertiaProps('resendAfterSeconds');
        $this->travel($cooldown - 1)->seconds();
        otpRequest()->assertSessionHasErrors(['throttle' => 'Kirim ulang kode tersedia dalam 1 detik.']);
        $this->travel(1)->seconds();
    }

    expect($countdowns)->toBe([30, 60, 120]);
})->with([true, false]);

it('DL-28, D-654, T11: variasi penulisan nomor berbagi tahap jeda yang sama', function () {
    otpRequest('081234567890')->assertSessionHasNoErrors();
    $this->travel(30)->seconds();
    otpRequest('+6281234567890')->assertSessionHasNoErrors();

    // Permintaan kedua tadi sudah menaikkan tahap ke 60 detik untuk semua penulisan nomor yang sama.
    $this->travel(59)->seconds();
    foreach (['081234567890', '+6281234567890', '81234567890', '6281234567890'] as $variant) {
        otpRequest($variant)->assertSessionHasErrors(['throttle' => 'Kirim ulang kode tersedia dalam 1 detik.']);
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
        ->assertJsonValidationErrors(['throttle' => 'Kirim ulang kode tersedia dalam 30 detik.']);
});

it('OPS-08, D-199: layanan WhatsApp bermasalah → tanpa challenge/job, kembali ke forgot-password dengan flash deliveryProblem', function (string $scenario, bool $registered) {
    if ($registered) {
        User::factory()->create(['phone' => OTP_TEST_PHONE]);
    }
    match ($scenario) {
        'disconnected' => $this->healthResponse = fn () => whatsappMainSessionResponse(['connection' => 'disconnected']),
        'needs_pairing' => $this->healthResponse = fn () => whatsappMainSessionResponse(['connection' => 'needs_pairing']),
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

it('OPS-08, D-810: layanan sehat → cek awal tepat sekali per permintaan, ditambah satu panggilan antrean menurut jenis nomor', function (bool $registered) {
    if ($registered) {
        User::factory()->create(['phone' => OTP_TEST_PHONE]);
    }

    otpRequest();

    $sessions = Http::recorded(fn (Request $request): bool => $request->method() === 'GET'
        && $request->url() === OTP_TEST_WA_URL.'/internal/sessions');
    expect($sessions)->toHaveCount(1)
        // Terdaftar: satu POST antrean; tak terdaftar: satu GET status untuk request_id sendiri (waktu seragam, D-810).
        ->and(whatsappEnqueuedMessages())->toHaveCount($registered ? 1 : 0)
        ->and(whatsappStatusRequestIds())->toBe($registered ? [] : [session('password_reset.request_id')]);
    Http::assertSentCount(2);
})->with(['terdaftar' => true, 'tidak terdaftar' => false]);

it('AUTH-11, domains/01-auth-account/spec.md §Pemulihan dengan Kode OTP: limiter berjalan sebelum cek awal; permintaan yang ditolak jeda tidak menghubungi layanan dan tidak mengubah sesi', function () {
    User::factory()->create(['phone' => OTP_TEST_PHONE]);
    otpRequest();
    $session = session('password_reset');
    $sentBefore = Http::recorded()->count();
    $this->travel(10)->seconds();

    otpRequest()->assertSessionHasErrors('throttle');

    expect(Http::recorded()->count())->toBe($sentBefore)
        ->and(session('password_reset'))->toBe($session);
});

it('OPS-08, D-199: gagal cek awal tidak memanggil antrean layanan dan tidak menulis sesi pemulihan', function (bool $registered) {
    if ($registered) {
        User::factory()->create(['phone' => OTP_TEST_PHONE]);
    }
    $this->healthResponse = fn () => whatsappMainSessionResponse(['connection' => 'disconnected']);

    otpRequest()->assertRedirect(route('password.request'));

    expect(whatsappEnqueuedMessages())->toBe([])
        ->and(whatsappStatusRequestIds())->toBe([])
        ->and(session()->has('password_reset'))->toBeFalse();
})->with(['terdaftar' => true, 'tidak terdaftar' => false]);

it('AUTH-10, D-199, D-655: halaman verify-otp hanya berisi maskedPhone dan resendAfterSeconds dari limiter, sama untuk nomor tak terdaftar', function () {
    otpRequest();
    $this->travel(17)->seconds();

    $this->get(route('password.otp.verify'))
        ->assertOk()
        ->assertInertia(function (Assert $page): void {
            $props = $page->toArray()['props'];

            expect(array_intersect_key($props, array_flip(['maskedPhone', 'resendAfterSeconds'])))->toBe([
                'maskedPhone' => OTP_TEST_MASKED_PHONE,
                'resendAfterSeconds' => 13,
            ])->and(array_keys($props))->not->toContain('challenge')
                ->not->toContain('status')
                ->not->toContain('attemptsLeft')
                ->not->toContain('otp')
                ->not->toContain('phone');
        });

    $this->travel(13)->seconds();
    $this->get(route('password.otp.verify'))
        ->assertInertia(fn (Assert $page) => $page->where('resendAfterSeconds', 0));
});

it('AUTH-11, D-655, T9: resendAfterSeconds di verify-otp adalah sisa jeda tahap yang berlaku, 0 setelah jeda lewat', function () {
    $resendAfterSeconds = fn (): int => $this->get(route('password.otp.verify'))->inertiaProps('resendAfterSeconds');

    otpRequest();
    expect($resendAfterSeconds())->toBe(30);
    $this->travel(17)->seconds();
    expect($resendAfterSeconds())->toBe(13);
    $this->travel(13)->seconds();
    expect($resendAfterSeconds())->toBe(0);

    otpRequest();
    expect($resendAfterSeconds())->toBe(60);
    $this->travel(60)->seconds();
    expect($resendAfterSeconds())->toBe(0);

    otpRequest();
    expect($resendAfterSeconds())->toBe(120);
    $this->travel(45)->seconds();
    expect($resendAfterSeconds())->toBe(75);
    $this->travel(75)->seconds();
    expect($resendAfterSeconds())->toBe(0);
});

it('AUTH-11, D-655, T10: resendAfterSeconds mengikuti limiter walau permintaan terakhir gagal cek awal dan sesi masih dari permintaan sebelumnya', function () {
    otpRequest()->assertSessionHasNoErrors();
    $this->travel(31)->seconds();
    $this->healthResponse = fn () => whatsappMainSessionResponse(['connection' => 'disconnected']);

    // Lolos limiter (diterima kedua, jeda 60 detik) tetapi gagal cek awal: sesi tidak berubah, jeda tetap berlaku.
    otpRequest()->assertRedirect(route('password.request'));
    $this->travel(10)->seconds();

    $this->get(route('password.otp.verify'))->assertInertia(fn (Assert $page) => $page->where('resendAfterSeconds', 50));
});

it('AUTH-10: halaman verify-otp tanpa nomor di session diarahkan kembali ke forgot-password', function () {
    $this->get(route('password.otp.verify'))->assertRedirect(route('password.request'));
});

it('AUTH-10: pengguna login diarahkan dari halaman verify-otp ke dashboard', function () {
    $this->actingAs(User::factory()->withCurrentConsent()->create())
        ->get(route('password.otp.verify'))
        ->assertRedirect(route('dashboard'));
});

it('DL-01, domains/01-auth-account/spec.md §Pemulihan dengan Kode OTP: route reset password lewat email tetap tidak ada', function () {
    expect(Route::has('password.email'))->toBeFalse()
        ->and(Route::has('password.reset'))->toBeFalse();
});

/*
| Bagian "verifikasi OTP" dan "reset password dengan token" (MT-T7.3-02, keputusan D-200). Harapan dari: AUTH-10,
| AUTH-11 (maks 5 kesalahan), domains/01-auth-account/spec.md §Pemulihan dengan Kode OTP, domains/01-auth-account/backend.md §3, 04-security-privacy.md §Auth (Sesi), §Privasi (OTP), §Audit, TC-33 (OTP expired, percobaan
| ke-6). Bagian di atas (minta OTP) tidak diubah.
*/

const OTP_TEST_CODE_INVALID_MESSAGE = 'Kode tidak valid atau sudah tidak berlaku.';
const OTP_TEST_VERIFY_THROTTLE_MESSAGE = 'Terlalu banyak percobaan. Minta kode baru.';
const OTP_TEST_NEW_PASSWORD = 'SandiBaru!927';

/** Meminta OTP untuk akun terdaftar; mengembalikan akun dan kode OTP asli dari job. @return array{0: User, 1: string} */
function otpStartedFlow(bool $temporaryAccount = false): array
{
    $factory = $temporaryAccount ? User::factory()->temporaryAccount() : User::factory();
    $user = $factory->create(['phone' => OTP_TEST_PHONE]);
    otpRequest();

    return [$user, otpSentCodes()[0]];
}

function otpVerify(string $code): TestResponse
{
    return test()->from(route('password.otp.verify'))->post(route('password.otp.verify.store'), ['code' => $code]);
}

function otpWrongCode(string $realCode): string
{
    return $realCode === '000000' ? '111111' : '000000';
}

/** @return array{0: OtpChallenge, 1: string} challenge `verified` dengan token reset yang masih berlaku */
function otpVerifiedChallenge(User $user, array $overrides = []): array
{
    $token = bin2hex(random_bytes(32));
    $challenge = OtpChallenge::factory()->create(array_merge([
        'user_id' => $user->id,
        'status' => OtpStatus::Verified,
        'verified_at' => now(),
        'reset_token_hash' => hash('sha256', $token),
        'reset_token_expires_at' => now()->addMinutes(15),
    ], $overrides));

    return [$challenge, $token];
}

function otpResetPost(?string $token, array $body = []): TestResponse
{
    $session = ['phone' => OTP_TEST_PHONE, 'requested_at' => now()->getTimestamp()];
    if ($token !== null) {
        $session['token'] = $token;
    }

    return test()->withSession(['password_reset' => $session])
        ->from(route('password.new'))
        ->post(route('password.new.store'), $body + [
            'password' => OTP_TEST_NEW_PASSWORD,
            'password_confirmation' => OTP_TEST_NEW_PASSWORD,
        ]);
}

it('AUTH-10, D-200: route verifikasi dan reset ada dengan nama yang disepakati, hanya untuk tamu', function () {
    expect(route('password.otp.verify.store', absolute: false))->toBe('/verify-otp')
        ->and(route('password.new', absolute: false))->toBe('/reset-password')
        ->and(route('password.new.store', absolute: false))->toBe('/reset-password');

    $user = User::factory()->withCurrentConsent()->create();
    $this->actingAs($user)->post(route('password.otp.verify.store'), ['code' => '123456'])->assertRedirect(route('dashboard'));
    $this->actingAs($user)->get(route('password.new'))->assertRedirect(route('dashboard'));
    $this->actingAs($user)->post(route('password.new.store'), [])->assertRedirect(route('dashboard'));
});

it('AUTH-10: verifikasi tanpa nomor di session diarahkan ke forgot-password tanpa mengubah data', function () {
    [, $otp] = otpStartedFlow();
    $this->flushSession();

    otpVerify($otp)->assertRedirect(route('password.request'));

    expect(OtpChallenge::query()->sole()->status)->toBe(OtpStatus::Pending);
});

it('AUTH-10, AUTH-11, 04-security-privacy.md §Privasi (OTP): kode benar → token 64 hex di session, hanya SHA-256 di database, berlaku 15 menit, status verified', function () {
    [$user, $otp] = otpStartedFlow();
    $sessionIdBefore = session()->getId();

    otpVerify($otp)->assertRedirect(route('password.new'))->assertSessionHasNoErrors();

    $token = session('password_reset.token');
    $challenge = OtpChallenge::query()->sole();

    expect($token)->toMatch('/^[0-9a-f]{64}$/D')
        ->and($challenge->status)->toBe(OtpStatus::Verified)
        ->and($challenge->verified_at->equalTo(now()))->toBeTrue()
        ->and($challenge->attempt_count)->toBe(0)
        ->and($challenge->getRawOriginal('reset_token_hash'))->toBe(hash('sha256', $token))
        ->and($challenge->reset_token_expires_at->equalTo(now()->addMinutes(config('clinic.otp_reset_token_valid_minutes'))))->toBeTrue()
        ->and(config('clinic.otp_reset_token_valid_minutes'))->toBe(15)
        ->and($challenge->used_at)->toBeNull()
        ->and(session()->getId())->not->toBe($sessionIdBefore)
        ->and(session('password_reset.phone'))->toBe(OTP_TEST_PHONE);

    $activity = Activity::query()->where('description', 'verify_password_reset_otp')->sole();
    expect($activity->log_name)->toBe('auth')
        ->and($activity->causer_id)->toBeNull()
        ->and($activity->subject_id)->toBe($user->id)
        ->and($activity->properties->toArray())->toEqual(['user_id' => $user->id, 'result' => 'success', 'method' => 'whatsapp_otp']);
});

it('04-security-privacy.md §Privasi (OTP): OTP dan token reset tidak ada di activity_log, database (selain hash), log, props, atau flash', function () {
    Log::spy();
    [, $otp] = otpStartedFlow(temporaryAccount: true);

    $verify = otpVerify($otp);
    $token = session('password_reset.token');
    $form = $this->get(route('password.new'));
    $reset = otpResetPost($token);
    $hash = OtpChallenge::query()->sole()->getRawOriginal('reset_token_hash');

    $stored = [
        'activity_log' => DB::table('activity_log')->get()->toJson(),
        'otp_challenges' => DB::table('otp_challenges')->get()->toJson(),
        'whatsapp_delivery_attempts' => DB::table('whatsapp_delivery_attempts')->get()->toJson(),
        'respons verifikasi' => $verify->getContent().json_encode($verify->headers->all()),
        'halaman reset (props)' => $form->getContent(),
        'respons reset' => $reset->getContent().json_encode($reset->headers->all()),
    ];

    foreach ($stored as $where => $content) {
        // Token reset, OTP asli, dan password baru tidak boleh muncul di tempat ($where) ini.
        expect($content)->not->toContain($token)
            ->and($content)->not->toContain($otp)
            ->and($content)->not->toContain(OTP_TEST_NEW_PASSWORD);
    }
    expect($hash)->toBe(hash('sha256', $token));
    foreach (['debug', 'info', 'notice', 'warning', 'error', 'critical'] as $level) {
        Log::shouldNotHaveReceived($level);
    }
});

it('AUTH-11: kode salah menaikkan attempt_count, error netral di field code, challenge tetap pending, audit failed', function () {
    [$user, $otp] = otpStartedFlow();

    otpVerify(otpWrongCode($otp))
        ->assertRedirect(route('password.otp.verify'))
        ->assertSessionHasErrors(['code' => OTP_TEST_CODE_INVALID_MESSAGE]);

    $challenge = OtpChallenge::query()->sole();
    expect($challenge->attempt_count)->toBe(1)
        ->and($challenge->status)->toBe(OtpStatus::Pending)
        ->and($challenge->reset_token_hash)->toBeNull()
        ->and(session('password_reset.token'))->toBeNull();

    $activity = Activity::query()->where('description', 'verify_password_reset_otp')->sole();
    expect($activity->properties->toArray())->toEqual(['user_id' => $user->id, 'result' => 'failed', 'method' => 'whatsapp_otp'])
        ->and($activity->toJson())->not->toContain($otp)
        ->not->toContain(OTP_TEST_PHONE);
});

it('AUTH-11, TC-33: kesalahan ke-5 mengunci challenge (satu audit locked); percobaan ke-6 dengan kode benar ditolak', function () {
    [$user, $otp] = otpStartedFlow();

    foreach (range(1, 5) as $attempt) {
        otpVerify(otpWrongCode($otp))->assertSessionHasErrors(['code' => OTP_TEST_CODE_INVALID_MESSAGE]);
        expect(OtpChallenge::query()->sole()->attempt_count)->toBe($attempt);
    }

    expect(OtpChallenge::query()->sole()->status)->toBe(OtpStatus::Locked)
        ->and(Activity::query()->where('description', 'verify_password_reset_otp')->orderBy('id')->get()
            ->map(fn (Activity $activity): string => $activity->properties['result'])->all())
        ->toBe(['failed', 'failed', 'failed', 'failed', 'locked']);

    // Jatah IP sudah pulih, tetapi batas per kode tetap berlaku (D-591, AUTH-11).
    $this->travel(61)->seconds();
    otpVerify($otp)->assertSessionHasErrors(['throttle' => OTP_TEST_VERIFY_THROTTLE_MESSAGE]);

    $challenge = OtpChallenge::query()->sole();
    expect($challenge->status)->toBe(OtpStatus::Locked)
        ->and($challenge->attempt_count)->toBe(5)
        ->and($challenge->reset_token_hash)->toBeNull()
        ->and(session('password_reset.token'))->toBeNull();
});

it('AUTH-11, TC-33: percobaan ke-6 ditolak berbentuk 422 JSON dengan key throttle', function () {
    [, $otp] = otpStartedFlow();
    foreach (range(1, 5) as $attempt) {
        $this->postJson(route('password.otp.verify.store'), ['code' => otpWrongCode($otp)])
            ->assertUnprocessable()->assertJsonValidationErrors(['code' => OTP_TEST_CODE_INVALID_MESSAGE]);
    }

    // Uji galat per kode setelah jatah IP pulih (D-591, AUTH-11).
    $this->travel(61)->seconds();
    $this->postJson(route('password.otp.verify.store'), ['code' => $otp])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['throttle' => OTP_TEST_VERIFY_THROTTLE_MESSAGE]);
});

it('AUTH-11: Action menolak kode benar bila challenge sudah locked/expired/verified/used, tanpa mengubah apa pun', function (OtpStatus $status) {
    $user = User::factory()->create(['phone' => OTP_TEST_PHONE]);
    $challenge = OtpChallenge::factory()->create(['user_id' => $user->id, 'status' => $status, 'attempt_count' => 2]);

    expect(fn () => app(VerifyPasswordResetOtp::class)->handle(OTP_TEST_PHONE, '123456'))
        ->toThrow(ValidationException::class);

    $challenge->refresh();
    expect($challenge->status)->toBe($status)
        ->and($challenge->attempt_count)->toBe(2)
        ->and($challenge->reset_token_hash)->toBeNull();
})->with([OtpStatus::Locked, OtpStatus::Expired, OtpStatus::Verified, OtpStatus::Used]);

it('AUTH-11: kesalahan ke-5 langsung tersimpan sebagai locked walau Action melempar error (tidak ikut rollback)', function () {
    $user = User::factory()->create(['phone' => OTP_TEST_PHONE]);
    OtpChallenge::factory()->create(['user_id' => $user->id, 'attempt_count' => 4]);

    expect(fn () => app(VerifyPasswordResetOtp::class)->handle(OTP_TEST_PHONE, '000000'))
        ->toThrow(ValidationException::class);

    $challenge = OtpChallenge::query()->sole();
    expect($challenge->attempt_count)->toBe(5)->and($challenge->status)->toBe(OtpStatus::Locked);
});

it('AUTH-11, TC-33: OTP berlaku sampai 1 detik sebelum expires_at; tepat pada expires_at ditolak dan challenge menjadi expired', function () {
    [$user, $otp] = otpStartedFlow();
    $this->travel(config('clinic.otp_valid_minutes') * 60 - 1)->seconds();

    otpVerify($otp)->assertRedirect(route('password.new'));
    expect(OtpChallenge::query()->sole()->status)->toBe(OtpStatus::Verified);

    OtpChallenge::query()->update(['status' => OtpStatus::Pending, 'verified_at' => null, 'reset_token_hash' => null, 'reset_token_expires_at' => null]);
    Activity::query()->delete();
    $this->travel(1)->seconds();

    otpVerify($otp)->assertSessionHasErrors(['code' => OTP_TEST_CODE_INVALID_MESSAGE]);

    $challenge = OtpChallenge::query()->sole();
    expect($challenge->status)->toBe(OtpStatus::Expired)
        ->and($challenge->attempt_count)->toBe(0)
        ->and($challenge->reset_token_hash)->toBeNull();
    $activity = Activity::query()->where('description', 'verify_password_reset_otp')->sole();
    expect($activity->properties->toArray())->toEqual(['user_id' => $user->id, 'result' => 'expired', 'method' => 'whatsapp_otp']);
});

it('AUTH-11: kode benar hanya sekali pakai — verifikasi kedua dengan kode yang sama ditolak', function () {
    [, $otp] = otpStartedFlow();
    otpVerify($otp)->assertRedirect(route('password.new'));
    $firstHash = OtpChallenge::query()->sole()->getRawOriginal('reset_token_hash');

    otpVerify($otp)->assertSessionHasErrors(['code' => OTP_TEST_CODE_INVALID_MESSAGE]);

    expect(OtpChallenge::query()->sole()->getRawOriginal('reset_token_hash'))->toBe($firstHash);
});

it('AUTH-11: kode dengan spasi disamakan; format salah ditolak dengan pesan netral tanpa menaikkan attempt_count', function () {
    [, $otp] = otpStartedFlow();

    foreach (['', '12345', '1234567', 'abcdef'] as $invalid) {
        otpVerify($invalid)->assertSessionHasErrors(['code' => OTP_TEST_CODE_INVALID_MESSAGE]);
    }
    expect(OtpChallenge::query()->sole()->attempt_count)->toBe(0);

    otpVerify(substr($otp, 0, 3).' '.substr($otp, 3))->assertRedirect(route('password.new'));
    expect(OtpChallenge::query()->sole()->status)->toBe(OtpStatus::Verified);
});

it('D-200 (keputusan user): sisa percobaan dan alert terkunci/kedaluwarsa netral — sama untuk nomor terdaftar, tidak terdaftar, nonaktif', function (string $scenario) {
    if ($scenario !== 'tidak terdaftar') {
        User::factory()->create(['phone' => OTP_TEST_PHONE, 'account_status' => $scenario === 'nonaktif' ? AccountStatus::Inactive : AccountStatus::Active]);
    }
    otpRequest();
    $otp = $scenario === 'terdaftar' ? otpSentCodes()[0] : '123456';

    $this->get(route('password.otp.verify'))->assertInertia(fn (Assert $page) => $page
        ->where('remainingAttempts', 5)->where('codeExpired', false));

    foreach ([4, 3, 2, 1, 0] as $remaining) {
        otpVerify(otpWrongCode($otp))
            ->assertRedirect(route('password.otp.verify'))
            ->assertSessionHasErrors(['code' => OTP_TEST_CODE_INVALID_MESSAGE]);
        $this->get(route('password.otp.verify'))->assertInertia(fn (Assert $page) => $page->where('remainingAttempts', $remaining));
    }

    // Pisahkan batas per kode dari jatah IP tanpa menggeser waktu kedaluwarsa.
    $expiresAt = now()->addMinutes(config('clinic.otp_valid_minutes'));
    $this->travel(61)->seconds();
    otpVerify($otp)->assertSessionHasErrors(['throttle' => OTP_TEST_VERIFY_THROTTLE_MESSAGE]);
    expect(session('password_reset.token'))->toBeNull();

    $this->travelTo($expiresAt->subSecond());
    $this->get(route('password.otp.verify'))->assertInertia(fn (Assert $page) => $page->where('codeExpired', false));
    $this->travel(1)->seconds();
    $this->get(route('password.otp.verify'))->assertInertia(fn (Assert $page) => $page
        ->where('codeExpired', true)->where('remainingAttempts', 0));
})->with(['terdaftar', 'tidak terdaftar', 'nonaktif']);

it('D-200: nomor tidak terdaftar/nonaktif tanpa audit atau challenge, dan Hash::check tetap dijalankan (pemerataan waktu)', function () {
    User::factory()->create(['phone' => OTP_TEST_PHONE, 'account_status' => AccountStatus::Inactive]);
    otpRequest();
    Hash::shouldReceive('check')->once()->andReturnFalse();

    otpVerify('123456')->assertSessionHasErrors(['code' => OTP_TEST_CODE_INVALID_MESSAGE]);

    expect(OtpChallenge::query()->count())->toBe(0)
        ->and(Activity::query()->count())->toBe(0);
});

it('D-200: props verify-otp memuat remainingAttempts dan codeExpired tanpa key terlarang; format salah ikut terhitung di limiter', function () {
    otpRequest();
    otpVerify('abc')->assertSessionHasErrors('code');

    $this->get(route('password.otp.verify'))->assertInertia(function (Assert $page): void {
        $props = $page->toArray()['props'];

        expect($props['remainingAttempts'])->toBe(4)
            ->and($props['codeExpired'])->toBeFalse()
            ->and(array_keys($props))->not->toContain('challenge')
            ->not->toContain('status')
            ->not->toContain('attemptsLeft')
            ->not->toContain('otp')
            ->not->toContain('phone')
            ->not->toContain('token');
    });
});

it('D-200: permintaan OTP baru memulai hitungan sisa percobaan dari awal (key limiter memuat requested_at)', function () {
    otpRequest();
    otpVerify('000000');
    otpVerify('000000');

    $this->travel(config('clinic.otp_resend_seconds')[0])->seconds();
    otpRequest();

    $this->get(route('password.otp.verify'))->assertInertia(fn (Assert $page) => $page->where('remainingAttempts', 5));
});

it('AUTH-10: GET /reset-password tanpa token di session diarahkan ke forgot-password', function () {
    $this->get(route('password.new'))->assertRedirect(route('password.request'));
    $this->withSession(['password_reset' => ['phone' => OTP_TEST_PHONE, 'requested_at' => now()->getTimestamp()]])
        ->get(route('password.new'))->assertRedirect(route('password.request'));
});

it('AUTH-10, D-200: GET /reset-password dengan token di session menampilkan auth/reset-password; props tanpa token atau nomor', function () {
    $token = bin2hex(random_bytes(32));

    $response = $this->withSession(['password_reset' => ['phone' => OTP_TEST_PHONE, 'requested_at' => now()->getTimestamp(), 'token' => $token]])
        ->get(route('password.new'))
        ->assertOk()
        ->assertInertia(function (Assert $page): void {
            $props = $page->component('auth/reset-password', false)->toArray()['props'];

            expect($props['passwordRules'])->toBe(Password::defaults()->toPasswordRulesString())
                ->and(array_keys($props))->not->toContain('token')
                ->not->toContain('phone')
                ->not->toContain('maskedPhone')
                ->not->toContain('otp');
        });

    expect($response->getContent())->not->toContain($token)
        ->not->toContain(OTP_TEST_PHONE);
});

it('AUTH-10, AUTH-14, 04-security-privacy.md §Auth: reset sukses — hash password baru, must_change_password false, status used, sesi dirotasi, sesi lain dan remember_token dibersihkan, login otomatis, audit', function () {
    $user = User::factory()->temporaryAccount()->withCurrentConsent()->create(['phone' => OTP_TEST_PHONE]);
    $user->forceFill(['remember_token' => 'token-ingat-lama'])->save();
    [$challenge, $token] = otpVerifiedChallenge($user);
    $other = User::factory()->create();
    foreach ([['sesi-lain', $user->id], ['sesi-orang-lain', $other->id]] as [$id, $userId]) {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $userId, 'payload' => '', 'last_activity' => now()->timestamp]);
    }
    $sessionIdBefore = session()->getId();

    otpResetPost($token)
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasNoErrors()
        ->assertSessionMissing('password_reset')
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Password Anda berhasil diubah.']);

    $user->refresh();
    $challenge->refresh();
    expect(Hash::check(OTP_TEST_NEW_PASSWORD, $user->password))->toBeTrue()
        ->and($user->must_change_password)->toBeFalse()
        ->and($user->remember_token)->not->toBe('token-ingat-lama')
        ->and(strlen((string) $user->remember_token))->toBe(60)
        ->and($user->last_login_at)->toBeNull()
        ->and($challenge->status)->toBe(OtpStatus::Used)
        ->and($challenge->used_at->equalTo(now()))->toBeTrue()
        ->and(session()->getId())->not->toBe($sessionIdBefore);
    $this->assertAuthenticatedAs($user);
    $this->assertDatabaseMissing('sessions', ['id' => 'sesi-lain']);
    $this->assertDatabaseHas('sessions', ['id' => 'sesi-orang-lain', 'user_id' => $other->id]);

    $activity = Activity::query()->where('description', 'reset_password')->sole();
    expect($activity->log_name)->toBe('auth')
        ->and($activity->causer_id)->toBe($user->id)
        ->and($activity->subject_id)->toBe($user->id)
        ->and($activity->properties->toArray())->toEqual(['user_id' => $user->id, 'result' => 'success', 'method' => 'whatsapp_otp'])
        ->and($activity->toJson())->not->toContain($token)
        ->not->toContain(OTP_TEST_NEW_PASSWORD)
        ->not->toContain(OTP_TEST_PHONE)
        ->not->toContain($challenge->reset_token_hash);
});

it('AUTH-10, TC-33: alur lengkap — minta OTP, verifikasi, reset, lalu login dengan password baru; token tidak bisa dipakai lagi', function () {
    [$user, $otp] = otpStartedFlow(temporaryAccount: true);
    otpVerify($otp)->assertRedirect(route('password.new'));
    $token = session('password_reset.token');

    $this->post(route('password.new.store'), ['password' => OTP_TEST_NEW_PASSWORD, 'password_confirmation' => OTP_TEST_NEW_PASSWORD])
        ->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);

    auth()->logout();
    otpResetPost($token)->assertRedirect(route('password.request'))->assertInertiaFlash('resetExpired', true);

    expect(Hash::check(OTP_TEST_NEW_PASSWORD, $user->refresh()->password))->toBeTrue()
        ->and(OtpChallenge::query()->sole()->status)->toBe(OtpStatus::Used);
    $this->assertGuest();
});

it('AUTH-10, 04-security-privacy.md §Privasi (OTP): token kedaluwarsa/dipakai/diganti/salah/akun nonaktif ditolak netral tanpa mengubah data', function (string $scenario) {
    $user = User::factory()->temporaryAccount()->create([
        'phone' => OTP_TEST_PHONE,
        'account_status' => $scenario === 'akun nonaktif' ? AccountStatus::Inactive : AccountStatus::Active,
    ]);
    $previousPassword = $user->password;
    [$challenge, $token] = otpVerifiedChallenge($user, match ($scenario) {
        'token kedaluwarsa tepat pada batas' => ['reset_token_expires_at' => now()],
        'token sudah dipakai' => ['status' => OtpStatus::Used, 'used_at' => now()->subMinute()],
        'diganti permintaan OTP baru' => ['status' => OtpStatus::Expired],
        default => [],
    });
    if ($scenario === 'token salah') {
        $token = bin2hex(random_bytes(32));
    }

    otpResetPost($token)
        ->assertRedirect(route('password.request'))
        ->assertSessionMissing('password_reset')
        ->assertInertiaFlash('resetExpired', true);

    expect(OtpChallenge::query()->sole()->getRawOriginal())->toEqual($challenge->getRawOriginal())
        ->and($user->refresh()->password)->toBe($previousPassword)
        ->and($user->must_change_password)->toBeTrue()
        ->and(Activity::query()->where('description', 'reset_password')->count())->toBe(0);
    $this->assertGuest();
})->with(['token kedaluwarsa tepat pada batas', 'token sudah dipakai', 'diganti permintaan OTP baru', 'token salah', 'akun nonaktif']);

it('AUTH-10: token berlaku sampai 1 detik sebelum reset_token_expires_at', function () {
    $user = User::factory()->create(['phone' => OTP_TEST_PHONE]);
    [, $token] = otpVerifiedChallenge($user, ['reset_token_expires_at' => now()->addSecond()]);

    otpResetPost($token)->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
});

it('AUTH-10: permintaan OTP baru setelah verifikasi membatalkan token yang sudah terbit', function () {
    [, $otp] = otpStartedFlow();
    otpVerify($otp);
    $token = session('password_reset.token');

    $this->travel(config('clinic.otp_resend_seconds')[0])->seconds();
    otpRequest();
    otpResetPost($token)->assertRedirect(route('password.request'))->assertInertiaFlash('resetExpired', true);

    $this->assertGuest();
});

it('AUTH-10: POST /reset-password tanpa token di session diarahkan ke forgot-password tanpa mengubah data', function () {
    $user = User::factory()->temporaryAccount()->create(['phone' => OTP_TEST_PHONE]);
    $previousPassword = $user->password;
    otpVerifiedChallenge($user);

    otpResetPost(null)->assertRedirect(route('password.request'));

    expect($user->refresh()->password)->toBe($previousPassword);
    $this->assertGuest();
});

it('AUTH-10, D-62: password tidak valid ditolak di field password; token tetap berlaku untuk mencoba lagi', function (array $body) {
    $user = User::factory()->temporaryAccount()->create(['phone' => OTP_TEST_PHONE]);
    $previousPassword = $user->password;
    [$challenge, $token] = otpVerifiedChallenge($user);

    otpResetPost($token, $body)->assertRedirect(route('password.new'))->assertSessionHasErrors('password');

    expect($user->refresh()->password)->toBe($previousPassword)
        ->and($challenge->refresh()->status)->toBe(OtpStatus::Verified)
        ->and($challenge->used_at)->toBeNull();
    $this->assertGuest();
})->with([
    'konfirmasi berbeda' => [['password_confirmation' => 'SandiLain!927']],
    'terlalu pendek' => [['password' => 'abc12', 'password_confirmation' => 'abc12']],
    'kosong' => [['password' => '', 'password_confirmation' => '']],
    'password sementara' => [['password' => '12345678', 'password_confirmation' => '12345678']],
]);

it('D-62: password sementara ditolak dengan pesan khusus', function () {
    $user = User::factory()->temporaryAccount()->create(['phone' => OTP_TEST_PHONE]);
    [, $token] = otpVerifiedChallenge($user);

    otpResetPost($token, ['password' => '12345678', 'password_confirmation' => '12345678'])
        ->assertSessionHasErrors(['password' => 'Buat password baru yang berbeda dari password sementara.']);
});

it('04-security-privacy.md §Auth, D-66: kegagalan invalidasi sesi membatalkan password, status used, dan audit', function () {
    $user = User::factory()->temporaryAccount()->create(['phone' => OTP_TEST_PHONE]);
    $previousPassword = $user->password;
    [$challenge, $token] = otpVerifiedChallenge($user);
    $this->mock(InvalidateOtherSessions::class)->shouldReceive('handle')->once()->andThrow(new RuntimeException('Invalidasi gagal.'));

    expect(fn () => app(ResetPasswordWithToken::class)->handle($token, OTP_TEST_NEW_PASSWORD, 'sesi-aktif'))
        ->toThrow(RuntimeException::class, 'Invalidasi gagal.');

    expect($user->refresh()->password)->toBe($previousPassword)
        ->and($user->must_change_password)->toBeTrue()
        ->and($challenge->refresh()->status)->toBe(OtpStatus::Verified);
    $this->assertDatabaseCount('activity_log', 0);
});

it('AUTH-11, 03-data-model.md §1: verifikasi dan reset tidak menghapus baris otp_challenges maupun user (tanpa hard delete)', function () {
    [$user, $otp] = otpStartedFlow(temporaryAccount: true);
    otpVerify($otp);
    $this->post(route('password.new.store'), ['password' => OTP_TEST_NEW_PASSWORD, 'password_confirmation' => OTP_TEST_NEW_PASSWORD]);

    expect(OtpChallenge::query()->count())->toBe(1)->and(User::query()->whereKey($user->id)->exists())->toBeTrue();
});
