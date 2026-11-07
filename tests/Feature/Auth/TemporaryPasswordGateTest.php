<?php

use App\Actions\Auth\ChangeTemporaryPassword;
use App\Actions\Auth\InvalidateOtherSessions;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Models\User;
use App\Support\TemporaryPassword;
use Carbon\CarbonImmutable;
use Database\Seeders\ConsentTextSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\Finder\Finder;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-08 10:00:00', 'UTC'));
});

it('AUTH-06, D-36: factory akun sementara memakai hash dari konstanta tunggal', function () {
    $user = User::factory()->temporaryAccount()->create();

    expect(TemporaryPassword::VALUE)->toBe('12345678')
        ->and($user->must_change_password)->toBeTrue()
        ->and(Hash::check(TemporaryPassword::VALUE, $user->password))->toBeTrue()
        ->and($user->password)->not->toBe(TemporaryPassword::VALUE);
});

it('D-36: nilai password sementara hanya muncul pada satu file di app', function () {
    $matchingFiles = [];
    foreach (Finder::create()->files()->in(app_path()) as $file) {
        if (str_contains($file->getContents(), '12345678')) {
            $matchingFiles[] = $file->getRelativePathname();
        }
    }

    expect($matchingFiles)->toBe(['Support/TemporaryPassword.php']);
});

it('AUTH-07, TC-08: semua route web lain terkunci selama password belum diganti', function (string $method, string $path) {
    $user = User::factory()->temporaryAccount()->create();

    $this->actingAs($user)->call($method, $path)
        ->assertRedirect('/password/change-temporary');
})->with([
    ['GET', '/'],
    ['GET', '/dashboard'],
    ['GET', '/settings'],
    ['GET', '/settings/profile'],
    ['PATCH', '/settings/profile'],
    ['GET', '/settings/security'],
    ['PUT', '/settings/password'],
    ['GET', '/user/confirm-password'],
    ['POST', '/user/confirm-password'],
    ['GET', '/user/confirmed-password-status'],
]);

it('AUTH-07, TC-09: route web baru ikut terkunci sebelum handler membaca data', function () {
    Route::middleware(['web', 'auth'])->get('/_test/medical-history', fn () => response('data medis'));
    $user = User::factory()->temporaryAccount()->create();

    $this->actingAs($user)->get('/_test/medical-history')
        ->assertRedirect('/password/change-temporary')
        ->assertDontSee('data medis');
});

it('AUTH-07, system design §3: middleware auth berjalan sebelum gerbang password', function () {
    $this->get('/dashboard')->assertRedirect(route('login'));
    $route = Route::getRoutes()->getByName('dashboard');
    $middleware = app('router')->gatherRouteMiddleware($route);

    expect($middleware)->toContain(Authenticate::class, EnsurePasswordIsChanged::class)
        ->and(array_search(Authenticate::class, $middleware, true))
        ->toBeLessThan(array_search(EnsurePasswordIsChanged::class, $middleware, true));
});

it('AUTH-07, D-62: tamu tetap bisa membuka login dan registrasi', function () {
    $this->seed(ConsentTextSeeder::class);

    $this->get(route('login'))->assertOk();
    $this->get(route('register'))->assertOk();
});

it('AUTH-07, D-62: route ganti password memerlukan login', function (string $method) {
    $this->call($method, '/password/change-temporary')->assertRedirect(route('login'));
})->with(['GET', 'POST']);

it('AUTH-07, D-62: halaman ganti password menampilkan kontrak Inertia tanpa password akun', function () {
    $user = User::factory()->temporaryAccount()->create();

    // Bagian A disetujui: bagian B wajib menghapus withoutVite dan false setelah halaman/build tersedia.
    $this->withoutVite();
    $this->actingAs($user)->get('/password/change-temporary')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/change-temporary-password', false)
            ->where('passwordRules', 'minlength: 8;')
            ->missing('password')
            ->missing('auth.user.password')
            ->missing('auth.user.remember_token'),
        )->assertDontSee('12345678');
});

