<?php

use Tests\TestCase;

uses(TestCase::class);

/** Kosongkan ketiga sumber env() karena nilai dari luar Dotenv tidak bisa dihapus lewat repositorinya. */
function withoutAppNameEnvironment(Closure $assertions): void
{
    $previous = [];

    foreach (['APP_NAME', 'MAIL_FROM_NAME', 'LOG_SLACK_USERNAME'] as $name) {
        $previous[$name] = [$_ENV[$name] ?? null, $_SERVER[$name] ?? null, getenv($name)];
        unset($_ENV[$name], $_SERVER[$name]);
        putenv($name);
    }

    try {
        $assertions();
    } finally {
        foreach ($previous as $name => [$env, $server, $process]) {
            if ($env !== null) {
                $_ENV[$name] = $env;
            }
            if ($server !== null) {
                $_SERVER[$name] = $server;
            }
            if ($process !== false) {
                putenv($name.'='.$process);
            }
        }
    }
}

// MT-T11.10-02, D-251 butir 3, D-278 (3), 06-testing-konvensi.md §Judul tab dan nama aplikasi: nama aplikasi `Klinik Gigi Dr. Edrizal`.
it('D-251 butir 3, D-278 (3), 06-testing-konvensi.md §Judul tab dan nama aplikasi: nama aplikasi bawaan Klinik Gigi Dr. Edrizal ketika APP_NAME tidak diset', function () {
    withoutAppNameEnvironment(function () {
        expect((require base_path('config/app.php'))['name'])->toBe('Klinik Gigi Dr. Edrizal');
    });
});

it('D-1081: nama pengirim email bawaan sama dengan nama aplikasi', function () {
    withoutAppNameEnvironment(function () {
        $appName = (require base_path('config/app.php'))['name'];

        expect((require base_path('config/mail.php'))['from']['name'])->toBe($appName);
    });
});

it('D-1081: nama pengguna Slack bawaan sama dengan nama aplikasi', function () {
    withoutAppNameEnvironment(function () {
        $appName = (require base_path('config/app.php'))['name'];

        expect((require base_path('config/logging.php'))['channels']['slack']['username'])->toBe($appName);
    });
});

it('D-251 butir 3, D-278 (3): .env.example memuat APP_NAME="Klinik Gigi Dr. Edrizal"', function () {
    expect(file_get_contents(base_path('.env.example')))->toContain("\nAPP_NAME=\"Klinik Gigi Dr. Edrizal\"\n");
});

it('D-278 (5d): .env.example tidak memuat VITE_APP_NAME karena tidak dibaca kode mana pun', function () {
    expect(file_get_contents(base_path('.env.example')))->not->toContain('VITE_APP_NAME');
});
