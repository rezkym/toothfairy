<?php

use App\Actions\Auth\ChangePassword;
use App\Actions\Auth\InvalidateOtherSessions;
use App\Models\User;
use App\Support\TemporaryPassword;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

it('AUTH-05, D-66: security memberi aturan password tanpa kredensial', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings/security')
            ->where('passwordRules', 'minlength: 8;')->missing('auth.user.password')->missing('auth.user.remember_token')
            ->missing('canManageTwoFactor')
            ->missing('twoFactorEnabled')
            ->missing('requiresConfirmation')
            ->missing('canManagePasskeys')
            ->missing('passkeys'));
});

it('AUTH-14, D-66: halaman keamanan memerlukan konfirmasi password', function () {
    $user = User::factory()->withCurrentConsent()->create();

    $response = $this->actingAs($user)
        ->get(route('security.edit'));

    $response->assertRedirect(route('password.confirm'));
});

it('AUTH-05, D-66: simpan hash password dan flash tanpa mengubah kolom akun lain', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $before = $user->refresh()->getRawOriginal();
    $this->actingAs($user)->from(route('security.edit'))->put(route('user-password.update'), [
        'current_password' => 'password', 'password' => 'SandiBaru!927', 'password_confirmation' => 'SandiBaru!927',
        'name' => 'Nama Sisipan', 'phone' => '6281234567890', 'must_change_password' => true,
    ])->assertSessionHasNoErrors()->assertRedirect(route('security.edit'));
    expect(Hash::check('SandiBaru!927', $user->refresh()->password))->toBeTrue()
        ->and(Hash::check('password', $user->password))->toBeFalse()
        ->and(collect($user->getRawOriginal())->except(['password', 'updated_at'])->all())
        ->toBe(collect($before)->except(['password', 'updated_at'])->all());
    $this->assertAuthenticatedAs($user);
    $this->withSession(['auth.password_confirmed_at' => time()])->get(route('security.edit'))
        ->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
            'type' => 'success', 'message' => 'Password Anda berhasil diubah.',
        ]));
});

it('04-security-privacy.md §Auth, D-66: sesi lain dihapus tetapi sesi aktif akun lain dan tamu dipertahankan', function () {
    config(['session.driver' => 'database']);
    $user = User::factory()->withCurrentConsent()->create();
    $otherUser = User::factory()->create();
    $otherBefore = $otherUser->refresh()->getRawOriginal();
    $this->post(route('login.store'), ['phone' => $user->phone, 'password' => 'password'])->assertSessionHasNoErrors();
    $currentSessionId = session()->getId();
    foreach (['sesi-lain-1' => $user->id, 'sesi-lain-2' => $user->id, 'sesi-akun-lain' => $otherUser->id, 'sesi-tamu' => null] as $id => $userId) {
        DB::table('sessions')->insert([
            'id' => $id, 'user_id' => $userId, 'payload' => base64_encode(serialize([])), 'last_activity' => now()->timestamp,
        ]);
    }
    $this->withCookie(config('session.cookie'), $currentSessionId)->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'password', 'password' => 'SandiBaru!927', 'password_confirmation' => 'SandiBaru!927',
        ])->assertSessionHasNoErrors()->assertRedirect(route('security.edit'));
    foreach (['sesi-lain-1', 'sesi-lain-2'] as $sessionId) {
        $this->assertDatabaseMissing('sessions', ['id' => $sessionId]);
    }
    foreach ([$currentSessionId, 'sesi-akun-lain', 'sesi-tamu'] as $sessionId) {
        $this->assertDatabaseHas('sessions', ['id' => $sessionId]);
    }
    expect(session()->getId())->toBe($currentSessionId)
        ->and($otherUser->refresh()->getRawOriginal())->toBe($otherBefore);
    $this->assertAuthenticatedAs($user);
});

