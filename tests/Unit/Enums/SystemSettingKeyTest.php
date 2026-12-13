<?php

use App\Enums\SystemSettingKey;
use Tests\TestCase;

uses(TestCase::class);

it('hanya mengizinkan key sesuai domains/11-admin-settings/spec.md §6 dan D-602 (masa simpan catatan audit)', function () {
    expect(array_map(fn (SystemSettingKey $case) => $case->value, SystemSettingKey::cases()))
        ->toBe(['default_session_capacity', 'audit_retention']);
});
