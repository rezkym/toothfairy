<?php

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-08 10:00:00', 'UTC'));
});

it('AUTH-02, AUTH-03, TC-06: login dengan variasi nomor HP dan password yang benar', function (string $phone) {
    $user = User::factory()->create(['phone' => '6281234567890']);

    $this->post(route('login.store'), ['phone' => $phone, 'password' => 'password'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
})->with(['0812 3456-7890', '+62 (812) 3456 7890']);

it('AUTH-02, 04-security-privacy.md §Auth: D-73: kredensial salah selalu mendapat pesan netral pada credentials', function (bool $hasAccount) {
    if ($hasAccount) {
        User::factory()->create(['phone' => '6281234567890']);
    }

    $this->from(route('login'))->post(route('login.store'), [
        'phone' => '081234567890',
        'password' => 'sandi-yang-salah',
    ])->assertRedirect(route('login'))
        ->assertSessionHasErrors(['credentials' => 'Nomor HP atau password salah.'])
        ->assertSessionDoesntHaveErrors(['phone', 'throttle']);

    $this->assertGuest();
})->with([true, false]);

it('D-49: menolak format HP tidak valid dengan pesan normalisasi', function () {
    $this->post(route('login.store'), ['phone' => 'bukan-nomor', 'password' => 'password'])
        ->assertSessionHasErrors(['phone' => 'Nomor HP tidak valid. Contoh: 0812 3456 7890.']);

    $this->assertGuest();
});

it('AUTH-13, D-60: percobaan keenam dibatasi dan Inertia menerima warning beserta sisa waktu', function () {
    $user = User::factory()->create(['phone' => '6281234567890']);
    foreach (['081234567890', '+6281234567890', '81234567890', '6281234567890', '0812 3456-7890'] as $phone) {
        $this->postJson(route('login.store'), ['phone' => $phone, 'password' => 'salah'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['credentials' => 'Nomor HP atau password salah.'])
            ->assertJsonMissingValidationErrors(['phone', 'password', 'throttle']);
    }
    $this->travel(17)->seconds();

    $this->from(route('login'))->post(route('login.store'), [
        'phone' => '+62 (812) 3456 7890',
        'password' => 'password',
    ])->assertRedirect(route('login'))
        ->assertSessionHasErrors(['throttle' => 'Terlalu banyak percobaan masuk. Coba lagi dalam 43 detik.'])
        ->assertSessionDoesntHaveErrors('phone');

    $this->withCookie(config('session.cookie'), session()->getId())
        ->get(route('login'))->assertInertia(fn (Assert $page) => $page
        ->component('auth/login')
        ->where('errors.throttle', 'Terlalu banyak percobaan masuk. Coba lagi dalam 43 detik.'),
        );
    $this->assertGuest();
    expect($user->refresh()->last_login_at)->toBeNull();
});

it('AUTH-13, D-60: respons JSON pembatasan memakai key throttle dan sisa detik', function () {
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson(route('login.store'), ['phone' => '081234567890', 'password' => 'salah']);
    }

    $this->postJson(route('login.store'), ['phone' => '081234567890', 'password' => 'salah'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['throttle' => 'Terlalu banyak percobaan masuk. Coba lagi dalam 60 detik.'])
        ->assertJsonMissingValidationErrors('phone');
});

it('AUTH-13, D-278 (5c): batas percobaan login dibaca dari config clinic.login_attempts_per_minute', function () {
    config(['clinic.login_attempts_per_minute' => 2]);

    foreach (range(1, 2) as $attempt) {
        $this->postJson(route('login.store'), ['phone' => '081234567890', 'password' => 'salah'])
            ->assertJsonValidationErrors('credentials')
            ->assertJsonMissingValidationErrors('throttle');
    }

    $this->postJson(route('login.store'), ['phone' => '081234567890', 'password' => 'salah'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['throttle' => 'Terlalu banyak percobaan masuk. Coba lagi dalam 60 detik.']);
});

it('AUTH-13, 04-security-privacy.md §Pembatas laju: login kembali diizinkan tepat setelah satu menit', function () {
    $user = User::factory()->create(['phone' => '6281234567890']);
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson(route('login.store'), ['phone' => '081234567890', 'password' => 'salah']);
    }
    $this->travel(60)->seconds();

    $this->post(route('login.store'), ['phone' => '081234567890', 'password' => 'password'])
        ->assertSessionHasNoErrors();

    $this->assertAuthenticatedAs($user);
});

it('AUTH-13, 04-security-privacy.md §Pembatas laju: batas login terpisah untuk nomor atau IP berbeda', function (string $phone, string $ipAddress) {
    User::factory()->create(['phone' => '6281234567890']);
    User::factory()->create(['phone' => '6281234567891']);
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson(route('login.store'), ['phone' => '081234567890', 'password' => 'salah']);
    }

    $this->withServerVariables(['REMOTE_ADDR' => $ipAddress])
        ->post(route('login.store'), ['phone' => $phone, 'password' => 'password'])
        ->assertSessionHasNoErrors();

    $this->assertAuthenticatedAs(User::query()->where('phone', $phone)->sole());
})->with([
    ['6281234567891', '127.0.0.1'],
    ['6281234567890', '192.0.2.43'],
]);

it('04-security-privacy.md §Auth, domains/01-auth-account/data.md §1: login berhasil memperbarui last_login_at', function () {
    $user = User::factory()->create(['last_login_at' => now()->subDay()]);

    $this->post(route('login.store'), ['phone' => $user->phone, 'password' => 'password']);

    expect($user->refresh()->last_login_at?->equalTo(now()))->toBeTrue();
});

it('04-security-privacy.md §Auth: login gagal mempertahankan last_login_at sebelumnya', function () {
    $previousLoginAt = now()->subDay();
    $user = User::factory()->create(['last_login_at' => $previousLoginAt]);

    $this->post(route('login.store'), ['phone' => $user->phone, 'password' => 'salah']);

    expect($user->refresh()->last_login_at?->equalTo($previousLoginAt))->toBeTrue();
});

it('04-security-privacy.md §Audit, D-60: audit login berhasil hanya menyimpan identitas hasil metode dan aktor', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['phone' => $user->phone, 'password' => 'password']);

    $this->assertDatabaseCount('activity_log', 1);
    $activity = Activity::query()->where('log_name', 'auth')->sole();
    expect($activity->description)->toBe('login')
        ->and($activity->causer_id)->toBe($user->id)
        ->and($activity->causer_type)->toBe($user->getMorphClass())
        ->and($activity->properties->sortKeys()->all())->toBe([
            'method' => 'phone_password',
            'result' => 'success',
            'user_id' => $user->id,
        ]);
    expect($activity->toJson())->not->toContain($user->phone)
        ->not->toContain($user->password)
        ->not->toContain('"password"')
        ->not->toContain('remember_token');
});

