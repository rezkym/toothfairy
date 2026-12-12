<?php

use App\Models\User;

// Pengganti Browser AppShellTest "D-16: html memakai lang="id"": atribut ada di Blade, jadi dibuktikan pada HTML respons.
it('D-16: html memakai lang="id" di halaman kerangka aplikasi (design/06-accessibility.md §Bahasa dan judul halaman)', function () {
    $this->actingAs(User::factory()->withCurrentConsent()->create());

    $this->get('/dashboard')->assertOk()->assertSee('<html lang="id"', false);
});
