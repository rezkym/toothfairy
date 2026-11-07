<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;

it('DL-01: route two-factor authentication dan passkeys kit tidak terdaftar', function (string $routeName) {
    expect(Route::has($routeName))->toBeFalse();
})->with([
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
]);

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

it('DL-01: kolom two_factor_* tidak ada di tabel users (schema §2, §3.1)', function (string $column) {
    expect(Schema::hasColumn('users', $column))->toBeFalse();
})->with([
    'two_factor_secret',
    'two_factor_recovery_codes',
    'two_factor_confirmed_at',
]);

it('DL-01: tabel passkeys tidak ada (schema §2)', function () {
    expect(Schema::hasTable('passkeys'))->toBeFalse();
});

it('DL-01: halaman pengaturan keamanan tidak mengirim data two-factor authentication dan passkeys (TRD §3)', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/security')
            ->missing('canManageTwoFactor')
            ->missing('twoFactorEnabled')
            ->missing('requiresConfirmation')
            ->missing('canManagePasskeys')
            ->missing('passkeys'),
        );
});
