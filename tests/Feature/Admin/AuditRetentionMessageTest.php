<?php

use App\Models\User;

/*
| Test karakterisasi (refaktor tanpa perubahan perilaku, 06-testing.md §Refaktor tanpa perubahan perilaku): pesan pilihan masa
| simpan diisi dari AuditRetention::YEARS tetapi teksnya sama dengan sebelum refaktor [D-602, D-603].
*/

it('D-602: pesan pilihan masa simpan yang tidak sah memuat pilihan dari konstanta dengan teks yang sama', function () {
    $admin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');

    $this->actingAs($admin)->patchJson('/admin/settings/audit-retention', ['log_name' => 'auth', 'retention' => '4'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['retention' => 'Pilih masa simpan: 1, 2, 3, 5, 10 tahun atau Selamanya.']);
});
