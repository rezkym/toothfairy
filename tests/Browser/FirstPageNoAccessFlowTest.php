<?php

use App\Models\User;

/**
 * MT-T10.6-01 (jalur M11, D-247; OQ-28, D-241 butir 1): halaman pertama Admin tanpa cabang dan akun tanpa role di browser —
 * teks keterangan, aksi "Pengaturan akun", item menu "Dashboard" Admin tanpa cabang menuju halaman yang sama, tanpa scroll
 * horizontal di 390/768/1440, fokus keyboard. Isi per kondisi: Feature `DashboardEntryTest` dan Vitest `dashboard.test.tsx`.
 */
it('OQ-28: Admin tanpa cabang membuka /dashboard — keterangan "belum ditetapkan ke cabang"; tanpa scroll horizontal', function () {
    $admin = User::factory()->withCurrentConsent()->create();
    $admin->assignRole('admin');
    $this->actingAs($admin);

    $page = visit('/dashboard');

    // assertScript diulang otomatis sampai benar atau waktu habis; pemeriksaan gulir berlaku di tiap lebar 390/768/1440.
    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertSee('Akun Anda belum ditetapkan ke cabang. Hubungi Superadmin.')
            ->assertScript('document.querySelector(\'[data-test="no-access-page"] h2\').textContent', 'Belum ada cabang')
            ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);
    }
});

it('OQ-28: akun tanpa role — keterangan "belum memiliki peran"; "Pengaturan akun" membawa ke pengaturan dan fokus terlihat', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $this->actingAs($user);

    $page = visit('/dashboard')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertSee('Akun Anda belum memiliki peran. Hubungi Superadmin.');
    $page->script('() => document.querySelector(\'[data-test="no-access-settings-link"]\').focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->click('@no-access-settings-link')
        ->assertPathBeginsWith('/settings');
});
