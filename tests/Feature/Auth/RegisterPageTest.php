<?php

use App\Models\ConsentText;
use Inertia\Testing\AssertableInertia as Assert;

it('AUTH-15, D-59: halaman registrasi mengirim teks persetujuan aktif untuk dialog', function () {
    ConsentText::factory()->create(['version' => 1, 'is_active' => false]);
    $active = ConsentText::factory()->create([
        'version' => 2,
        'title' => 'Pemberitahuan Privasi Fiktif',
        'body' => "Isi **fiktif**.\n\n1. Butir satu.",
        'is_active' => true,
    ]);

    $this->get(route('register'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/register')
            ->where('consentText', [
                'title' => $active->title,
                'body' => $active->body,
                'version' => 2,
            ])
        );
});

it('D-58, D-59: halaman registrasi 404 bila tidak ada teks persetujuan aktif', function () {
    ConsentText::factory()->create(['version' => 1, 'is_active' => false]);

    $this->get(route('register'))->assertNotFound();
});
