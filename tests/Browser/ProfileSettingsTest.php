<?php

use App\Models\User;

it('DL-01: halaman profil tidak menampilkan aksi hapus akun (TRD §3)', function () {
    $this->actingAs(User::factory()->withCurrentConsent()->create());

    visit('/settings/profile')
        ->assertNoJavaScriptErrors()
        ->assertSee('Profile')
        ->assertDontSee('Delete account')
        ->assertMissing('[data-test="delete-user-button"]');
});

it('D-29, DL-20: halaman profil tidak punya field email karena kolom users.email sudah dihapus', function () {
    $this->actingAs(User::factory()->withCurrentConsent()->create());

    visit('/settings/profile')
        ->assertNoJavaScriptErrors()
        ->assertMissing('input[name="email"]')
        ->assertDontSee('Email address');
});
