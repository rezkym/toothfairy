<?php

use App\Models\User;

it('D-45: tamu yang membuka / dialihkan ke halaman login', function () {
    $this->get('/')->assertRedirect(route('login'));
});

it('D-45: pengguna yang sudah login dan membuka / dialihkan ke dashboard', function () {
    $this->actingAs(User::factory()->withCurrentConsent()->create())
        ->get('/')
        ->assertRedirect(route('dashboard'));
});

it('D-45: halaman welcome kit sudah dihapus', function () {
    expect(resource_path('js/pages/welcome.tsx'))->not->toBeFile();
});
