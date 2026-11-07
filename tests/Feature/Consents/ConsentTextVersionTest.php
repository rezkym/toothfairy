<?php

use App\Enums\ConsentType;
use App\Http\Middleware\EnsureConsentIsCurrent;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Models\Consent;
use App\Models\ConsentText;
use App\Models\User;
use App\Support\TemporaryPassword;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-08 10:00:00', 'UTC'));
});

it('TC-53, PRD §12.7: seluruh route web lain memerlukan persetujuan versi aktif', function (string $method, string $path) {
    ConsentText::factory()->create(['version' => 1, 'is_active' => true]);
    $user = User::factory()->create();

    $this->actingAs($user)->call($method, $path)->assertRedirect('/consent');
})->with([
    ['GET', '/'], ['GET', '/dashboard'], ['GET', '/settings'],
    ['GET', '/settings/profile'], ['PATCH', '/settings/profile'],
    ['GET', '/settings/security'], ['PUT', '/settings/password'],
    ['GET', '/user/confirm-password'], ['POST', '/user/confirm-password'],
    ['GET', '/user/confirmed-password-status'],
]);

it('TC-53, system design §3: urutan gerbang adalah auth lalu password lalu persetujuan', function () {
    $this->get('/dashboard')->assertRedirect(route('login'));
    $middleware = app('router')->gatherRouteMiddleware(Route::getRoutes()->getByName('dashboard'));

    expect($middleware)->toContain(Authenticate::class, EnsurePasswordIsChanged::class, EnsureConsentIsCurrent::class)
        ->and(array_search(Authenticate::class, $middleware, true))
        ->toBeLessThan(array_search(EnsurePasswordIsChanged::class, $middleware, true))
        ->and(array_search(EnsurePasswordIsChanged::class, $middleware, true))
        ->toBeLessThan(array_search(EnsureConsentIsCurrent::class, $middleware, true));
});

it('TC-53: gerbang mencakup route web baru sebelum handler mengirim data', function () {
    Route::middleware(['web', 'auth'])->get('/_test/consent-protected', fn () => response('data medis'));
    ConsentText::factory()->create(['is_active' => true]);

    $this->actingAs(User::factory()->create())->get('/_test/consent-protected')
        ->assertRedirect('/consent')->assertDontSee('data medis');
});

it('TC-53, D-45, D-64: tamu tetap bisa membuka halaman publik dan harus login untuk persetujuan', function () {
    ConsentText::factory()->create(['is_active' => true]);

    $this->get('/')->assertRedirect(route('login'));
    $this->get('/login')->assertOk();
    $this->get('/register')->assertOk();
    $this->get('/consent')->assertRedirect(route('login'));
    $this->post('/consent')->assertRedirect(route('login'));
});

it('TC-53, OPS-09: persetujuan lama tidak membuka akses setelah versi baru diaktifkan', function () {
    $user = User::factory()->create();
    $old = ConsentText::factory()->create(['version' => 1, 'is_active' => true]);
    Consent::factory()->create(['user_id' => $user->id, 'consent_text_id' => $old->id]);
    $this->actingAs($user)->get('/dashboard')->assertOk();

    $old->update(['is_active' => false]);
    ConsentText::factory()->create(['version' => 2, 'is_active' => true]);

    $this->get('/dashboard')->assertRedirect('/consent');
    $this->assertDatabaseCount('consents', 1);
});

it('TC-53: persetujuan milik akun lain tidak membuka akses', function () {
    $active = ConsentText::factory()->create(['is_active' => true]);
    Consent::factory()->create(['consent_text_id' => $active->id]);

    $this->actingAs(User::factory()->create())->get('/dashboard')->assertRedirect('/consent');
});

