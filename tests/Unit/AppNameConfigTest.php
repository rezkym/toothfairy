<?php

use Illuminate\Support\Env;
use Tests\TestCase;

uses(TestCase::class);

// MT-T11.10-02, D-251 butir 3, 02-trd §5: nama aplikasi `Poli Gigi Dr. Edrizal`.
it('D-251 butir 3, 02-trd §5: nama aplikasi bawaan Poli Gigi Dr. Edrizal ketika APP_NAME tidak diset', function () {
    $environment = Env::getRepository();
    $previous = $environment->get('APP_NAME');

    try {
        $environment->clear('APP_NAME');
        expect((require base_path('config/app.php'))['name'])->toBe('Poli Gigi Dr. Edrizal');
    } finally {
        if ($previous !== null) {
            $environment->set('APP_NAME', $previous);
        }
    }
});

it('D-251 butir 3: .env.example memuat APP_NAME="Poli Gigi Dr. Edrizal"', function () {
    expect(file_get_contents(base_path('.env.example')))->toContain("\nAPP_NAME=\"Poli Gigi Dr. Edrizal\"\n");
});
