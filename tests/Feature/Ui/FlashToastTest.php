<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia as Assert;

// Route khusus test: meniru controller yang mengirim flash `toast` lalu redirect
// (02-architecture.md §Alur request). Tidak ada route demo di aplikasi.
beforeEach(function () {
    Route::middleware('web')->get('/__test/flash-toast', function () {
        Inertia::flash('toast', request()->only(['type', 'message', 'description']));

        return redirect()->route('dashboard');
    });
});

it('DL-48: flash toast jenis :dataset terkirim ke halaman berikutnya', function (string $type) {
    $toast = [
        'type' => $type,
        'message' => 'Pendaftaran disetujui. Nomor antrean 7 untuk Siti Aminah.',
        'description' => 'Sesi Selasa, 10 November 2026.',
    ];

    $this->actingAs(User::factory()->withCurrentConsent()->create())
        ->followingRedirects()
        ->get('/__test/flash-toast?'.http_build_query($toast))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->hasFlash('toast', $toast));
})->with(['success', 'info', 'warning', 'error']);

it('DL-48: description pada flash toast boleh dikosongkan', function () {
    $toast = ['type' => 'success', 'message' => 'Profil tersimpan.'];

    $this->actingAs(User::factory()->withCurrentConsent()->create())
        ->followingRedirects()
        ->get('/__test/flash-toast?'.http_build_query($toast))
        ->assertInertia(fn (Assert $page) => $page
            ->hasFlash('toast', $toast)
            ->missingFlash('toast.description'));
});

it('DL-48: flash toast hanya tampil sekali (tidak terbawa ke halaman berikutnya)', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $toast = ['type' => 'info', 'message' => 'Jadwal sesi Selasa diperbarui petugas.'];

    $this->actingAs($user)
        ->followingRedirects()
        ->get('/__test/flash-toast?'.http_build_query($toast))
        ->assertInertia(fn (Assert $page) => $page->hasFlash('toast'));

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->missingFlash('toast'));
});
