<?php

use App\Actions\Consents\PublishConsentText;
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
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-08 10:00:00', 'UTC'));
});

it('TC-53, domains/01-auth-account/spec.md §Registrasi, sesi dan persetujuan: seluruh route web lain memerlukan persetujuan versi aktif', function (string $method, string $path) {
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

it('TC-53, 02-architecture.md §Gerbang middleware: urutan gerbang adalah auth lalu password lalu persetujuan', function () {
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

it('TC-53, D-64, domains/01-auth-account/ui.md §1: halaman mengirim teks aktif dan penanda persetujuan sebelumnya tanpa rahasia', function (bool $hasPreviousConsent, ?string $publishedAt) {
    $user = User::factory()->create();
    if ($hasPreviousConsent) {
        $old = ConsentText::factory()->create(['version' => 1, 'is_active' => false]);
        Consent::factory()->create(['user_id' => $user->id, 'consent_text_id' => $old->id]);
    }
    $active = ConsentText::factory()->create([
        'version' => 2, 'is_active' => true, 'title' => 'Pemberitahuan Privasi Fiktif',
        'body' => "Isi **fiktif**.\n\n1. Persetujuan data.", 'published_at' => $publishedAt,
    ]);

    $this->actingAs($user)->get('/consent')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/accept-consent')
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

    $this->actingAs(User::factory()->create())->get('/consent')
        ->assertInertia(fn (Assert $page) => $page->component('auth/accept-consent')
            ->where('hasPreviousConsent', false));
});

it('AUTH-15, domains/01-auth-account/spec.md §Registrasi, sesi dan persetujuan, D-64: setuju mencatat akun versi waktu dan IP lalu membuka akses', function (string $ipAddress) {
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
    $this->actingAs($user)->get('/consent')->assertOk();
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
    $this->get('/consent')->assertOk();
    $this->post('/consent', ['consent_text_id' => $active->id, 'consent_accepted' => true])
        ->assertSessionHasNoErrors()->assertRedirect('/dashboard');
    $this->get('/dashboard')->assertOk();

    expect($user->refresh()->must_change_password)->toBeFalse();
    $this->assertDatabaseHas('consents', [
        'user_id' => $user->id, 'consent_text_id' => $active->id,
        'accepted_at' => '2026-11-08 10:00:00', 'ip_address' => '127.0.0.1',
    ]);
});

it('TC-53, OPS-09, D-216: Superadmin menyimpan lalu mengaktifkan versi baru; pengguna diminta setuju ulang dan bukti lama tetap terikat versi lama', function () {
    $v1 = ConsentText::factory()->create(['version' => 1, 'is_active' => true]);
    $user = User::factory()->create();
    Consent::factory()->create(['user_id' => $user->id, 'consent_text_id' => $v1->id, 'accepted_at' => '2026-11-07 08:00:00', 'ip_address' => '192.0.2.1']);
    $admin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');

    $this->actingAs($user)->get('/dashboard')->assertOk();
    $this->actingAs($admin)->post('/admin/consent-texts', ['consent_type' => 'privacy_notice', 'title' => 'Versi Dua', 'body' => 'Isi versi dua.'])
        ->assertSessionHasNoErrors();
    $v2 = ConsentText::query()->where('version', 2)->sole();
    $this->actingAs($user)->get('/dashboard')->assertOk();
    $this->actingAs($admin)->post('/admin/consent-texts/'.$v2->id.'/activate')->assertSessionHasNoErrors();

    $this->actingAs($user)->get('/dashboard')->assertRedirect('/consent');
    $this->actingAs($admin)->get('/dashboard')->assertRedirect('/consent');
    expect(Consent::query()->where('user_id', $user->id)->pluck('consent_text_id')->all())->toBe([$v1->id]);

    $this->actingAs($user)->post('/consent', ['consent_text_id' => $v2->id, 'consent_accepted' => true])
        ->assertSessionHasNoErrors()->assertRedirect('/dashboard');
    $this->get('/dashboard')->assertOk();

    expect(Consent::query()->where('user_id', $user->id)->orderBy('id')->pluck('consent_text_id')->all())->toBe([$v1->id, $v2->id])
        ->and(Consent::query()->where('consent_text_id', $v1->id)->where('user_id', $user->id)->sole()->accepted_at->toDateTimeString())
        ->toBe('2026-11-07 08:00:00');
});

it('TC-53, domains/01-auth-account/spec.md §Registrasi, sesi dan persetujuan, D-216: login berikutnya sesudah versi baru aktif berakhir di persetujuan', function () {
    $v1 = ConsentText::factory()->create(['version' => 1, 'is_active' => true]);
    $user = User::factory()->create();
    Consent::factory()->create(['user_id' => $user->id, 'consent_text_id' => $v1->id]);
    $v2 = ConsentText::factory()->create(['version' => 2]);
    app(PublishConsentText::class)->handle($v2, User::factory()->create());

    $this->post('/login', ['phone' => $user->phone, 'password' => 'password'])->assertRedirect('/dashboard');
    $this->get('/dashboard')->assertRedirect('/consent');
});

it('OPS-09, TC-53, D-216 (keputusan USER): rollback ke versi lama menilai ulang bukti per versi aktif dan tiap langkah tercatat di audit consents', function () {
    $v1 = ConsentText::factory()->create(['version' => 1, 'is_active' => true]);
    $admin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $onlyV1 = User::factory()->create();
    Consent::factory()->create(['user_id' => $onlyV1->id, 'consent_text_id' => $v1->id]);
    $v2 = ConsentText::factory()->create(['version' => 2]);
    $onlyV2 = User::factory()->create();
    Consent::factory()->create(['user_id' => $onlyV2->id, 'consent_text_id' => $v2->id]);
    Consent::factory()->create(['user_id' => $admin->id, 'consent_text_id' => $v2->id]);

    $this->actingAs($admin)->post('/admin/consent-texts/'.$v2->id.'/activate')->assertSessionHasNoErrors();
    $this->actingAs($onlyV1)->get('/dashboard')->assertRedirect('/consent');
    $this->actingAs($onlyV2)->get('/dashboard')->assertOk();

    $this->actingAs($admin)->post('/admin/consent-texts/'.$v1->id.'/activate')->assertSessionHasNoErrors();
    $this->actingAs($onlyV1)->get('/dashboard')->assertOk();
    $this->actingAs($onlyV2)->get('/dashboard')->assertRedirect('/consent');

    expect(ConsentText::query()->where('is_active', true)->pluck('id')->all())->toBe([$v1->id])
        ->and(Consent::query()->count())->toBe(4);
    expect(Activity::query()->where('log_name', 'consents')->orderBy('id')->get()->map(fn (Activity $audit) => [
        $audit->description, $audit->causer_id, $audit->subject_id, $audit->properties->all(),
    ])->all())->toEqual([
        ['publish_consent_text', $admin->id, $v2->id, ['consent_type' => 'privacy_notice', 'version' => 2, 'previous_version' => 1]],
        ['publish_consent_text', $admin->id, $v1->id, ['consent_type' => 'privacy_notice', 'version' => 1, 'previous_version' => 2]],
    ]);
});
