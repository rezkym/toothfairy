<?php

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Foundation\DevCommands;
use Illuminate\Support\Facades\Date;

it('DL-40: melempar exception ketika relasi dimuat secara lazy di environment testing', function () {
    User::factory()->count(2)->create();
    $user = User::query()->get()->first();

    expect(fn () => $user->notifications)->toThrow(LazyLoadingViolationException::class);
});

it('DL-40: memakai CarbonImmutable sebagai kelas tanggal bawaan', function () {
    expect(now())->toBeInstanceOf(CarbonImmutable::class)
        ->and(Date::now())->toBeInstanceOf(CarbonImmutable::class);
});

it('DL-56: mendaftarkan scheduler ke daftar proses php artisan dev tanpa membuang proses bawaan', function () {
    $processes = collect(DevCommands::commands())->pluck('command', 'name');

    expect($processes->get('scheduler'))->toBe('php artisan schedule:work')
        ->and($processes->keys()->all())->toContain('server', 'queue', 'vite');
});

it('MT-T7.3-01, DL-56: proses queue php artisan dev membaca antrean otp lebih dulu lalu default', function () {
    $processes = collect(DevCommands::commands())->pluck('command', 'name');

    expect($processes->get('queue'))->toBe('php artisan queue:listen --queue=otp,default --tries=1 --timeout=0');
});