it('04-security-privacy.md §Audit, D-66: ganti password diaudit tanpa kredensial', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $this->actingAs($user)->from(route('security.edit'))->put(route('user-password.update'), [
        'current_password' => 'password', 'password' => 'SandiBaru!927', 'password_confirmation' => 'SandiBaru!927',
    ])->assertSessionHasNoErrors();
    $activity = Activity::query()->where('log_name', 'auth')->sole();
    expect($activity->description)->toBe('change_password')->and($activity->causer_id)->toBe($user->id)
        ->and($activity->causer_type)->toBe($user->getMorphClass())
        ->and($activity->properties->sortKeys()->all())->toBe([
            'method' => 'settings_password', 'result' => 'success', 'user_id' => $user->id,
        ])->and($activity->toJson())->not->toContain('SandiBaru!927')
        ->not->toContain($user->password)
        ->not->toContain($user->phone);
});

it('AUTH-05, 04-security-privacy.md §Auth: input tidak valid tidak mengubah hash sesi atau audit', function (array $changes, string $error) {
    $user = User::factory()->withCurrentConsent()->create();
    $before = $user->refresh()->getRawOriginal();
    DB::table('sessions')->insert(['id' => 'sesi-lain', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);
    $this->actingAs($user)->from(route('security.edit'))->put(route('user-password.update'), array_replace([
        'current_password' => 'password', 'password' => 'SandiBaru!927', 'password_confirmation' => 'SandiBaru!927',
    ], $changes))->assertRedirect(route('security.edit'))->assertSessionHasErrors($error);
    expect($user->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseHas('sessions', ['id' => 'sesi-lain', 'user_id' => $user->id]);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    'password saat ini kosong' => [['current_password' => null], 'current_password'],
    'password saat ini salah' => [['current_password' => 'salah'], 'current_password'],
    'password baru kosong' => [['password' => null], 'password'],
    'password baru pendek' => [['password' => 'pendek', 'password_confirmation' => 'pendek'], 'password'],
    'konfirmasi kosong' => [['password_confirmation' => null], 'password'],
    'konfirmasi berbeda' => [['password_confirmation' => 'berbeda'], 'password'],
    'password sementara' => [['password' => TemporaryPassword::VALUE, 'password_confirmation' => TemporaryPassword::VALUE], 'password'],
]);

it('AUTH-05, design/04-components/01-buttons-forms.md §5: password saat ini salah ditolak dengan pesan "Password salah." di kunci current_password', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $this->actingAs($user)->from(route('security.edit'))->put(route('user-password.update'), [
        'current_password' => 'salah-sekali-ya', 'password' => 'SandiBaru!927', 'password_confirmation' => 'SandiBaru!927',
    ])->assertRedirect(route('security.edit'))->assertSessionHasErrors(['current_password' => 'Password salah.']);
});

it('D-66: larangan password sementara memakai pesan yang disetujui', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $this->actingAs($user)->putJson(route('user-password.update'), [
        'current_password' => 'password', 'password' => TemporaryPassword::VALUE, 'password_confirmation' => TemporaryPassword::VALUE,
    ])->assertUnprocessable()->assertJsonValidationErrors([
        'password' => 'Buat password baru yang berbeda dari password sementara.',
    ]);
});

it('04-security-privacy.md §Auth, D-66: kegagalan invalidasi membatalkan perubahan hash dan audit', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $previousPassword = $user->password;
    $this->mock(InvalidateOtherSessions::class)->shouldReceive('handle')->once()->andThrow(new RuntimeException('Invalidasi gagal.'));
    expect(fn () => app(ChangePassword::class)->handle($user, 'SandiBaru!927', 'sesi-aktif'))
        ->toThrow(RuntimeException::class, 'Invalidasi gagal.');
    expect($user->refresh()->password)->toBe($previousPassword);
    $this->assertDatabaseCount('activity_log', 0);
});

it('AUTH-05: tamu tidak dapat membaca atau mengganti password', function () {
    $this->get(route('security.edit'))->assertRedirect(route('login'));
    $this->put(route('user-password.update'), [])->assertRedirect(route('login'));
});

