<?php

use App\Enums\AccountStatus;
use App\Enums\FamilyRelationship;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use App\Support\PhoneNumber;
use App\Support\TemporaryPassword;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Faker\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-08 10:00:00', 'UTC'));
});

it('T2.8, D-88, D-206, D-244: membuat hanya 2 dokter 2 asisten 5 pasien 1 Superadmin dan 1 Admin fiktif di local/testing', function (string $environment) {
    app()['env'] = $environment;

    $this->seed(DemoDataSeeder::class);

    $this->assertDatabaseCount('users', 11);
    $this->assertDatabaseCount('doctors', 2);
    $this->assertDatabaseCount('patients', 5);
    expect(User::role('doctor')->count())->toBe(2)
        ->and(User::role('assistant')->count())->toBe(2)
        ->and(User::role('patient')->count())->toBe(5)
        ->and(User::role('superadmin')->count())->toBe(1)
        ->and(User::role('admin')->count())->toBe(1);

    foreach (User::query()->get() as $user) {
        expect($user->name)->toStartWith('Demo Fiktif ')
            ->and($user->account_status)->toBe(AccountStatus::Active)
            ->and($user->must_change_password)->toBeTrue()
            ->and(Hash::check(TemporaryPassword::VALUE, $user->password))->toBeTrue()
            ->and($user->last_login_at)->toBeNull()
            ->and($user->roles()->count())->toBe(1);
    }

    expect(User::role('doctor')->orderBy('phone')->pluck('phone')->all())
        ->toBe(['6280000000101', '6280000000102'])
        ->and(User::role('assistant')->orderBy('phone')->pluck('phone')->all())
        ->toBe(['6280000000201', '6280000000202'])
        ->and(User::role('patient')->orderBy('phone')->pluck('phone')->all())
        ->toBe(['6280000000301', '6280000000302', '6280000000303', '6280000000304', '6280000000305'])
        ->and(User::role('superadmin')->pluck('phone')->all())
        ->toBe(['6280000000001'])
        ->and(User::role('admin')->pluck('phone')->all())
        ->toBe(['6280000000401']);

    foreach (Doctor::with('user')->get() as $doctor) {
        expect($doctor->display_name)->toBe('drg. '.$doctor->user->name)
            ->and($doctor->is_active)->toBeTrue()
            ->and($doctor->speciality)->toBeNull()
            ->and($doctor->late_after_minutes)->toBeNull();
    }

    foreach (Patient::with('accountUser')->orderBy('id')->get() as $index => $patient) {
        expect($patient->accountUser->hasRole('patient'))->toBeTrue()
            ->and($patient->name)->toBe($patient->accountUser->name)
            ->and($patient->phone)->toBe($patient->accountUser->phone)
            ->and($patient->relationship_to_account)->toBe(FamilyRelationship::Self)
            ->and($patient->medical_record_number)->toBe(sprintf('RM-2026-%05d', $index + 1))
            ->and($patient->nik)->toBeNull()
            ->and($patient->birth_date)->toBeNull()
            ->and($patient->gender)->toBeNull()
            ->and($patient->address)->toBeNull()
            ->and($patient->created_by_user_id)->toBeNull();
    }

    // D-244: Admin demo terhubung ke cabang pilot, sehingga klinik dan cabang pilot (ClinicSeeder idempoten) ikut dibuat.
    $this->assertDatabaseCount('clinics', 1);
    $this->assertDatabaseCount('branches', 1);
    $this->assertDatabaseCount('admin_branches', 1);
    foreach (['doctor_branches', 'doctor_assistant_assignments',
        'doctor_assistant_invites', 'medical_edit_delegations', 'consents', 'activity_log'] as $table) {
        $this->assertDatabaseCount($table, 0);
    }
})->with(['local', 'testing']);

