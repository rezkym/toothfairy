<?php

use App\Enums\SystemSettingKey;
use Tests\TestCase;

uses(TestCase::class);

it('hanya mengizinkan key sesuai schema §4.12', function () {
    expect(array_map(fn (SystemSettingKey $case) => $case->value, SystemSettingKey::cases()))
        ->toBe(['default_session_capacity']);
});
