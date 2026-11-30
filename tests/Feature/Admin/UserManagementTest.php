<?php

use App\Actions\Admin\CreateAssistant;
use App\Enums\AccountStatus;
use App\Enums\AssignmentStatus;
use App\Models\Consent;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\User;
use App\Support\TemporaryPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->admin = User::factory()->withCurrentConsent()->create();
    $this->admin->assignRole('superadmin');
    $this->attributes = ['name' => 'Sari Anisa', 'phone' => '0812 3456 7890'];
});

it('ACCESS-08, D-80, D-289: daftar semua akun memakai whitelist Resource urut ID termasuk role dan status', function () {
    $this->admin->update(['name' => 'Z Superadmin', 'last_login_at' => '2026-11-08 03:04:05']);
    $patient = User::factory()->create(['account_status' => AccountStatus::Inactive]);
    $patient->assignRole('patient');
    $staff = User::factory()->create();
    $staff->assignRole(['doctor', 'assistant', 'admin']);
    $withoutRole = User::factory()->create();

    $response = $this->actingAs($this->admin)->get('/admin/users')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/users')->where('users.data', [
            [
                'id' => $this->admin->id, 'name' => 'Z Superadmin', 'phone' => $this->admin->phone,
                'roles' => [['name' => 'superadmin', 'label' => 'Superadmin']], 'permissions' => [], 'branches' => [],
                'account_status' => 'active', 'account_status_label' => 'Aktif',
                'last_login_at' => '2026-11-08T03:04:05.000000Z',
                'can_update_access' => false, 'can_update_status' => false, 'can_reset_password' => false, 'can_change_phone' => false,
            ],
            [
                'id' => $patient->id, 'name' => $patient->name, 'phone' => $patient->phone,
                'roles' => [['name' => 'patient', 'label' => 'Pasien']], 'permissions' => [], 'branches' => [], // D-244 (1): kunci baru
                'account_status' => 'inactive', 'account_status_label' => 'Nonaktif', 'last_login_at' => null,
                'can_update_access' => true, 'can_update_status' => true, 'can_reset_password' => true, 'can_change_phone' => true, // D-237 butir 2: hanya target nonaktif
            ],
            [
                'id' => $staff->id, 'name' => $staff->name, 'phone' => $staff->phone,
                'roles' => [
                    ['name' => 'admin', 'label' => 'Admin'], ['name' => 'assistant', 'label' => 'Asisten'],
                    ['name' => 'doctor', 'label' => 'Dokter'],
                ],
                'permissions' => [], 'branches' => [], // admin tanpa cabang di fixture ini
                'account_status' => 'active', 'account_status_label' => 'Aktif', 'last_login_at' => null,
                'can_update_access' => true, 'can_update_status' => true, 'can_reset_password' => true, 'can_change_phone' => false,
            ],
            [
                'id' => $withoutRole->id, 'name' => $withoutRole->name, 'phone' => $withoutRole->phone,
                'roles' => [], 'permissions' => [], 'branches' => [], 'account_status' => 'active', 'account_status_label' => 'Aktif',
                'last_login_at' => null, 'can_update_access' => true, 'can_update_status' => true, 'can_reset_password' => true, 'can_change_phone' => false,
            ],
        ])->missing('users.data.0.password')->missing('users.data.0.remember_token')
            ->missing('users.data.0.must_change_password')->missing('users.data.0.created_at')->missing('users.data.0.patients'));
    foreach ([$this->admin->password, $patient->password, $staff->password] as $password) {
        expect($response->getContent())->not->toContain($password);
    }
    expect(route('admin.users.index', absolute: false))->toBe('/admin/users')
        ->and(route('admin.users.store', absolute: false))->toBe('/admin/users');
});

