<?php

use App\Enums\AccountStatus;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Exceptions\RoleDoesNotExist;
use Spatie\Permission\Models\Role;

it('ACCESS-02, domains/02-access-organization/spec.md §4.4, D-54: membuat superadmin aktif dengan HP ternormalisasi dan password hash yang wajib diganti', function (string $phone) {
    $this->artisan('app:create-superadmin')
        ->expectsQuestion('Nama lengkap', 'Pengelola Fiktif')
        ->expectsQuestion('Nomor HP', $phone)
        ->expectsQuestion('Password', 'SandiFiktif!927')
        ->expectsQuestion('Konfirmasi password', 'SandiFiktif!927')
        ->expectsOutput('Akun Superadmin berhasil dibuat.')
        ->doesntExpectOutputToContain($phone)
        ->doesntExpectOutputToContain('6281234567890')
        ->doesntExpectOutputToContain('SandiFiktif!927')
        ->assertSuccessful();

    $this->assertDatabaseCount('users', 1);
    $user = User::query()->sole();

    expect($user->name)->toBe('Pengelola Fiktif')
        ->and($user->phone)->toBe('6281234567890')
        ->and($user->password)->not->toBe('SandiFiktif!927')
        ->and(Hash::check('SandiFiktif!927', $user->password))->toBeTrue()
        ->and($user->must_change_password)->toBeTrue()
        ->and($user->account_status)->toBe(AccountStatus::Active)
        ->and($user->last_login_at)->toBeNull()
        ->and($user->getRoleNames()->all())->toBe(['superadmin'])
        ->and($user->hasPermissionTo('users.manage'))->toBeTrue()
        ->and($user->hasPermissionTo('medical-records.view'))->toBeTrue()
        ->and($user->hasPermissionTo('medical-records.edit'))->toBeFalse();
})->with(['0812 3456-7890', '+62 (812) 3456 7890']);

it('D-54, 04-security-privacy.md §Auth: menerima batas nama 150 karakter dan password 8 karakter', function () {
    $this->artisan('app:create-superadmin')
        ->expectsQuestion('Nama lengkap', str_repeat('A', 150))
        ->expectsQuestion('Nomor HP', '081234567890')
        ->expectsQuestion('Password', 'Sandi!29')
        ->expectsQuestion('Konfirmasi password', 'Sandi!29')
        ->expectsOutput('Akun Superadmin berhasil dibuat.')
        ->assertSuccessful();

    expect(User::query()->sole()->name)->toBe(str_repeat('A', 150));
});

it('D-54: menolak input tidak valid dengan pesan pertama tanpa membuat akun atau meminta ulang', function (string $name, string $phone, string $password, string $confirmation, string $message) {
    $this->artisan('app:create-superadmin')
        ->expectsQuestion('Nama lengkap', $name)
        ->expectsQuestion('Nomor HP', $phone)
        ->expectsQuestion('Password', $password)
        ->expectsQuestion('Konfirmasi password', $confirmation)
        ->expectsOutput($message)
        ->doesntExpectOutput('Akun Superadmin berhasil dibuat.')
        ->assertFailed();

    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('model_has_roles', 0);
})->with([
    'nama kosong' => ['', '081234567890', 'Sandi!29', 'Sandi!29', 'Nama lengkap wajib diisi.'],
    'nama terlalu panjang' => [str_repeat('A', 151), '081234567890', 'Sandi!29', 'Sandi!29', 'Nama lengkap tidak boleh lebih dari 150 karakter.'],
    'nomor kosong' => ['Pengelola Fiktif', '', 'Sandi!29', 'Sandi!29', 'Nomor HP tidak valid. Contoh: 0812 3456 7890.'],
    'nomor tidak valid' => ['Pengelola Fiktif', 'bukan-nomor', 'Sandi!29', 'Sandi!29', 'Nomor HP tidak valid. Contoh: 0812 3456 7890.'],
    'password kosong' => ['Pengelola Fiktif', '081234567890', '', '', 'Password wajib diisi.'],
    'password terlalu pendek' => ['Pengelola Fiktif', '081234567890', 'Sandi!2', 'Sandi!2', 'Password minimal 8 karakter.'],
    'konfirmasi berbeda' => ['Pengelola Fiktif', '081234567890', 'Sandi!29', 'Berbeda!29', 'Konfirmasi password tidak sama.'],
    'konfirmasi kosong' => ['Pengelola Fiktif', '081234567890', 'Sandi!29', '', 'Konfirmasi password tidak sama.'],
    'hanya pesan pertama' => ['', '081234567890', '', '', 'Nama lengkap wajib diisi.'],
]);