it('NFR-18, D-88: tidak menjalankan query atau membuat data di luar local/testing', function (string $environment) {
    app()['env'] = $environment;
    DB::enableQueryLog();

    try {
        app(DemoDataSeeder::class)->run();
        $queries = DB::getQueryLog();
    } finally {
        DB::disableQueryLog();
    }

    expect($queries)->toBe([]);
    foreach (['users', 'doctors', 'patients', 'clinics', 'branches', 'number_sequences',
        'doctor_branches', 'doctor_assistant_assignments', 'consents'] as $table) {
        $this->assertDatabaseCount($table, 0);
    }
})->with(['production', 'staging']);

it('NFR-18, testing §2.3, D-88: nama fiktif memakai Faker id_ID walaupun locale default berbeda', function () {
    // Generator Faker memanggil mt_srand() acak saat dihancurkan; buang sampah siklus (generator test lain) dulu agar seed global tidak ditimpa di tengah jalan.
    gc_collect_cycles();
    config(['app.faker_locale' => 'en_US']);
    $expectedFaker = Factory::create('id_ID');
    $expectedFaker->seed(88);
    $expectedNames = [];
    for ($index = 0; $index < 11; $index++) {
        $expectedNames[] = 'Demo Fiktif '.$expectedFaker->name();
    }
    fake('id_ID')->seed(88);

    try {
        $this->seed(DemoDataSeeder::class);

        expect(User::query()->orderBy('id')->pluck('name')->all())->toBe($expectedNames);
    } finally {
        fake('id_ID')->seed();
    }
});

it('D-49, D-62, D-88: nomor dummy valid dan akun demo bisa login lalu wajib mengganti password', function () {
    $this->seed(DemoDataSeeder::class);
    foreach (User::query()->pluck('phone') as $phone) {
        expect(PhoneNumber::normalize($phone))->toBe($phone);
    }
    $user = User::query()->where('phone', '6280000000101')->sole();

    $this->post(route('login.store'), ['phone' => '0800 0000 0101', 'password' => TemporaryPassword::VALUE])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
    $this->get(route('dashboard'))->assertRedirect(route('temporary-password.edit'));
});

it('D-88: seed ulang tidak menggandakan data atau mereset perubahan akun dan profil', function () {
    $this->seed(DemoDataSeeder::class);
    $doctor = Doctor::query()->firstOrFail();
    $doctor->update(['is_active' => false, 'late_after_minutes' => 17]);
    $user = User::query()->firstOrFail();
    $user->update([
        'name' => 'Demo Fiktif Diubah',
        'password' => 'sandi-demo-diubah',
        'account_status' => AccountStatus::Inactive,
        'must_change_password' => false,
    ]);
    $patient = Patient::query()->firstOrFail();
    $patient->update(['name' => 'Demo Fiktif Pasien Diubah']);
    $before = [];
    foreach (['users', 'doctors', 'patients', 'number_sequences', 'model_has_roles', 'consents'] as $table) {
        $before[$table] = DB::table($table)->get()->toArray();
    }

    $this->artisan('db:seed', ['--class' => DemoDataSeeder::class])
        ->expectsOutputToContain('dibuat: 0; dilewati: 11')
        ->assertExitCode(0);

    foreach ($before as $table => $rows) {
        expect(DB::table($table)->get()->toArray() == $rows)->toBeTrue();
    }
});

it('D-88: nomor yang dipakai akun lain dilewati tanpa mengambil alih akun profil role atau consent', function () {
    $existing = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create([
        'phone' => '6280000000101',
        'account_status' => AccountStatus::Inactive,
    ]);
    $before = $existing->getRawOriginal();
    $profile = Patient::query()->where('account_user_id', $existing->id)->sole()->getRawOriginal();
    $consent = DB::table('consents')->get()->toArray();

    $this->artisan('db:seed', ['--class' => DemoDataSeeder::class])
        ->expectsOutputToContain('dibuat: 10; dilewati: 1')
        ->assertExitCode(0);

    expect($existing->refresh()->getRawOriginal() == $before)->toBeTrue()
        ->and($existing->getRoleNames()->all())->toBe(['patient'])
        ->and($existing->doctor()->exists())->toBeFalse()
        ->and(Patient::query()->where('account_user_id', $existing->id)->sole()->getRawOriginal() == $profile)->toBeTrue()
        ->and(DB::table('consents')->get()->toArray() == $consent)->toBeTrue();
    $this->assertDatabaseCount('users', 11);
    $this->assertDatabaseCount('doctors', 1);
    $this->assertDatabaseCount('patients', 6);
});