it('ACCESS-08, DL-38, D-80: superadmin membuat akun asisten aktif tanpa assignment dan tanpa input privilege', function () {
    Log::spy();
    $this->attributes['phone'] = '0812 8765 4321';
    $response = $this->actingAs($this->admin)->post('/admin/users', [
        ...$this->attributes, 'password' => 'PasswordSisipan', 'role' => 'superadmin', 'roles' => ['doctor'],
        'permissions' => ['users.manage'], 'must_change_password' => false, 'account_status' => 'inactive',
        'last_login_at' => now(), 'id' => $this->admin->id, 'assignment_ids' => [1], 'doctor_id' => 1, 'branch_ids' => [1],
    ])->assertSessionHasNoErrors()->assertRedirect('/admin/users');
    $user = User::query()->where('id', '!=', $this->admin->id)->sole();
    expect($user->name)->toBe('Sari Anisa')->and($user->phone)->toBe('6281287654321')
        ->and($user->getRoleNames()->all())->toBe(['assistant'])->and($user->permissions()->count())->toBe(0)
        ->and($user->account_status)->toBe(AccountStatus::Active)->and($user->must_change_password)->toBeTrue()
        ->and($user->last_login_at)->toBeNull()->and($user->password)->not->toBe(TemporaryPassword::VALUE)
        ->and(Hash::check(TemporaryPassword::VALUE, $user->password))->toBeTrue();
    $this->assertDatabaseCount('doctor_assistant_assignments', 0);
    $this->assertDatabaseCount('doctors', 0);
    $this->assertDatabaseCount('patients', 0);
    $this->assertDatabaseMissing('consents', ['user_id' => $user->id]);
    $page = $this->get('/admin/users')->assertInertia(fn (Assert $page) => $page->component('admin/users')
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Pengguna Sari Anisa berhasil ditambahkan.']));
    foreach ([TemporaryPassword::VALUE, $user->password, 'PasswordSisipan'] as $password) {
        expect($response->getContent().$page->getContent())->not->toContain($password);
    }
    foreach ([TemporaryPassword::VALUE, $user->password, 'PasswordSisipan', $user->phone, $user->name] as $privateValue) {
        expect(Activity::query()->get()->toJson())->not->toContain($privateValue);
    }
    foreach (['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency', 'log'] as $level) {
        Log::shouldNotHaveReceived($level);
    }
});

it('ACCESS-08, D-80: dua audit mencatat aktor penerima scope tanpa assignment dan perubahan role', function () {
    $this->actingAs($this->admin)->post('/admin/users', $this->attributes)->assertSessionHasNoErrors();
    $user = User::query()->where('id', '!=', $this->admin->id)->sole();
    $auth = Activity::query()->where('log_name', 'auth')->sole();
    $access = Activity::query()->where('log_name', 'access')->sole();
    expect(Activity::query()->count())->toBe(2)->and($auth->description)->toBe('create_temporary_account')
        ->and($auth->properties->all())->toEqual(['user_id' => $user->id, 'result' => 'success', 'method' => 'admin_assistant'])
        ->and($access->description)->toBe('assign_role')->and($access->properties->all())->toEqual([
            'giver_user_id' => $this->admin->id, 'receiver_user_id' => $user->id,
            'scope' => ['assignment_ids' => []], 'before' => ['roles' => []], 'after' => ['roles' => ['assistant']],
        ]);
    foreach ([$auth, $access] as $activity) {
        expect($activity->causer_id)->toBe($this->admin->id)->and($activity->causer_type)->toBe(User::class)
            ->and($activity->subject_id)->toBe($user->id)->and($activity->subject_type)->toBe(User::class);
    }
});

it('D-80: nama lengkap menerima batas 150 karakter', function () {
    $this->actingAs($this->admin)->post('/admin/users', [...$this->attributes, 'name' => str_repeat('a', 150)])
        ->assertSessionHasNoErrors()->assertRedirect('/admin/users');
    expect(User::query()->where('id', '!=', $this->admin->id)->sole()->name)->toBe(str_repeat('a', 150));
});

it('D-80: isian wajib ditolak dengan pesan Indonesia tanpa akun atau audit', function () {
    $this->actingAs($this->admin)->postJson('/admin/users', [])->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'phone'])->assertJsonPath('errors.name.0', 'Nama lengkap wajib diisi.')
        ->assertJsonPath('errors.phone.0', 'Nomor HP wajib diisi.');
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-49, D-80: form menolak tipe panjang dan format yang tidak valid', function (string $field, mixed $value) {
    $this->actingAs($this->admin)->postJson('/admin/users', [...$this->attributes, $field => $value])
        ->assertUnprocessable()->assertJsonValidationErrors($field);
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    ['name', null], ['name', []], ['name', 42], ['name', str_repeat('a', 151)],
    ['phone', null], ['phone', []], ['phone', 81234567890], ['phone', 'tidak-valid'],
]);

it('D-49, D-80: berbagai format HP disimpan ternormalisasi', function (string $phone) {
    $this->actingAs($this->admin)->post('/admin/users', [...$this->attributes, 'phone' => $phone])
        ->assertSessionHasNoErrors()->assertRedirect('/admin/users');
    expect(User::query()->where('id', '!=', $this->admin->id)->sole()->phone)->toBe('6281234567890');
})->with(['0812 3456 7890', '+62 (812) 3456-7890', '81234567890', '6281234567890']);

