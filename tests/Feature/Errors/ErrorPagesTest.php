<?php

use App\Models\User;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * MT-T11.5-01 (OQ-35, D-239; design/03-layout-navigation.md §8, design/05-ux-writing-galat.md §9, 04-security-privacy.md): halaman galat Inertia berbahasa Indonesia untuk
 * 403/404/500/503 pada permintaan halaman; JSON, 419, dan status lain tidak berubah.
 */
const ERR_TEXTS = [
    403 => ['Akses ditolak', 'Anda tidak memiliki akses ke halaman ini.'],
    404 => ['Halaman tidak ditemukan', 'Halaman yang Anda cari tidak ada atau sudah dipindahkan.'],
    500 => ['Terjadi kesalahan', 'Terjadi kesalahan pada server kami. Coba lagi beberapa saat lagi.'],
    503 => ['Layanan sedang tidak tersedia', 'Layanan sedang dalam pemeliharaan. Coba lagi beberapa saat lagi.'],
    419 => ['Halaman kedaluwarsa', 'Halaman ini sudah terlalu lama dibuka. Muat ulang halaman, lalu coba lagi.'],
];

beforeEach(function () {
    config(['app.debug' => false]);
    Route::middleware('web')->group(function () {
        Route::get('/_uji/galat-403', fn () => abort(403));
        Route::get('/_uji/galat-500', fn () => throw new RuntimeException('RAHASIA-INTERNAL-500'));
        Route::get('/_uji/galat-503', fn () => abort(503));
        Route::get('/_uji/galat-teks', fn () => abort(403, 'PESAN-KHUSUS-ABORT'));
        Route::get('/_uji/galat-419', fn () => abort(419));
        Route::post('/_uji/galat-419', fn () => throw new TokenMismatchException('RAHASIA-TOKEN-419'));
        Route::get('/_uji/galat-405', fn () => abort(405));
    });
});

it('OQ-35: tiap status merender errors/show dengan kode HTTP yang sama, judul dan kalimat persis', function (int $status, string $path) {
    $this->get($path)->assertStatus($status)->assertInertia(fn (Assert $page) => $page->component('errors/show')
        ->where('status', $status)->where('title', ERR_TEXTS[$status][0])->where('message', ERR_TEXTS[$status][1]));
})->with([
    '403' => [403, '/_uji/galat-403'],
    '404 rute tak ada' => [404, '/tidak-ada-halaman-ini'],
    '500' => [500, '/_uji/galat-500'],
    '503' => [503, '/_uji/galat-503'],
    '419 GET (D-251 butir 2)' => [419, '/_uji/galat-419'],
]);

it('OQ-35: halaman galat tidak membocorkan pesan exception, nama model, atau id', function () {
    $staff = User::factory()->doctor()->withCurrentConsent()->create();

    $notFound = $this->actingAs($staff)->get('/staff/appointments/987654')->assertNotFound();
    $boom = $this->get('/_uji/galat-500')->assertStatus(500);
    $custom = $this->get('/_uji/galat-teks')->assertForbidden();

    // `url` pada data-page Inertia memang alamat yang diminta pengguna sendiri; yang diperiksa: props dan isi halaman.
    expect(json_encode($notFound->viewData('page')['props']))->not->toContain('987654');
    foreach ([$notFound, $boom, $custom] as $response) {
        $html = $response->getContent();
        expect($html)->not->toContain('App\\Models')->not->toContain('RAHASIA-INTERNAL-500')
            ->not->toContain('PESAN-KHUSUS-ABORT')->not->toContain('No query results');
    }
    $notFound->assertInertia(fn (Assert $page) => $page->component('errors/show')->where('status', 404));
});

it('OQ-35: 403 karena izin (pasien membuka halaman petugas) merender halaman galat dengan status 403', function () {
    $patient = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();

    $this->actingAs($patient)->get('/staff/queue')->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page->component('errors/show')->where('status', 403));
});

