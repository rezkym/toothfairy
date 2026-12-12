<?php

use Tests\TestCase;

uses(TestCase::class);

// MT-T11.10-02, D-251 butir 3, D-278 (3), 06-testing-konvensi.md §Judul tab dan nama aplikasi: nama aplikasi `Klinik Gigi Dr. Edrizal`.
it('D-251 butir 3, D-278 (3), 06-testing-konvensi.md §Judul tab dan nama aplikasi: nama aplikasi bawaan Klinik Gigi Dr. Edrizal ketika APP_NAME tidak diset', function () {
    // phpunit.xml memasang APP_NAME (D-278): variabel dari luar Dotenv tidak bisa dihapus lewat Env::getRepository()->clear(),
    // jadi dikosongkan langsung di ketiga sumber yang dibaca env() (putenv, $_ENV, $_SERVER) lalu dikembalikan.
    $previousEnv = $_ENV['APP_NAME'] ?? null;
    $previousServer = $_SERVER['APP_NAME'] ?? null;
    $previousPutenv = getenv('APP_NAME');

    unset($_ENV['APP_NAME'], $_SERVER['APP_NAME']);
    putenv('APP_NAME');

    try {
        expect((require base_path('config/app.php'))['name'])->toBe('Klinik Gigi Dr. Edrizal');
    } finally {
        if ($previousEnv !== null) {
            $_ENV['APP_NAME'] = $previousEnv;
        }
        if ($previousServer !== null) {
            $_SERVER['APP_NAME'] = $previousServer;
        }
        if ($previousPutenv !== false) {
            putenv('APP_NAME='.$previousPutenv);
        }
    }
});

it('D-251 butir 3, D-278 (3): .env.example memuat APP_NAME="Klinik Gigi Dr. Edrizal"', function () {
    expect(file_get_contents(base_path('.env.example')))->toContain("\nAPP_NAME=\"Klinik Gigi Dr. Edrizal\"\n");
});

it('D-278 (5d): .env.example tidak memuat VITE_APP_NAME karena tidak dibaca kode mana pun', function () {
    expect(file_get_contents(base_path('.env.example')))->not->toContain('VITE_APP_NAME');
});
