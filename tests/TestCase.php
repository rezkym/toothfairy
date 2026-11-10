<?php

namespace Tests;

use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    /**
     * Role dan izin dasar di-seed sekali per proses lewat migrate:fresh (RefreshDatabase)
     * dan setelah tiap pengosongan tabel (DatabaseTruncation).
     *
     * @var class-string
     */
    protected $seeder = RoleAndPermissionSeeder::class;

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
