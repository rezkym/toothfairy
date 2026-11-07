<?php

use App\Models\User;

it('DL-01: halaman profil tidak menampilkan aksi hapus akun (TRD §3)', function () {
    $this->actingAs(User::factory()->create());

    visit('/settings/profile')
        ->assertNoJavaScriptErrors()
        ->assertSee('Profile')
        ->assertDontSee('Delete account')
        ->assertMissing('[data-test="delete-user-button"]');
});