it('AUTH-07, D-62: pengecualian persetujuan disiapkan dengan nama route persis', function (string $method, string $name) {
    Route::middleware(['web', 'auth'])->match([$method], '/_test/consent', fn () => response()->noContent())
        ->name($name);
    $user = User::factory()->temporaryAccount()->create();

    $this->actingAs($user)->call($method, '/_test/consent')->assertNoContent();
})->with([['GET', 'consent.edit'], ['POST', 'consent.store']]);

it('AUTH-07, D-62: nama mirip pengecualian tidak membuka gerbang', function (string $name) {
    Route::middleware(['web', 'auth'])->get('/_test/other-route', fn () => response()->noContent())->name($name);
    $user = User::factory()->temporaryAccount()->create();

    $this->actingAs($user)->get('/_test/other-route')->assertRedirect('/password/change-temporary');
})->with(['consent.other', 'temporary-password.other', 'logout.other']);

it('AUTH-07: akun sementara tetap dapat keluar', function () {
    $user = User::factory()->temporaryAccount()->create();

    $this->actingAs($user)->post(route('logout'))->assertRedirect(route('home'));

    $this->assertGuest();
});

it('AUTH-07: akun tanpa kewajiban ganti password dapat membuka dashboard', function () {
    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk();
});

it('D-62: GET akun tanpa flag diarahkan ke dashboard', function () {
    $this->actingAs(User::factory()->create())->get('/password/change-temporary')
        ->assertRedirect(route('dashboard'));
});

it('D-62: POST akun tanpa flag ditolak tanpa mengubah password sesi atau audit', function () {
    $user = User::factory()->create();
    $previousPassword = $user->password;
    DB::table('sessions')->insert([
        'id' => 'sesi-tetap', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp,
    ]);

    $this->actingAs($user)->post('/password/change-temporary', [
        'password' => 'SandiBaru!927', 'password_confirmation' => 'SandiBaru!927',
    ])->assertForbidden();

    expect($user->refresh()->password)->toBe($previousPassword)
        ->and($user->must_change_password)->toBeFalse();
    $this->assertDatabaseHas('sessions', ['id' => 'sesi-tetap', 'user_id' => $user->id]);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-62: Action menolak akun tanpa flag meski dipanggil di luar HTTP', function () {
    $user = User::factory()->create();
    $previousPassword = $user->password;

    expect(fn () => app(ChangeTemporaryPassword::class)->handle($user, 'SandiBaru!927', 'sesi-aktif'))
        ->toThrow(AuthorizationException::class);

    expect($user->refresh()->password)->toBe($previousPassword)
        ->and($user->must_change_password)->toBeFalse();
    $this->assertDatabaseCount('activity_log', 0);
});

it('AUTH-07, D-62: password baru wajib string minimal delapan karakter dan terkonfirmasi', function (array $attributes) {
    $user = User::factory()->temporaryAccount()->create();
    $previousPassword = $user->password;

    $this->actingAs($user)->from('/password/change-temporary')
        ->post('/password/change-temporary', $attributes)
        ->assertRedirect('/password/change-temporary')
        ->assertSessionHasErrors('password')
        ->assertSessionMissing('_old_input.password')
        ->assertSessionMissing('_old_input.password_confirmation');

    expect($user->refresh()->password)->toBe($previousPassword)
        ->and($user->must_change_password)->toBeTrue();
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    [[]],
    [['password' => ['bukan string'], 'password_confirmation' => 'SandiBaru!927']],
    [['password' => 'pendek', 'password_confirmation' => 'pendek']],
    [['password' => 'SandiBaru!927']],
    [['password' => 'SandiBaru!927', 'password_confirmation' => 'berbeda']],
]);

