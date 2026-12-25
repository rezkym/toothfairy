<?php

use Tests\TestCase;

uses(TestCase::class);

// Test karakterisasi untuk pemindahan pembantu pengosong variabel lingkungan.
// MT-T11.10-02, D-251 butir 3, D-278 (3), 06-testing-konvensi.md §Judul tab dan nama aplikasi: nama aplikasi `Klinik Gigi Dr. Edrizal`.
it('D-251 butir 3, D-278 (3), 06-testing-konvensi.md §Judul tab dan nama aplikasi: nama aplikasi bawaan Klinik Gigi Dr. Edrizal ketika APP_NAME tidak diset', function () {
    withoutEnvironment(['APP_NAME', 'MAIL_FROM_NAME', 'LOG_SLACK_USERNAME'], function () {
        expect((require base_path('config/app.php'))['name'])->toBe('Klinik Gigi Dr. Edrizal');
    });
});

it('D-1081: nama pengirim email bawaan sama dengan nama aplikasi', function () {
    withoutEnvironment(['APP_NAME', 'MAIL_FROM_NAME', 'LOG_SLACK_USERNAME'], function () {
        $appName = (require base_path('config/app.php'))['name'];

        expect((require base_path('config/mail.php'))['from']['name'])->toBe($appName);
    });
});

it('D-1081: nama pengguna Slack bawaan sama dengan nama aplikasi', function () {
    withoutEnvironment(['APP_NAME', 'MAIL_FROM_NAME', 'LOG_SLACK_USERNAME'], function () {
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
