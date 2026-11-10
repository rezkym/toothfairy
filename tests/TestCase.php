<?php

namespace Tests;

use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Role dan izin dasar di-seed sekali per proses lewat migrate:fresh (RefreshDatabase)
     * dan setelah tiap pengosongan tabel (DatabaseTruncation).
     *
     * @var class-string
     */
    protected $seeder = RoleAndPermissionSeeder::class;
}