it('OQ-35: permintaan Inertia (XHR) juga mendapat halaman galat dengan kode status yang sama', function () {
    $staff = User::factory()->doctor()->withCurrentConsent()->create();

    $this->actingAs($staff)->get('/staff/appointments/987654', ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html, application/xhtml+xml'])
        ->assertNotFound()->assertJsonPath('component', 'errors/show')->assertJsonPath('props.status', 404);
});

it('OQ-35: permintaan JSON tidak berubah — tetap JSON, bukan halaman Inertia', function (string $path, int $status) {
    $response = $this->getJson($path)->assertStatus($status);

    expect($response->headers->get('content-type'))->toContain('application/json')->and($response->getContent())->not->toContain('errors/show');
})->with([['/tidak-ada-halaman-ini', 404], ['/_uji/galat-403', 403], ['/_uji/galat-503', 503]]);

it('OQ-35: APP_DEBUG=true — exception tak tertangani (500) tetap memakai halaman debug Laravel; 403/404/503 tetap halaman galat kita', function () {
    config(['app.debug' => true]);

    $boom = $this->get('/_uji/galat-500')->assertStatus(500);
    expect($boom->getContent())->toContain('RAHASIA-INTERNAL-500')->not->toContain('<div id="app"');
    $this->get('/_uji/galat-503')->assertStatus(503)->assertInertia(fn (Assert $page) => $page->component('errors/show')->where('status', 503));
    $this->get('/tidak-ada-halaman-ini')->assertNotFound()->assertInertia(fn (Assert $page) => $page->component('errors/show')->where('status', 404));
});

it('OQ-35: mode pemeliharaan nyata tetap 503 dan merender halaman galat', function () {
    // Driver cache (array, per proses): mode pemeliharaan berbasis file (`storage/framework/down`) bersama semua proses uji paralel.
    config(['app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'array']);
    app()->maintenanceMode()->activate(['retry' => 60]);

    try {
        $this->get('/login')->assertStatus(503)->assertInertia(fn (Assert $page) => $page->component('errors/show')->where('status', 503));
    } finally {
        app()->maintenanceMode()->deactivate();
    }
});

it('OQ-35: tamu dan pengguna login sama-sama mendapat halaman; props bersama auth tersedia hanya bila ada pengguna', function () {
    $this->get('/_uji/galat-403')->assertInertia(fn (Assert $page) => $page->where('auth.user', null));
    $staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->actingAs($staff)->get('/_uji/galat-403')->assertInertia(fn (Assert $page) => $page->where('auth.user.id', $staff->id));
});

it('D-251 butir 2: POST form/Inertia yang token-nya kedaluwarsa (TokenMismatchException) merender halaman 419 Indonesia tanpa pesan exception', function () {
    $html = $this->post('/_uji/galat-419')->assertStatus(419)
        ->assertInertia(fn (Assert $page) => $page->component('errors/show')->where('status', 419)
            ->where('title', ERR_TEXTS[419][0])->where('message', ERR_TEXTS[419][1]));
    expect($html->getContent())->not->toContain('RAHASIA-TOKEN-419')->not->toContain('Page Expired');

    $this->post('/_uji/galat-419', [], ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html, application/xhtml+xml'])
        ->assertStatus(419)->assertJsonPath('component', 'errors/show')->assertJsonPath('props.status', 419)
        ->assertJsonPath('props.title', ERR_TEXTS[419][0]);
});

it('D-251 butir 2: respons JSON 419 tidak berubah — tetap JSON bawaan, bukan halaman Inertia', function () {
    $response = $this->postJson('/_uji/galat-419')->assertStatus(419);

    expect($response->headers->get('content-type'))->toContain('application/json')->and($response->getContent())->not->toContain('errors/show');
});

it('OQ-35, D-251: status lain di luar keputusan (405) tidak berubah — tetap halaman bawaan Laravel, bukan errors/show', function () {
    $response = $this->get('/_uji/galat-405')->assertStatus(405);

    expect($response->getContent())->not->toContain('errors/show');
});