it('04-security-privacy.md §Audit, D-60: audit login gagal anonim tanpa kredensial untuk nomor dikenal maupun tidak', function (bool $hasAccount) {
    $user = $hasAccount ? User::factory()->create(['phone' => '6281234567890']) : null;

    $this->post(route('login.store'), ['phone' => '081234567890', 'password' => 'SandiRahasia!927']);

    $this->assertDatabaseCount('activity_log', 1);
    $activity = Activity::query()->where('log_name', 'auth')->sole();
    expect($activity->description)->toBe('login')
        ->and($activity->causer_id)->toBeNull()
        ->and($activity->causer_type)->toBeNull()
        ->and($activity->properties->sortKeys()->all())->toBe([
            'method' => 'phone_password',
            'result' => 'failed',
            'user_id' => $user?->id,
        ]);
    expect($activity->toJson())->not->toContain('081234567890')
        ->not->toContain('6281234567890')
        ->not->toContain('SandiRahasia!927')
        ->not->toContain('"password"');
})->with([true, false]);

it('AUTH-13, 04-security-privacy.md §Auth: login mengganti ID sesi tamu', function () {
    config(['session.driver' => 'database']);
    $user = User::factory()->create();
    $this->get(route('login'));
    $guestSessionId = session()->getId();

    $this->withCookie(config('session.cookie'), $guestSessionId)
        ->post(route('login.store'), ['phone' => $user->phone, 'password' => 'password'])
        ->assertSessionHasNoErrors();

    expect(session()->getId())->not->toBe($guestSessionId);
    $this->assertDatabaseMissing('sessions', ['id' => $guestSessionId]);
    $this->assertDatabaseHas('sessions', ['id' => session()->getId(), 'user_id' => $user->id]);
});

it('AUTH-13: logout menghapus sesi sehingga cookie lama tidak dapat dipakai ulang', function () {
    config(['session.driver' => 'database']);
    $user = User::factory()->create();
    $this->post(route('login.store'), ['phone' => $user->phone, 'password' => 'password'])
        ->assertSessionHasNoErrors();
    $sessionId = session()->getId();
    $this->assertDatabaseHas('sessions', ['id' => $sessionId, 'user_id' => $user->id]);

    $this->withCookie(config('session.cookie'), $sessionId)
        ->post(route('logout'))->assertRedirect(route('home'));

    $this->assertGuest();
    $this->assertDatabaseMissing('sessions', ['id' => $sessionId]);
    $this->app['auth']->forgetGuards();
    $this->withCookie(config('session.cookie'), $sessionId)
        ->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
    expect(DB::table('sessions')->where('id', $sessionId)->value('user_id'))->toBeNull();
});

it('D-29, D-54: superadmin dari command dapat login meski masih wajib mengganti password', function () {
    $this->artisan('app:create-superadmin')
        ->expectsQuestion('Nama lengkap', 'Pengelola Fiktif')
        ->expectsQuestion('Nomor HP', '081234567890')
        ->expectsQuestion('Password', 'SandiFiktif!927')
        ->expectsQuestion('Konfirmasi password', 'SandiFiktif!927')
        ->assertSuccessful();
    $user = User::query()->sole();

    $this->post(route('login.store'), ['phone' => '+62 812-3456-7890', 'password' => 'SandiFiktif!927'])
        ->assertSessionHasNoErrors();

    $this->assertAuthenticatedAs($user);
    expect($user->hasRole('superadmin'))->toBeTrue()
        ->and($user->refresh()->must_change_password)->toBeTrue();
});

it('DL-20, D-29: tabel users tidak lagi memiliki kolom email', function () {
    expect(Schema::hasColumn('users', 'email'))->toBeFalse();
});

it('D-73: format nomor invalid pada JSON hanya memakai phone tanpa credentials', function () {
    $this->postJson(route('login.store'), ['phone' => 'bukan-nomor', 'password' => 'password'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['phone' => 'Nomor HP tidak valid. Contoh: 0812 3456 7890.'])
        ->assertJsonMissingValidationErrors(['credentials', 'throttle']);
});