it('TC-53, D-64, design/06 §1: halaman mengirim teks aktif dan penanda persetujuan sebelumnya tanpa rahasia', function (bool $hasPreviousConsent, ?string $publishedAt) {
    $user = User::factory()->create();
    if ($hasPreviousConsent) {
        $old = ConsentText::factory()->create(['version' => 1, 'is_active' => false]);
        Consent::factory()->create(['user_id' => $user->id, 'consent_text_id' => $old->id]);
    }
    $active = ConsentText::factory()->create([
        'version' => 2, 'is_active' => true, 'title' => 'Pemberitahuan Privasi Fiktif',
        'body' => "Isi **fiktif**.\n\n1. Persetujuan data.", 'published_at' => $publishedAt,
    ]);

    $this->withoutVite()->actingAs($user)->get('/consent')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/accept-consent', false)
            ->where('consentText', [
                'id' => $active->id, 'title' => $active->title, 'body' => $active->body,
                'version' => 2, 'published_at' => $publishedAt === null ? null : '2026-11-07T09:00:00.000000Z',
            ])
            ->where('hasPreviousConsent', $hasPreviousConsent)
            ->missing('auth.user.password')->missing('auth.user.remember_token')
            ->missing('consentText.published_by_user_id')->missing('consents'),
        );
})->with([false, true])->with([null, '2026-11-07 09:00:00']);

it('AUTH-15, D-64: versi dua tanpa riwayat penerimaan tetap merupakan persetujuan pertama', function () {
    ConsentText::factory()->create(['version' => 2, 'is_active' => true]);
    Consent::factory()->create(['consent_text_id' => ConsentText::factory()->create(['version' => 1])->id]);

    $this->withoutVite()->actingAs(User::factory()->create())->get('/consent')
        ->assertInertia(fn (Assert $page) => $page->component('auth/accept-consent', false)
            ->where('hasPreviousConsent', false));
});

it('AUTH-15, PRD §12.7, D-64: setuju mencatat akun versi waktu dan IP lalu membuka akses', function (string $ipAddress) {
    $user = User::factory()->create();
    $active = ConsentText::factory()->create(['version' => 2, 'is_active' => true]);
    $other = User::factory()->create();

    $this->actingAs($user)->withSession(['url.intended' => '/settings/profile'])
        ->withServerVariables(['REMOTE_ADDR' => $ipAddress])->post('/consent', [
            'consent_text_id' => $active->id, 'consent_accepted' => 'on',
            'user_id' => $other->id, 'accepted_at' => '2000-01-01', 'ip_address' => '192.0.2.99',
        ])->assertSessionHasNoErrors()->assertRedirect(route('dashboard'))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Persetujuan Anda berhasil disimpan.']);

    $this->assertDatabaseCount('consents', 1);
    $this->assertDatabaseHas('consents', [
        'user_id' => $user->id, 'consent_text_id' => $active->id,
        'accepted_at' => '2026-11-08 10:00:00', 'ip_address' => $ipAddress,
    ]);
    $this->get('/dashboard')->assertOk();
    $this->get('/consent')->assertRedirect(route('dashboard'));
})->with(['192.0.2.42', '2001:db8::42']);

it('AUTH-15, D-58, D-64: pengiriman ulang mempertahankan waktu dan IP persetujuan awal', function () {
    $user = User::factory()->create();
    $active = ConsentText::factory()->create(['is_active' => true]);
    $consent = Consent::factory()->create([
        'user_id' => $user->id, 'consent_text_id' => $active->id,
        'accepted_at' => '2026-11-07 08:00:00', 'ip_address' => '192.0.2.1',
    ]);

    $this->actingAs($user)->post('/consent', ['consent_text_id' => $active->id, 'consent_accepted' => true])
        ->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));

    $this->assertDatabaseCount('consents', 1);
    expect($consent->refresh()->accepted_at->toDateTimeString())->toBe('2026-11-07 08:00:00')
        ->and($consent->ip_address)->toBe('192.0.2.1');
});

it('AUTH-15, D-64: centang persetujuan wajib dan tidak ada bukti saat ditolak', function (mixed $accepted) {
    $active = ConsentText::factory()->create(['is_active' => true]);

    $this->actingAs(User::factory()->create())->from('/consent')
        ->post('/consent', ['consent_text_id' => $active->id, 'consent_accepted' => $accepted])
        ->assertRedirect('/consent')->assertSessionHasErrors([
            'consent_accepted' => 'Persetujuan penyimpanan dan pemrosesan data wajib disetujui.',
        ]);

    $this->assertDatabaseCount('consents', 0);
})->with([null, false, '0', 'no']);

