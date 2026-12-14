<?php

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use Illuminate\Testing\TestResponse;

function assertSecurityHeaders(TestResponse $response): void
{
    $response->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Content-Security-Policy-Report-Only')
        ->assertHeaderMissing('Content-Security-Policy');

    expect($response->headers->get('Content-Security-Policy-Report-Only'))
        ->toContain("default-src 'self'")
        ->not->toContain('report-uri')
        ->not->toContain('report-to');
}

it('D-552, D-588, 04-security-privacy.md §Header keamanan global melindungi halaman publik dan galat tanpa nosniff global', function (string $path, int $status) {
    $response = $this->get($path)->assertStatus($status);

    assertSecurityHeaders($response);
    $response->assertHeaderMissing('X-Content-Type-Options');
})->with([
    'halaman masuk' => ['/login', 200],
    'halaman tidak ditemukan' => ['/tidak-ada-halaman-ini', 404],
]);

it('D-552, D-588, 04-security-privacy.md §Header keamanan global mencakup respons 503 saat pemeliharaan', function () {
    config(['app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'array']);
    app()->maintenanceMode()->activate(['retry' => 60]);

    try {
        assertSecurityHeaders($this->get('/login')->assertStatus(503));
    } finally {
        app()->maintenanceMode()->deactivate();
    }
});

it('D-552, D-588, 04-security-privacy.md §Header keamanan global mempertahankan nosniff pada unduhan', function () {
    Storage::fake('medical');
    $account = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $patient = Patient::query()->where('account_user_id', $account->id)->sole();
    $visit = Visit::factory()->for(Appointment::factory()->for($patient))->create();
    $media = $visit->addMediaFromString("%PDF-1.4\n%%EOF\n")->usingFileName('contoh.pdf')
        ->withCustomProperties(['visible_to_patient' => true])->toMediaCollection('medical_files');

    $response = $this->actingAs($account)->get("/files/{$media->id}/download")->assertOk();

    assertSecurityHeaders($response);
    $response->assertHeader('X-Content-Type-Options', 'nosniff');
});

it('D-552, D-588, 04-security-privacy.md §Header keamanan global membatasi HSTS satu tahun pada JSON produksi HTTPS', function (string $environment, string $scheme, bool $hasTransportSecurity) {
    app()['env'] = $environment;

    $response = $this->getJson("{$scheme}://localhost/up")->assertOk()->assertJsonPath('status', 'up');

    assertSecurityHeaders($response);
    if ($hasTransportSecurity) {
        $response->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    } else {
        $response->assertHeaderMissing('Strict-Transport-Security');
    }
})->with([
    ['production', 'https', true],
    ['production', 'http', false],
    ['staging', 'https', false],
    ['local', 'https', false],
]);

it('D-552, D-588, 04-security-privacy.md §Header keamanan global mengizinkan aset bawaan Laravel hanya pada HTML /up', function () {
    $response = $this->get('/up')->assertOk();

    assertSecurityHeaders($response);
    expect($response->headers->get('Content-Security-Policy-Report-Only'))
        ->toContain('https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4')
        ->toContain('https://fonts.bunny.net');
});

it('D-552, D-588, 04-security-privacy.md §Header keamanan global membatasi sumber Vite ke server pengembangan lokal yang aktif', function (string $environment, ?string $server, ?string $socket) {
    app()['env'] = $environment;
    // Inertia akan menghubungi alamat Vite fiktif untuk render di server bila SSR aktif.
    config(['inertia.ssr.enabled' => false]);
    $disk = Storage::fake('vite');
    Vite::useHotFile($disk->path('hot'));
    if ($server !== null) {
        $disk->put('hot', $server);
    }

    $response = $this->get('/login')->assertOk();

    assertSecurityHeaders($response);
    $policy = $response->headers->get('Content-Security-Policy-Report-Only');
    expect($policy)->toContain("img-src 'self' data:")
        ->toContain("style-src 'self' 'unsafe-inline'")
        ->not->toContain('blob:')
        ->not->toContain('google')
        ->not->toContain('jsdelivr')
        ->not->toContain('bunny.net');

    if ($socket === null) {
        expect($policy)->not->toContain('://')->not->toContain("script-src 'self' 'unsafe-inline'");
    } else {
        expect($policy)->toContain("script-src 'self' 'unsafe-inline' {$server}")
            ->toContain("style-src 'self' 'unsafe-inline' {$server}")
            ->toContain("font-src 'self' {$server}")
            ->toContain("connect-src 'self' {$server} {$socket}");
    }
})->with([
    'lokal tanpa server' => ['local', null, null],
    'lokal HTTP' => ['local', 'http://localhost:5174', 'ws://localhost:5174'],
    'lokal HTTPS' => ['local', 'https://vite.test:5173', 'wss://vite.test:5173'],
    'staging' => ['staging', 'http://localhost:5174', null],
    'production' => ['production', 'http://localhost:5174', null],
]);
