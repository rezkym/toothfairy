<?php

use App\Enums\SystemSettingKey;
use Tests\TestCase;

uses(TestCase::class);

it('hanya mengizinkan key sesuai domains/11-admin-settings/spec.md §6, D-602 (masa simpan catatan audit), dan D-610 (Kontak bantuan); kuota default global dihapus (D-623)', function () {
    expect(array_map(fn (SystemSettingKey $case) => $case->value, SystemSettingKey::cases()))
        ->toBe(['audit_retention', 'help_contact_phone', 'help_contact_hours']);
});