it('D-64: id teks wajib bilangan bulat dan versi aktif harus dibaca', function (array $attributes, string $message) {
    ConsentText::factory()->create(['is_active' => true]);

    $this->actingAs(User::factory()->create())->postJson('/consent', ['consent_accepted' => true, ...$attributes])
        ->assertUnprocessable()->assertJsonValidationErrors(['consent_text_id' => $message]);

    $this->assertDatabaseCount('consents', 0);
})->with([
    [[], 'Teks persetujuan wajib diisi.'],
    [['consent_text_id' => 'bukan-id'], 'Teks persetujuan harus berupa bilangan bulat.'],
    [['consent_text_id' => 999999999], 'Teks persetujuan telah diperbarui. Muat ulang halaman dan baca versi terbaru.'],
]);

it('TC-53, D-64: versi yang berubah sesudah halaman dibaca harus dibaca ulang sebelum disetujui', function () {
    $user = User::factory()->create();
    $old = ConsentText::factory()->create(['version' => 1, 'is_active' => true]);
    $this->withoutVite()->actingAs($user)->get('/consent')->assertOk();
    $old->update(['is_active' => false]);
    ConsentText::factory()->create(['version' => 2, 'is_active' => true]);

    $this->from('/consent')->post('/consent', ['consent_text_id' => $old->id, 'consent_accepted' => true])
        ->assertRedirect('/consent')->assertSessionHasErrors([
            'consent_text_id' => 'Teks persetujuan telah diperbarui. Muat ulang halaman dan baca versi terbaru.',
        ]);

    $this->assertDatabaseCount('consents', 0);
});

it('D-64: tanpa teks aktif gerbang dan endpoint persetujuan menolak tanpa merekam persetujuan', function (string $method, string $path) {
    ConsentText::factory()->create(['is_active' => false]);

    $this->actingAs(User::factory()->create())->call($method, $path, [
        'consent_text_id' => 1, 'consent_accepted' => true,
    ])->assertNotFound();

    $this->assertDatabaseCount('consents', 0);
})->with([['GET', '/dashboard'], ['GET', '/consent'], ['POST', '/consent']]);

it('AUTH-15, TC-53: pengguna belum setuju tetap dapat keluar', function () {
    $this->actingAs(User::factory()->create())->post(route('logout'))->assertRedirect('/');

    $this->assertGuest();
});

it('TC-53, D-64: pengecualian gerbang memakai nama route persis', function (string $name) {
    ConsentText::factory()->create(['is_active' => true]);
    Route::middleware(['web', 'auth'])->get('/_test/consent-exception', fn () => response()->noContent())->name($name);

    $this->actingAs(User::factory()->create())->get('/_test/consent-exception')->assertRedirect('/consent');
})->with(['consent.other', 'temporary-password.other', 'logout.other']);

it('AUTH-15, TC-08, D-64: akun buatan petugas mengganti password dahulu lalu menyetujui pada login pertama', function () {
    $user = User::factory()->temporaryAccount()->create();
    $active = ConsentText::factory()->create(['consent_type' => ConsentType::PrivacyNotice, 'is_active' => true]);

    $this->post('/login', ['phone' => $user->phone, 'password' => TemporaryPassword::VALUE])->assertRedirect('/dashboard');
    $this->get('/dashboard')->assertRedirect('/password/change-temporary');
    $this->get('/consent')->assertRedirect('/password/change-temporary');
    $this->post('/consent', ['consent_text_id' => $active->id, 'consent_accepted' => true])->assertForbidden();
    $this->assertDatabaseCount('consents', 0);
    $this->get('/password/change-temporary')->assertOk();
    $this->post('/password/change-temporary', [
        'password' => 'SandiBaru!927', 'password_confirmation' => 'SandiBaru!927',
    ])->assertSessionHasNoErrors()->assertRedirect('/dashboard');
    $this->get('/dashboard')->assertRedirect('/consent');
    $this->withoutVite()->get('/consent')->assertOk();
    $this->post('/consent', ['consent_text_id' => $active->id, 'consent_accepted' => true])
        ->assertSessionHasNoErrors()->assertRedirect('/dashboard');
    $this->get('/dashboard')->assertOk();

    expect($user->refresh()->must_change_password)->toBeFalse();
    $this->assertDatabaseHas('consents', [
        'user_id' => $user->id, 'consent_text_id' => $active->id,
        'accepted_at' => '2026-11-08 10:00:00', 'ip_address' => '127.0.0.1',
    ]);
});
