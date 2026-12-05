<?php

use App\Models\Branch;
use App\Models\Clinic;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;

/*
| Akun Admin demo (MT-T10.1-02). Harapan dari D-242 butir 1, D-244 butir 1, pola D-88/D-206, diperluas D-394: local/testing/staging (production tidak),
| nomor fixture, wajib ganti password sementara, terhubung ke satu cabang demo (cabang pilot).
*/

it('D-242, D-88, D-393: DemoDataSeeder membuat satu Admin demo terhubung ke tepat satu cabang', function () {
    $this->seed(DemoDataSeeder::class);

    $admin = User::role('admin')->sole();
    expect($admin->phone)->toBe('6280000000401')
        ->and($admin->name)->not->toStartWith('Demo Fiktif')
        ->and($admin->must_change_password)->toBeTrue()
        ->and($admin->roles()->count())->toBe(1)
        ->and($admin->adminBranches()->count())->toBe(1)
        ->and($admin->adminBranches()->sole()->name)->toBe(config('clinic.pilot_branch_name'));
});

it('D-88: seed ulang tidak menggandakan Admin demo maupun kaitan cabangnya', function () {
    $this->seed(DemoDataSeeder::class);
    $this->seed(DemoDataSeeder::class);

    expect(User::role('admin')->count())->toBe(1)
        ->and(Branch::query()->count())->toBe(1)
        ->and(User::role('admin')->sole()->adminBranches()->count())->toBe(1);
});

it('D-88: pesan info menghitung Admin demo (11 akun dibuat)', function () {
    $this->artisan('db:seed', ['--class' => DemoDataSeeder::class])
        ->expectsOutput('Akun demo dibuat: 11; dilewati: 0.')->assertSuccessful();
});

it('NFR-18, D-88, D-394: di production tidak ada Admin demo dan tidak ada cabang dibuat', function (string $environment) {
    app()['env'] = $environment;
    app(DemoDataSeeder::class)->run();

    expect(User::role('admin')->count())->toBe(0)->and(Branch::query()->count())->toBe(0);
})->with(['production']);

it('D-88: DatabaseSeeder dua kali tidak menggandakan klinik, cabang, maupun Admin demo', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(Clinic::query()->count())->toBe(1)
        ->and(Branch::query()->count())->toBe(1)
        ->and(User::role('admin')->count())->toBe(1)
        ->and(DB::table('admin_branches')->count())->toBe(1);
});

it('D-88: akun Admin demo lama yang sudah ada tidak diubah dan tidak dikaitkan ulang ke cabang', function () {
    $existing = User::factory()->create(['phone' => '6280000000401', 'account_status' => 'inactive']);
    $existing->assignRole('admin');

    $this->seed(DemoDataSeeder::class);

    expect(User::role('admin')->count())->toBe(1)
        ->and($existing->refresh()->account_status->value)->toBe('inactive')
        ->and($existing->adminBranches()->count())->toBe(0);
});