it('D-49, D-80: nomor unik global termasuk akun nonaktif tidak dapat dipakai ulang', function (AccountStatus $status) {
    $existing = User::factory()->create(['phone' => '6281234567890', 'account_status' => $status]);
    $before = $existing->refresh()->getRawOriginal();
    $this->actingAs($this->admin)->from('/admin/users')->post('/admin/users', $this->attributes)
        ->assertRedirect('/admin/users')->assertSessionHasErrors(['phone' => 'Nomor HP sudah dipakai.']);
    expect($existing->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('users', 2);
    $this->assertDatabaseCount('activity_log', 0);
})->with([AccountStatus::Active, AccountStatus::Inactive]);

it('ACCESS-08, D-80: tamu harus login untuk daftar dan tambah akun', function () {
    $this->get('/admin/users')->assertRedirect(route('login'));
    $this->post('/admin/users', $this->attributes)->assertRedirect(route('login'));
    $this->assertDatabaseCount('users', 1);
});

it('ACCESS-08/09, D-80: branches.manage atau nama role saja tidak membuka pengelolaan pengguna', function (?string $role) {
    $user = User::factory()->withCurrentConsent()->create();
    if ($role !== null) {
        $user->assignRole($role);
    }
    $user->givePermissionTo('branches.manage');
    if ($role === 'assistant') {
        DoctorAssistantAssignment::factory()->create([
            'doctor_id' => Doctor::factory()->for($this->admin),
            'assistant_user_id' => $user->id, 'status' => AssignmentStatus::Active, 'configured_at' => now(),
        ]);
    }
    $this->actingAs($user)->get('/admin/users')->assertForbidden();
    $this->post('/admin/users', $this->attributes)->assertForbidden();
    $this->assertDatabaseCount('users', 2);
    $this->assertDatabaseCount('activity_log', 0);
})->with([null, 'patient', 'assistant', 'doctor', 'admin']);

it('ACCESS-09, D-80, D-244 (P4): pemegang users.manage eksplisit non-Admin boleh daftar dan tambah akun asisten', function () {
    // D-244 (3): Admin tanpa cabang ditolak gerbang; pemegang izin non-Admin (tanpa role) menjaga maksud 'izin = lingkup' (P4).
    $user = User::factory()->withCurrentConsent()->create();
    $user->givePermissionTo('users.manage');
    $this->actingAs($user)->get('/admin/users')->assertOk();
    $this->post('/admin/users', $this->attributes)->assertSessionHasNoErrors()->assertRedirect('/admin/users');
    expect(Activity::query()->where('log_name', 'access')->sole()->causer_id)->toBe($user->id);
});

it('ACCESS-08, D-80: superadmin tetap ditolak saat users.manage dicabut', function () {
    Role::findByName('superadmin', 'web')->revokePermissionTo('users.manage');
    $this->admin->unsetRelation('roles');
    $this->actingAs($this->admin)->get('/admin/users')->assertForbidden();
    $this->post('/admin/users', $this->attributes)->assertForbidden();
    $this->assertDatabaseCount('users', 1);
});

it('D-62, D-64, D-80: gerbang password dan persetujuan berlaku untuk pengelolaan pengguna', function () {
    $this->admin->update(['must_change_password' => true]);
    $this->actingAs($this->admin)->get('/admin/users')->assertRedirect(route('temporary-password.edit'));
    $this->post('/admin/users', $this->attributes)->assertRedirect(route('temporary-password.edit'));
    $this->admin->update(['must_change_password' => false]);
    Consent::query()->where('user_id', $this->admin->id)->delete();
    $this->get('/admin/users')->assertRedirect(route('consent.edit'));
    $this->post('/admin/users', $this->attributes)->assertRedirect(route('consent.edit'));
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-35, D-36, D-62, D-80: login pertama asisten baru memaksa ganti password sebelum akses lain', function () {
    $this->actingAs($this->admin)->post('/admin/users', $this->attributes)->assertSessionHasNoErrors();
    $user = User::query()->where('id', '!=', $this->admin->id)->sole();
    $this->post(route('logout'))->assertRedirect();
    $this->post(route('login.store'), ['phone' => $user->phone, 'password' => TemporaryPassword::VALUE])
        ->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);
    $this->get(route('dashboard'))->assertRedirect(route('temporary-password.edit'));
    $this->get('/admin/users')->assertRedirect(route('temporary-password.edit'));
    $this->get(route('temporary-password.edit'))->assertOk();
    expect($user->refresh()->must_change_password)->toBeTrue()->and($user->last_login_at)->not->toBeNull();
});

it('D-80: kegagalan audit membatalkan akun role dan seluruh audit', function (string $logName) {
    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, function (Activity $activity) use ($logName): void {
        if ($activity->log_name === $logName) {
            throw new RuntimeException('Audit gagal.');
        }
    });
    try {
        expect(fn () => app(CreateAssistant::class)->handle([
            ...$this->attributes, 'phone' => '6281234567890',
        ], $this->admin))->toThrow(RuntimeException::class, 'Audit gagal.');
    } finally {
        Event::forget($event);
    }
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('doctor_assistant_assignments', 0);
    expect(DB::table('model_has_roles')->count())->toBe(1);
})->with(['auth', 'access']);
