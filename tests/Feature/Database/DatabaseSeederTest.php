<?php

use App\Enums\ConsentType;
use Database\Seeders\DatabaseSeeder;

it('T1.3, PRD §15.3: menjalankan seluruh seeder awal secara idempoten tanpa akun contoh', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $this->assertDatabaseCount('roles', 5);
    $this->assertDatabaseCount('permissions', 19);
    $this->assertDatabaseCount('role_has_permissions', 35);
    $this->assertDatabaseCount('clinics', 1);
    $this->assertDatabaseHas('clinics', ['name' => 'Klinik Dr. Edrizal Anis']);
    $this->assertDatabaseCount('branches', 1);
    $this->assertDatabaseHas('branches', ['name' => config('clinic.pilot_branch_name')]);
    $this->assertDatabaseCount('consent_texts', 1);
    $this->assertDatabaseHas('consent_texts', ['consent_type' => ConsentType::PrivacyNotice->value, 'version' => 1, 'is_active' => true]);
    $this->assertDatabaseCount('system_settings', 1);
    $this->assertDatabaseHas('system_settings', ['key' => 'default_session_capacity', 'value' => $this->castAsJson('5')]);
    $this->assertDatabaseCount('users', 0);
});