it('AUTH-07, TC-08, D-62: password baru tidak boleh sama dengan password sementara', function () {
    $user = User::factory()->temporaryAccount()->create();
    $previousPassword = $user->password;

    $this->actingAs($user)->from('/password/change-temporary')->post('/password/change-temporary', [
        'password' => '12345678',
        'password_confirmation' => '12345678',
    ])->assertRedirect('/password/change-temporary')
        ->assertSessionHasErrors(['password' => 'Buat password baru yang berbeda dari password sementara.']);

    expect($user->refresh()->password)->toBe($previousPassword)
        ->and($user->must_change_password)->toBeTrue();
    $this->assertDatabaseCount('activity_log', 0);
});

it('AUTH-07, security §2.1: Action juga menolak nilai password sementara', function () {
    $user = User::factory()->temporaryAccount()->create();

    expect(fn () => app(ChangeTemporaryPassword::class)->handle($user, '12345678', 'sesi-aktif'))
        ->toThrow(ValidationException::class, 'Buat password baru yang berbeda dari password sementara.');

    expect($user->refresh()->must_change_password)->toBeTrue();
});

it('AUTH-07, TC-08, D-62: mengganti hash membuka gerbang lalu memberi flash sukses', function () {
    $user = User::factory()->temporaryAccount()->create();

    $this->actingAs($user)->post('/password/change-temporary', [
        'password' => 'SandiBaru!927',
        'password_confirmation' => 'SandiBaru!927',
    ])->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));

    expect($user->refresh()->must_change_password)->toBeFalse()
        ->and(Hash::check('SandiBaru!927', $user->password))->toBeTrue()
        ->and(Hash::check('12345678', $user->password))->toBeFalse();
    $this->assertAuthenticatedAs($user);
    $this->get(route('dashboard'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
            'type' => 'success',
            'message' => 'Password Anda berhasil diubah.',
        ]));
});

it('TC-09, D-60: login pertama akun sementara diaudit tanpa kredensial dan menu tetap terkunci', function () {
    $user = User::factory()->temporaryAccount()->create();

    $this->post(route('login.store'), ['phone' => $user->phone, 'password' => '12345678'])
        ->assertSessionHasNoErrors()->assertRedirect('/dashboard');

    $this->get('/dashboard')->assertRedirect('/password/change-temporary');
    $activity = Activity::query()->where('log_name', 'auth')->sole();
    expect($activity->description)->toBe('login')
        ->and($activity->causer_id)->toBe($user->id)
        ->and($activity->properties->sortKeys()->all())->toBe([
            'method' => 'phone_password',
            'result' => 'success',
            'user_id' => $user->id,
        ])
        ->and($activity->toJson())->not->toContain('12345678', $user->password, $user->phone);
});

it('TC-09, D-62: perubahan password diaudit dengan identitas hasil metode tanpa password', function () {
    $user = User::factory()->temporaryAccount()->create();

    $this->actingAs($user)->post('/password/change-temporary', [
        'password' => 'SandiBaru!927',
        'password_confirmation' => 'SandiBaru!927',
    ])->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));

    $activity = Activity::query()->where('log_name', 'auth')->sole();
    expect($activity->description)->toBe('change_password')
        ->and($activity->causer_id)->toBe($user->id)
        ->and($activity->causer_type)->toBe($user->getMorphClass())
        ->and($activity->properties->sortKeys()->all())->toBe([
            'method' => 'temporary_password',
            'result' => 'success',
            'user_id' => $user->id,
        ])
        ->and($activity->toJson())->not->toContain('12345678', 'SandiBaru!927', $user->password, $user->phone);
});