it('D-54, domains/01-auth-account/data.md §1: menolak nomor akun yang sudah ada termasuk nonaktif tanpa mengubah akun atau role', function (AccountStatus $status) {
    $user = User::factory()->create(['phone' => '6281234567890', 'account_status' => $status]);
    $user->assignRole('patient');
    $originalAttributes = $user->refresh()->getAttributes();

    $this->artisan('app:create-superadmin')
        ->expectsQuestion('Nama lengkap', 'Pengelola Fiktif')
        ->expectsQuestion('Nomor HP', '+62 (812) 3456-7890')
        ->expectsQuestion('Password', 'SandiFiktif!927')
        ->expectsQuestion('Konfirmasi password', 'SandiFiktif!927')
        ->expectsOutput('Nomor HP sudah dipakai.')
        ->doesntExpectOutput('Akun Superadmin berhasil dibuat.')
        ->assertFailed();

    $this->assertDatabaseCount('users', 1);
    expect($user->refresh()->getAttributes())->toBe($originalAttributes)
        ->and($user->getRoleNames()->all())->toBe(['patient']);
})->with([AccountStatus::Active, AccountStatus::Inactive]);

it('D-54, code style B4: membatalkan pembuatan akun jika pemberian role gagal', function () {
    Role::findByName('superadmin', 'web')->delete();

    $command = $this->artisan('app:create-superadmin')
        ->expectsQuestion('Nama lengkap', 'Pengelola Fiktif')
        ->expectsQuestion('Nomor HP', '081234567890')
        ->expectsQuestion('Password', 'SandiFiktif!927')
        ->expectsQuestion('Konfirmasi password', 'SandiFiktif!927');

    expect(fn () => $command->run())->toThrow(RoleDoesNotExist::class);
    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('model_has_roles', 0);
});

it('D-220 (1), D-221 c: akun pertama ditandai Superadmin utama, akun kedua tidak; pesan keluaran sama', function () {
    foreach ([['Pengelola Satu', '081234567890'], ['Pengelola Dua', '081234567891']] as [$name, $phone]) {
        $this->artisan('app:create-superadmin')
            ->expectsQuestion('Nama lengkap', $name)
            ->expectsQuestion('Nomor HP', $phone)
            ->expectsQuestion('Password', 'SandiFiktif!927')
            ->expectsQuestion('Konfirmasi password', 'SandiFiktif!927')
            ->expectsOutput('Akun Superadmin berhasil dibuat.')
            ->assertSuccessful();
    }

    expect(User::query()->where('name', 'Pengelola Satu')->sole()->is_primary_superadmin)->toBeTrue()
        ->and(User::query()->where('name', 'Pengelola Dua')->sole()->is_primary_superadmin)->toBeFalse();
});

it('D-221 c: bila sudah ada akun bertanda (mis. Superadmin demo), akun baru dari command tidak ditandai', function () {
    User::factory()->primarySuperadmin()->create();

    $this->artisan('app:create-superadmin')
        ->expectsQuestion('Nama lengkap', 'Pengelola Baru')
        ->expectsQuestion('Nomor HP', '081234567892')
        ->expectsQuestion('Password', 'SandiFiktif!927')
        ->expectsQuestion('Konfirmasi password', 'SandiFiktif!927')
        ->assertSuccessful();

    expect(User::query()->where('name', 'Pengelola Baru')->sole()->is_primary_superadmin)->toBeFalse()
        ->and(User::query()->where('is_primary_superadmin', true)->count())->toBe(1);
});