it('D-88: role dasar yang belum tersedia ditolak sebelum membuat data demo', function (string $missingRole) {
    Role::query()->where('name', $missingRole)->where('guard_name', 'web')->delete();

    expect(fn () => app(DemoDataSeeder::class)->run())
        ->toThrow(LogicException::class, 'Jalankan RoleAndPermissionSeeder sebelum DemoDataSeeder.');

    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('doctors', 0);
    $this->assertDatabaseCount('patients', 0);
    $this->assertDatabaseCount('roles', 4);
})->with(['doctor', 'superadmin']);

it('D-88: output hanya melaporkan jumlah akun dibuat dan dilewati', function () {
    $this->artisan('db:seed', ['--class' => DemoDataSeeder::class])
        ->expectsOutput('Akun demo dibuat: 11; dilewati: 0.')
        ->doesntExpectOutputToContain(TemporaryPassword::VALUE)
        ->doesntExpectOutputToContain('6280000000')
        ->doesntExpectOutputToContain('Demo Fiktif ')
        ->assertExitCode(0);
});

it('ACCESS-02, D-206: Superadmin demo bisa login, wajib mengganti password, tanpa profil dokter/pasien', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $this->seed(DemoDataSeeder::class);
    $superadmin = User::query()->where('phone', '6280000000001')->sole();

    expect($superadmin->getRoleNames()->all())->toBe(['superadmin'])
        ->and($superadmin->can('users.manage'))->toBeTrue()
        ->and($superadmin->doctor()->exists())->toBeFalse()
        ->and(Patient::query()->where('account_user_id', $superadmin->id)->exists())->toBeFalse();

    $this->post(route('login.store'), ['phone' => '0800 0000 0001', 'password' => TemporaryPassword::VALUE])
        ->assertSessionHasNoErrors();

    $this->assertAuthenticatedAs($superadmin);
    $this->get(route('dashboard'))->assertRedirect(route('temporary-password.edit'));
});

it('D-220 (1), D-221 b: hanya Superadmin demo yang ditandai Superadmin utama', function () {
    $this->seed(DemoDataSeeder::class);

    expect(User::query()->where('is_primary_superadmin', true)->pluck('phone')->all())->toBe(['6280000000001']);
});

it('D-221 b: seed ulang menandai Superadmin demo yang sudah ada tetapi belum bertanda, tanpa mengubah hitungan dibuat/dilewati', function () {
    $this->seed(DemoDataSeeder::class);
    DB::table('users')->where('phone', '6280000000001')->update(['is_primary_superadmin' => false]);

    $this->artisan('db:seed', ['--class' => DemoDataSeeder::class])
        ->expectsOutputToContain('dibuat: 0; dilewati: 11')
        ->assertExitCode(0);

    expect(User::query()->where('is_primary_superadmin', true)->pluck('phone')->all())->toBe(['6280000000001']);
});

it('D-221 b: Superadmin demo tetap ditandai walau sudah ada akun utama lain (dua akun utama diterima di local)', function () {
    $other = User::factory()->primarySuperadmin()->create();

    $this->seed(DemoDataSeeder::class);

    expect(User::query()->where('is_primary_superadmin', true)->orderBy('id')->pluck('phone')->all())
        ->toBe([$other->phone, '6280000000001']);
});
