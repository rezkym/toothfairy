<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;

it('DL-01: route two-factor authentication dan passkeys kit tidak terdaftar', function () {
    $registeredRoutes = [];
    foreach ([
        'two-factor.login',
        'two-factor.login.store',
        'two-factor.enable',
        'two-factor.confirm',
        'two-factor.disable',
        'two-factor.qr-code',
        'two-factor.secret-key',
        'two-factor.recovery-codes',
        'two-factor.regenerate-recovery-codes',
        'passkey.login-options',
        'passkey.login',
        'passkey.confirm-options',
        'passkey.confirm',
        'passkey.registration-options',
        'passkey.store',
        'passkey.destroy',
        'well-known.passkeys',
    ] as $routeName) {
        if (Route::has($routeName)) {
            $registeredRoutes[] = $routeName;
        }
    }

    expect($registeredRoutes)->toBe([]);
});

it('DL-01: alamat two-factor authentication dan passkeys kit menjawab 404', function (string $method, string $uri) {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->json($method, $uri)
        ->assertNotFound();
})->with([
    ['GET', '/two-factor-challenge'],
    ['POST', '/two-factor-challenge'],
    ['POST', '/user/two-factor-authentication'],
    ['POST', '/user/confirmed-two-factor-authentication'],
    ['DELETE', '/user/two-factor-authentication'],
    ['GET', '/user/two-factor-qr-code'],
    ['GET', '/user/two-factor-recovery-codes'],
    ['POST', '/user/two-factor-recovery-codes'],
    ['GET', '/passkeys/login/options'],
    ['POST', '/passkeys/login'],
    ['GET', '/passkeys/confirm/options'],
    ['POST', '/passkeys/confirm'],
    ['GET', '/user/passkeys/options'],
    ['POST', '/user/passkeys'],
    ['GET', '/.well-known/passkey-endpoints'],
]);

it('DL-01: kolom two_factor_* dan email_verified_at tidak ada di tabel users (domains/01-auth-account/data.md §1, 08-roadmap-status.md §Yang ditunda)', function () {
    foreach (['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'email_verified_at'] as $column) {
        expect(Schema::hasColumn('users', $column), "Kolom users.{$column} tidak boleh ada.")->toBeFalse();
    }
});

it('DL-01: tabel passkeys tidak ada (08-roadmap-status.md §Yang ditunda)', function () {
    expect(Schema::hasTable('passkeys'))->toBeFalse();
});

it('DL-01: fitur Fortify verifikasi email dan reset password lewat email tidak aktif (08-roadmap-status.md §Yang ditunda; 05-code-style.md §6)', function () {
    expect(Features::enabled(Features::emailVerification()))->toBeFalse()
        ->and(Features::enabled(Features::resetPasswords()))->toBeFalse();
});

it('DL-01: model User tidak memakai verifikasi email (08-roadmap-status.md §Yang ditunda; 05-code-style.md §6)', function () {
    expect(new User)->not->toBeInstanceOf(MustVerifyEmail::class);
});

it('DL-01: route verifikasi email dan reset password lewat email kit tidak terdaftar', function () {
    $registeredRoutes = [];
    foreach ([
        'verification.notice',
        'verification.verify',
        'verification.send',
        'password.email',
        'password.reset',
    ] as $routeName) {
        if (Route::has($routeName)) {
            $registeredRoutes[] = $routeName;
        }
    }

    expect($registeredRoutes)->toBe([]);
});

it('DL-01: alamat verifikasi email dan link reset password email kit menjawab 404', function (string $method, string $uri) {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->json($method, $uri)
        ->assertNotFound();
})->with([
    ['GET', '/email/verify'],
    ['GET', '/email/verify/1/contoh-hash'],
    ['POST', '/email/verification-notification'],
    ['GET', '/reset-password/contoh-token'],
]);

it('DL-01: link reset password tidak dikirim lewat email (domains/01-auth-account/spec.md §Pemulihan dengan Kode OTP)', function () {
    Notification::fake();
    $user = User::factory()->create();

    $this->post('/forgot-password', ['phone' => $user->phone]);

    Notification::assertNotSentTo($user, ResetPassword::class);
});

it('DL-01: tabel password_reset_tokens tidak ada (08-roadmap-status.md §Yang ditunda)', function () {
    expect(Schema::hasTable('password_reset_tokens'))->toBeFalse();
});

it('DL-01: route dashboard dan pengaturan tidak memakai middleware verifikasi email', function (string $routeName) {
    expect(Route::getRoutes()->getByName($routeName)->gatherMiddleware())->not->toContain('verified');
})->with([
    'dashboard',
    'security.edit',
    'user-password.update',
]);

it('DL-01: halaman login tidak mengirim data reset password lewat email (08-roadmap-status.md §Yang ditunda; 05-code-style.md §6)', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/login')
            ->missing('canResetPassword')
            ->missing('status'),
        );
});

it('DL-01: halaman profil tidak mengirim data verifikasi email (08-roadmap-status.md §Yang ditunda; 05-code-style.md §6)', function () {
    $user = User::factory()->withCurrentConsent()->create();

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/profile')
            ->missing('mustVerifyEmail')
            ->missing('status'),
        );
});

it('DL-01: route hapus akun sendiri tidak terdaftar (08-roadmap-status.md §Yang ditunda)', function () {
    expect(Route::has('profile.destroy'))->toBeFalse();
});

it('DL-01: permintaan hapus akun sendiri tidak menghapus akun (08-roadmap-status.md §Yang ditunda)', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->delete('/settings/profile', ['password' => 'password'])
        ->assertMethodNotAllowed();

    $this->assertAuthenticatedAs($user);
    expect($user->fresh())->not->toBeNull();
});
