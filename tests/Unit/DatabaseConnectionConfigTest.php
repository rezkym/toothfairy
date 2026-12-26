<?php

use Tests\TestCase;

uses(TestCase::class);

it('D-1116: koneksi database bawaan adalah MySQL ketika DB_CONNECTION tidak diset', function (): void {
    withoutEnvironment(['DB_CONNECTION'], function (): void {
        expect((require base_path('config/database.php'))['default'])->toBe('mysql');
    });
});

it('D-1116: koneksi batch antrean bawaan adalah MySQL ketika DB_CONNECTION tidak diset', function (): void {
    withoutEnvironment(['DB_CONNECTION'], function (): void {
        expect((require base_path('config/queue.php'))['batching']['database'])->toBe('mysql');
    });
});

it('D-1116: koneksi pencatatan job gagal bawaan adalah MySQL ketika DB_CONNECTION tidak diset', function (): void {
    withoutEnvironment(['DB_CONNECTION'], function (): void {
        expect((require base_path('config/queue.php'))['failed']['database'])->toBe('mysql');
    });
});

it('D-1116: .env.example menetapkan DB_CONNECTION=mysql', function (): void {
    expect(file_get_contents(base_path('.env.example')))->toContain("\nDB_CONNECTION=mysql\n");
});
