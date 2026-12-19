<?php

use App\Enums\OtpStatus;
use App\Models\OtpChallenge;
use Carbon\CarbonImmutable;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-12-13 10:00:00', 'UTC'));
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1']);
});

it('D-506, D-591, D-592, domains/01-auth-account/spec.md §4: batas verifikasi per IP tidak menghabiskan percobaan kode dan pulih setelah satu menit', function () {
    $url = route('password.otp.verify');
    $this->from($url);

    // Lima permintaan tanpa sesi memakai jatah IP tanpa mengunci kode pasien.
    foreach (range(1, config('clinic.otp_verify_attempts_per_minute')) as $attempt) {
        $this->post($url)->assertSessionHasErrors('code')
            ->assertSessionDoesntHaveErrors(['minute_throttle', 'throttle']);
    }

    $challenge = OtpChallenge::factory()->create();
    // Sesi pemulihan lengkap (D-804, D-805); `delivery` sent agar halaman tidak memanggil layanan WhatsApp (D-809).
    $session = ['phone' => $challenge->phone, 'requested_at' => now()->timestamp, 'request_id' => (string) Str::uuid(), 'delivery' => 'sent'];
    $this->withSession(['password_reset' => $session]);
    $this->travel(17)->seconds();

    $message = 'Terlalu banyak percobaan memasukkan Kode OTP. Coba lagi dalam 43 detik.';
    $this->post($url, ['code' => '123456'])->assertRedirect($url)
        ->assertSessionHasErrors(['minute_throttle' => $message])
        ->assertSessionDoesntHaveErrors('throttle')
        ->assertSessionHas('password_reset', $session);
    $this->withCookie(config('session.cookie'), session()->getId())
        ->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('auth/verify-otp')->where('errors.minute_throttle', $message)
        ->where('remainingAttempts', config('clinic.otp_max_attempts')));
    expect($challenge->refresh()->status)->toBe(OtpStatus::Pending);

    $this->post(route('password.new.store'))->assertSessionHasErrors('password');
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.2'])->post($url)
        ->assertSessionHasErrors('code')->assertSessionDoesntHaveErrors('minute_throttle');

    $this->travel(43)->seconds();
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])->post($url, ['code' => '123456'])
        ->assertRedirect(route('password.new'))->assertSessionHasNoErrors();
    expect($challenge->refresh()->status)->toBe(OtpStatus::Verified);
});

it('D-506, D-591, D-592, domains/01-auth-account/spec.md §4: batas pembuatan password per IP menjaga token dan pulih setelah satu menit', function () {
    $url = route('password.new');
    $this->from($url);
    $token = bin2hex(random_bytes(32));
    $challenge = OtpChallenge::factory()->create([
        'status' => OtpStatus::Verified,
        'verified_at' => now(),
        'reset_token_hash' => hash('sha256', $token),
        'reset_token_expires_at' => now()->addMinutes(config('clinic.otp_reset_token_valid_minutes')),
    ]);
    $this->withSession(['password_reset' => ['token' => $token]]);
    $body = ['password' => 'SandiBaru!927', 'password_confirmation' => 'SandiBaru!927'];

    foreach (range(1, config('clinic.password_reset_attempts_per_minute')) as $attempt) {
        $this->post($url)->assertSessionHasErrors('password')->assertSessionDoesntHaveErrors('throttle');
    }

    $this->travel(17)->seconds();
    $message = 'Terlalu banyak percobaan membuat password baru. Coba lagi dalam 43 detik.';
    $this->post($url, $body)->assertRedirect($url)->assertSessionHasErrors(['throttle' => $message])
        ->assertSessionHas('password_reset.token', $token);
    $this->withCookie(config('session.cookie'), session()->getId())
        ->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('auth/reset-password')->where('errors.throttle', $message));
    expect($challenge->refresh()->status)->toBe(OtpStatus::Verified);
    $this->assertGuest();

    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.2'])->post($url)
        ->assertSessionHasErrors('password')->assertSessionDoesntHaveErrors('throttle');

    $this->travel(43)->seconds();
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])->post($url, $body)
        ->assertRedirect(route('dashboard'))->assertSessionHasNoErrors();
    expect($challenge->refresh()->status)->toBe(OtpStatus::Used);
});

it('D-506, D-591, domains/01-auth-account/spec.md §4: hanya dua POST publik memakai pembatas yang dikonfigurasi, penerbitan kode oleh staf dan admin tidak', function () {
    foreach (['staff.patients.password-reset.store', 'admin.users.password-reset.store'] as $name) {
        $middleware = app('router')->gatherRouteMiddleware(Route::getRoutes()->getByName($name));
        foreach ($middleware as $entry) {
            expect($entry)->not->toStartWith(ThrottleRequests::class);
        }
    }

    foreach ([
        'password.otp.verify.store' => ['clinic.otp_verify_attempts_per_minute', 'minute_throttle'],
        'password.new.store' => ['clinic.password_reset_attempts_per_minute', 'throttle'],
    ] as $name => [$key, $field]) {
        expect(config($key))->toBe(5);
        config([$key => 1]);
        $this->postJson(route($name))->assertUnprocessable()->assertJsonMissingValidationErrors($field);
        $this->postJson(route($name))->assertUnprocessable()->assertJsonValidationErrors($field);
    }
});

it('D-593, domains/01-auth-account/ui.md §5: kalimat batas per menit memuat tepat satu angka, sisa detik di akhir, agar halaman dapat menghitung mundur dari angka server', function () {
    foreach (['otp.verify_minute_throttle', 'auth.password_reset_throttle'] as $key) {
        $sentence = trans($key, ['seconds' => 43]);

        expect(preg_match_all('/\d+/', $sentence, $numbers))->toBe(1)
            ->and($numbers[0])->toBe(['43'])
            ->and($sentence)->toEndWith(' 43 detik.');
    }
});
