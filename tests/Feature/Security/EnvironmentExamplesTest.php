<?php

it('D-415, D-417, D-427, D-587 mengatur cookie sesi untuk HTTP dan level log sesuai lingkungan', function (string $file, string $level) {
    $example = file_get_contents(base_path($file));

    expect($example)->toContain("\nSESSION_SECURE_COOKIE=false\n")
        ->toContain("\nLOG_LEVEL={$level}\n");
})->with([
    'lokal' => ['.env.example', 'debug'],
    'staging' => ['.env.staging.example', 'info'],
]);
