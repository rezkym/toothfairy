<?php

use App\Enums\ConsentType;
use Database\Seeders\DatabaseSeeder;

it('T1.3, T2.8, D-88, D-394: menjalankan seeder awal dan demo secara idempoten hanya local/testing/staging', function (string $environment) {
    app()['env'] = $environment;
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $this->assertDatabaseCount('roles', 5);
    $this->assertDatabaseCount('permissions', 19);
    $this->assertDatabaseCount('role_has_permissions', 48);
    $this->assertDatabaseCount('clinics', 1);
    $this->assertDatabaseHas('clinics', ['name' => 'Klinik Dr. Edrizal Anis']);
    $this->assertDatabaseCount('branches', 1);
    $this->assertDatabaseHas('branches', ['name' => config('clinic.pilot_branch_name')]);
    $this->assertDatabaseCount('consent_texts', 1);
    $this->assertDatabaseHas('consent_texts', ['consent_type' => ConsentType::PrivacyNotice->value, 'version' => 1, 'is_active' => true]);
    $this->assertDatabaseCount('system_settings', 0);
    $this->assertDatabaseCount('tooth_conditions', 15);
    $this->assertDatabaseCount('treatments', 25);
    $this->assertDatabaseCount('branch_session_quotas', 1);
    $this->assertDatabaseHas('branch_session_quotas', ['initial_capacity' => 5, 'max_capacity' => 10]);
    $this->assertDatabaseCount('users', 11);
    $this->assertDatabaseCount('doctors', 2);
    $this->assertDatabaseCount('patients', 5);
})->with(['local', 'testing', 'staging']);

it('T2.8, D-88: seeder dasar tetap berjalan di production tanpa akun demo', function () {
    app()['env'] = 'production';

    app(DatabaseSeeder::class)->run();

    $this->assertDatabaseCount('roles', 5);
    $this->assertDatabaseCount('clinics', 1);
    $this->assertDatabaseCount('branches', 1);
    $this->assertDatabaseCount('consent_texts', 1);
    $this->assertDatabaseCount('system_settings', 0);
    $this->assertDatabaseCount('branch_session_quotas', 1);
    $this->assertDatabaseCount('tooth_conditions', 15);
    $this->assertDatabaseCount('treatments', 25);
    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('doctors', 0);
    $this->assertDatabaseCount('patients', 0);
});