it('security §2, D-62: ganti password menghapus sesi lain sambil mempertahankan sesi aktif dan akun lain', function () {
    config(['session.driver' => 'database']);
    $user = User::factory()->temporaryAccount()->create();
    $otherUser = User::factory()->create();
    $this->post(route('login.store'), ['phone' => $user->phone, 'password' => '12345678'])
        ->assertSessionHasNoErrors();
    $currentSessionId = session()->getId();
    foreach (['sesi-lain' => $user->id, 'sesi-akun-lain' => $otherUser->id, 'sesi-tamu' => null] as $id => $userId) {
        DB::table('sessions')->insert([
            'id' => $id, 'user_id' => $userId, 'payload' => base64_encode(serialize([])), 'last_activity' => now()->timestamp,
        ]);
    }

    $this->withCookie(config('session.cookie'), $currentSessionId)->post('/password/change-temporary', [
        'password' => 'SandiBaru!927',
        'password_confirmation' => 'SandiBaru!927',
    ])->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));

    $this->assertDatabaseMissing('sessions', ['id' => 'sesi-lain']);
    foreach ([$currentSessionId, 'sesi-akun-lain', 'sesi-tamu'] as $sessionId) {
        $this->assertDatabaseHas('sessions', ['id' => $sessionId]);
    }
    expect(session()->getId())->toBe($currentSessionId);
    $this->assertAuthenticatedAs($user);
});

it('security §2: InvalidateOtherSessions menghapus semua sesi akun bila tidak ada sesi aktif tersimpan', function () {
    $user = User::factory()->temporaryAccount()->create();
    DB::table('sessions')->insert([
        'id' => 'sesi-lain', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp,
    ]);

    app(InvalidateOtherSessions::class)->handle($user, 'sesi-aktif-baru');

    $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
});

it('TC-09, D-62: request keenam dibatasi per akun dan form menerima sisa waktu', function () {
    $user = User::factory()->temporaryAccount()->create();
    $this->actingAs($user);
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('/password/change-temporary', [])->assertUnprocessable()
            ->assertJsonValidationErrors('password')->assertJsonMissingValidationErrors('throttle');
    }
    $this->travel(17)->seconds();

    $this->from('/password/change-temporary')->post('/password/change-temporary', [
        'password' => 'SandiBaru!927',
        'password_confirmation' => 'SandiBaru!927',
    ])->assertRedirect('/password/change-temporary')
        ->assertSessionHasErrors(['throttle' => 'Terlalu banyak percobaan mengganti password. Coba lagi dalam 43 detik.'])
        ->assertSessionDoesntHaveErrors('password');

    expect($user->refresh()->must_change_password)->toBeTrue();
    $this->assertDatabaseCount('activity_log', 0);
});

it('TC-09, D-62: JSON pembatasan memakai 422 dan key throttle', function () {
    $user = User::factory()->temporaryAccount()->create();
    $this->actingAs($user);
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('/password/change-temporary', []);
    }

    $this->postJson('/password/change-temporary', [])->assertUnprocessable()
        ->assertJsonValidationErrors(['throttle' => 'Terlalu banyak percobaan mengganti password. Coba lagi dalam 60 detik.'])
        ->assertJsonMissingValidationErrors('password');
});

it('TC-09, security §2.1: batas pulih tepat setelah satu menit', function () {
    $user = User::factory()->temporaryAccount()->create();
    $this->actingAs($user);
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('/password/change-temporary', []);
    }
    $this->travel(60)->seconds();

    $this->post('/password/change-temporary', [
        'password' => 'SandiBaru!927', 'password_confirmation' => 'SandiBaru!927',
    ])->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));
});

it('TC-09, D-62: akun yang sama tetap dibatasi dari IP lain', function () {
    $user = User::factory()->temporaryAccount()->create();
    $this->actingAs($user);
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('/password/change-temporary', []);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.43'])->postJson('/password/change-temporary', [])
        ->assertUnprocessable()->assertJsonValidationErrors('throttle');
});

it('TC-09, D-62: akun lain pada IP yang sama mempunyai batas terpisah', function () {
    $this->actingAs(User::factory()->temporaryAccount()->create());
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('/password/change-temporary', []);
    }

    $this->actingAs(User::factory()->temporaryAccount()->create())->post('/password/change-temporary', [
        'password' => 'SandiBaru!927', 'password_confirmation' => 'SandiBaru!927',
    ])->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));
});
