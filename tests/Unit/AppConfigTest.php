<?php

use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

uses(TestCase::class);

it('menyimpan waktu dalam zona UTC', function () {
    expect(config('app.timezone'))->toBe('UTC');
});

it('memakai locale bahasa Indonesia', function () {
    expect(config('app.locale'))->toBe('id');
});

it('menampilkan nama atribut field dalam bahasa Indonesia pada pesan validasi', function () {
    $validator = Validator::make(['phone' => ''], ['phone' => ['required']]);

    expect(__('validation.attributes.phone'))->toBe('nomor HP')
        ->and($validator->errors()->first('phone'))->toMatch('/nomor HP/i')
        ->and($validator->errors()->first('phone'))->not->toContain('phone');
});
