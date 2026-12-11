<?php

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Foundation\DevCommands;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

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

// D-395 (keputusan user 4 Des 2026): 04-security-privacy.md §Auth (baris "Aturan sandi") = minimal 8 karakter tanpa syarat tambahan, di semua mode termasuk production.
it('D-395: aturan password bawaan minimal 8 karakter tanpa syarat tambahan di semua environment', function (string $environment) {
    app()['env'] = $environment;
    $passes = fn (string $password): bool => Validator::make(['password' => $password], ['password' => [Password::default()]])->passes();

    expect($passes('abcdefgh'))->toBeTrue()
        ->and($passes('abcdefg'))->toBeFalse()
        ->and(Password::defaults()->toPasswordRulesString())->toBe('minlength: 8;');
})->with(['production', 'staging', 'local', 'testing']);