it('D-73: enam request password diterima lalu form mendapat throttle dengan sisa detik tanpa perubahan data', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-08 10:00:00', 'UTC'));
    $user = User::factory()->withCurrentConsent()->create();
    $before = $user->refresh()->getRawOriginal();
    DB::table('sessions')->insert(['id' => 'sesi-dipertahankan', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);

    for ($attempt = 0; $attempt < 6; $attempt++) {
        $this->actingAs($user)->putJson(route('user-password.update'), [])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password')
            ->assertJsonMissingValidationErrors('throttle');
    }
    $this->travel(17)->seconds();

    $this->from(route('security.edit'))->put(route('user-password.update'), [
        'current_password' => 'password', 'password' => 'SandiBaru!927', 'password_confirmation' => 'SandiBaru!927',
    ])->assertRedirect(route('security.edit'))
        ->assertSessionHasErrors(['throttle' => 'Terlalu banyak percobaan mengganti password. Coba lagi dalam 43 detik.'])
        ->assertSessionDoesntHaveErrors(['current_password', 'password']);

    $this->withCookie(config('session.cookie'), session()->getId())
        ->withSession(['auth.password_confirmed_at' => now()->timestamp])->get(route('security.edit'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('errors.throttle', 'Terlalu banyak percobaan mengganti password. Coba lagi dalam 43 detik.'));
    expect($user->refresh()->getRawOriginal())->toBe($before);
    $this->assertAuthenticatedAs($user);
    $this->assertDatabaseHas('sessions', ['id' => 'sesi-dipertahankan', 'user_id' => $user->id]);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-73: limiter password memakai nilai config dan JSON throttle pulih tepat pada detik ke-60', function () {
    config(['clinic.settings_password_changes_per_minute' => 2]);
    $this->travelTo(CarbonImmutable::parse('2026-11-08 10:00:00', 'UTC'));
    $user = User::factory()->withCurrentConsent()->create();
    for ($attempt = 0; $attempt < 2; $attempt++) {
        $this->actingAs($user)->putJson(route('user-password.update'), [])->assertUnprocessable()
            ->assertJsonMissingValidationErrors('throttle');
    }
    $this->travel(59)->seconds();
    $this->putJson(route('user-password.update'), [])->assertUnprocessable()
        ->assertJsonValidationErrors(['throttle' => 'Terlalu banyak percobaan mengganti password. Coba lagi dalam 1 detik.'])
        ->assertJsonMissingValidationErrors(['current_password', 'password']);
    $this->travel(1)->seconds();
    $this->putJson(route('user-password.update'), [
        'current_password' => 'password', 'password' => 'SandiBaru!927', 'password_confirmation' => 'SandiBaru!927',
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect(Hash::check('SandiBaru!927', $user->refresh()->password))->toBeTrue();
});

it('D-73: batas password melekat pada user lintas IP dan sesi tetapi akun lain terpisah', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-08 10:00:00', 'UTC'));
    $user = User::factory()->withCurrentConsent()->create();
    $other = User::factory()->withCurrentConsent()->create();
    for ($attempt = 0; $attempt < 6; $attempt++) {
        $this->actingAs($user)->putJson(route('user-password.update'), [])->assertUnprocessable();
    }
    $previousSessionId = session()->getId();
    session()->regenerate();
    expect(session()->getId())->not->toBe($previousSessionId);
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.43'])
        ->withCookie(config('session.cookie'), session()->getId())
        ->putJson(route('user-password.update'), [])->assertUnprocessable()
        ->assertJsonValidationErrors(['throttle' => 'Terlalu banyak percobaan mengganti password. Coba lagi dalam 60 detik.']);
    $this->actingAs($other)->putJson(route('user-password.update'), [])->assertUnprocessable()
        ->assertJsonValidationErrors('current_password')->assertJsonMissingValidationErrors('throttle');
});

it('D-73: limiter settings tidak berbagi bucket dengan perubahan password sementara', function () {
    $user = User::factory()->withCurrentConsent()->create();
    for ($attempt = 0; $attempt < 6; $attempt++) {
        $this->actingAs($user)->putJson(route('user-password.update'), [])->assertUnprocessable();
    }
    $user->update(['must_change_password' => true]);
    $this->postJson(route('temporary-password.update'), [])->assertUnprocessable()
        ->assertJsonValidationErrors('password')->assertJsonMissingValidationErrors('throttle');
});
