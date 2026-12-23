<?php

use App\Actions\Admin\CreateDoctor;
use App\Enums\AccountStatus;
use App\Enums\AssignmentStatus;
use App\Models\Branch;
use App\Models\Consent;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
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
    $this->branch = Branch::factory()->create();
    $this->attributes = [
        'name' => 'Heidi Mariska',
        'phone' => '0812 3456 7890',
        'display_name' => 'drg. Heidi Mariska',
        'branch_ids' => [$this->branch->id],
    ];
});

it('SCHED-02, D-78: daftar dokter kosong dan pilihan cabang memakai kontrak halaman sementara', function () {
    $this->actingAs($this->admin)->get('/admin/doctors')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/doctors')
            ->where('doctors.data', [])->where('branches', [['id' => $this->branch->id, 'name' => $this->branch->name]]));

    expect(route('admin.doctors.index', absolute: false))->toBe('/admin/doctors')
        ->and(route('admin.doctors.store', absolute: false))->toBe('/admin/doctors');
});

it('SCHED-02, D-78: pilihan cabang kosong bila tidak ada cabang aktif', function () {
    $this->branch->update(['is_active' => false]);
    $this->actingAs($this->admin)->get('/admin/doctors')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/doctors')
            ->where('doctors.data', [])->where('branches', []));
});

it('SCHED-02, D-78: Resource memuat semua dokter urut ID dan chip cabang aktif tanpa kredensial', function () {
    $inactiveBranch = Branch::factory()->create(['is_active' => false]);
    $inactivePairBranch = Branch::factory()->create();
    $first = Doctor::factory()->create(['display_name' => 'Z Dokter', 'late_after_minutes' => 17, 'is_active' => false]);
    $second = Doctor::factory()->create(['display_name' => 'A Dokter']);
    DoctorBranch::factory()->for($first)->for($this->branch)->create();
    DoctorBranch::factory()->for($first)->for($inactiveBranch)->create();
    DoctorBranch::factory()->for($first)->for($inactivePairBranch)->create(['is_active' => false]);
    $firstUser = $first->user()->firstOrFail();
    $secondUser = $second->user()->firstOrFail();

    $response = $this->actingAs($this->admin)->get('/admin/doctors')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/doctors')->where('doctors.data', [
            [
                'id' => $first->id, 'name' => $firstUser->name, 'display_name' => 'Z Dokter',
                'branches' => [['id' => $this->branch->id, 'name' => $this->branch->name]],
                'late_after_minutes' => 17, 'assistants_count' => 0, 'is_active' => false,
            ],
            [
                'id' => $second->id, 'name' => $secondUser->name, 'display_name' => 'A Dokter',
                'branches' => [], 'late_after_minutes' => null, 'assistants_count' => 0, 'is_active' => true,
            ],
        ])->where('branches', [
            ['id' => $this->branch->id, 'name' => $this->branch->name],
            ['id' => $inactivePairBranch->id, 'name' => $inactivePairBranch->name],
        ])->missing('doctors.data.0.user')->missing('doctors.data.0.user_id')->missing('doctors.data.0.phone')
            ->missing('doctors.data.0.speciality')->missing('doctors.data.0.password')->missing('doctors.data.0.created_at'));

    expect($response->getContent())->not->toContain($firstUser->phone)
        ->not->toContain($firstUser->password)
        ->not->toContain($secondUser->phone)
        ->not->toContain($secondUser->password);
});

it('SCHED-02, D-78: jumlah asisten menghitung akun unik berstatus Active lintas cabang', function () {
    $doctor = Doctor::factory()->create();
    $otherDoctor = Doctor::factory()->create();
    $anotherBranch = Branch::factory()->create();
    $assistant = User::factory()->create();
    foreach ([$this->branch, $anotherBranch] as $branch) {
        DoctorAssistantAssignment::factory()->for($doctor)->for($branch)->create([
            'assistant_user_id' => $assistant->id, 'status' => AssignmentStatus::Active, 'configured_at' => now(),
        ]);
    }
    DoctorAssistantAssignment::factory()->for($doctor)->for($anotherBranch)->create([
        'status' => AssignmentStatus::Active, 'configured_at' => now(),
    ]);
    DoctorAssistantAssignment::factory()->for($doctor)->for($this->branch)->create();
    DoctorAssistantAssignment::factory()->for($doctor)->for($this->branch)->create([
        'status' => AssignmentStatus::Revoked, 'revoked_at' => now(),
    ]);
    DoctorAssistantAssignment::factory()->for($otherDoctor)->for($this->branch)->create([
        'status' => AssignmentStatus::Active, 'configured_at' => now(),
    ]);

    $this->actingAs($this->admin)->get('/admin/doctors')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/doctors')
            ->where('doctors.data.0.assistants_count', 2)->where('doctors.data.1.assistants_count', 1));
});

it('ACCESS-08, SCHED-02, D-78: superadmin membuat akun dokter profil dan beberapa cabang sekaligus', function () {
    Log::spy();
    $secondBranch = Branch::factory()->create();
    $response = $this->actingAs($this->admin)->post('/admin/doctors', [
        ...$this->attributes, 'branch_ids' => [$this->branch->id, $secondBranch->id], 'speciality' => 'Konservasi gigi',
        'password' => 'PasswordSisipan', 'must_change_password' => false, 'account_status' => 'inactive',
        'role' => 'superadmin', 'user_id' => $this->admin->id, 'late_after_minutes' => 99, 'is_active' => false,
    ])->assertSessionHasNoErrors()->assertRedirect('/admin/doctors');

    $doctor = Doctor::query()->sole();
    $user = $doctor->user()->firstOrFail();
    expect($user->name)->toBe('Heidi Mariska')->and($user->phone)->toBe('6281234567890')
        ->and($user->id)->not->toBe($this->admin->id)->and($user->getRoleNames()->all())->toBe(['doctor'])
        ->and($user->permissions()->count())->toBe(0)->and($user->account_status)->toBe(AccountStatus::Active)
        ->and($user->must_change_password)->toBeTrue()->and($user->last_login_at)->toBeNull()
        ->and(Hash::check(TemporaryPassword::VALUE, $user->password))->toBeTrue()
        ->and($user->password)->not->toBe(TemporaryPassword::VALUE)
        ->and($doctor->display_name)->toBe('drg. Heidi Mariska')->and($doctor->speciality)->toBe('Konservasi gigi')
        ->and($doctor->late_after_minutes)->toBeNull()->and($doctor->is_active)->toBeTrue()
        ->and($doctor->branches()->orderBy('branches.id')->pluck('branches.id')->all())->toBe([$this->branch->id, $secondBranch->id]);
    $this->assertDatabaseCount('doctors', 1);
    $this->assertDatabaseCount('doctor_branches', 2);
    $this->assertDatabaseMissing('doctor_branches', ['doctor_id' => $doctor->id, 'is_active' => false]);
    $this->assertDatabaseMissing('patients', ['account_user_id' => $user->id]);
    $this->assertDatabaseMissing('consents', ['user_id' => $user->id]);

    $page = $this->get('/admin/doctors')->assertInertia(fn (Assert $page) => $page
        ->component('admin/doctors')->hasFlash('toast', [
            'type' => 'success', 'message' => 'Dokter drg. Heidi Mariska berhasil ditambahkan.',
        ]));
    expect($response->getContent().$page->getContent())->not->toContain(TemporaryPassword::VALUE)
        ->not->toContain($user->password)
        ->not->toContain('PasswordSisipan');
    expect(Activity::query()->get()->toJson())->not->toContain(TemporaryPassword::VALUE)
        ->not->toContain($user->password)
        ->not->toContain('PasswordSisipan')
        ->not->toContain($user->phone)
        ->not->toContain($user->name);
    Log::shouldNotHaveReceived('debug');
    Log::shouldNotHaveReceived('info');
    Log::shouldNotHaveReceived('warning');
    Log::shouldNotHaveReceived('error');
});

it('ACCESS-08, D-78: audit pembuatan akun dan pemberian role memuat aktor penerima scope serta before after', function () {
    $this->actingAs($this->admin)->post('/admin/doctors', $this->attributes)->assertSessionHasNoErrors();
    $doctor = Doctor::query()->sole();
    $user = $doctor->user()->firstOrFail();
    $auth = Activity::query()->where('log_name', 'auth')->sole();
    $access = Activity::query()->where('log_name', 'access')->sole();
    expect(Activity::query()->count())->toBe(2)
        ->and($auth->description)->toBe('create_temporary_account')
        ->and($auth->properties->all())->toEqual(['user_id' => $user->id, 'result' => 'success', 'method' => 'admin_doctor'])
        ->and($access->description)->toBe('assign_role')->and($access->properties->all())->toEqual([
            'giver_user_id' => $this->admin->id, 'receiver_user_id' => $user->id,
            'scope' => ['doctor_id' => $doctor->id, 'branch_ids' => [$this->branch->id]],
            'before' => ['roles' => []], 'after' => ['roles' => ['doctor']],
        ]);
    foreach ([$auth, $access] as $activity) {
        expect($activity->causer_id)->toBe($this->admin->id)->and($activity->causer_type)->toBe(User::class)
            ->and($activity->subject_id)->toBe($user->id)->and($activity->subject_type)->toBe(User::class);
    }
});

it('SCHED-02, D-78: dokter dapat terus ditambahkan melalui endpoint yang sama tanpa perubahan skema', function () {
    foreach (['081234567890', '081234567891', '081234567892'] as $phone) {
        $this->actingAs($this->admin)->post('/admin/doctors', [...$this->attributes, 'phone' => $phone])
            ->assertSessionHasNoErrors()->assertRedirect('/admin/doctors');
    }
    $this->assertDatabaseCount('doctors', 3);
    $this->assertDatabaseCount('doctor_branches', 3);
    expect(User::role('doctor')->count())->toBe(3);
});

it('D-78: form menerima batas nama 150 dan spesialisasi 100 serta spesialisasi kosong', function (?string $speciality) {
    $this->actingAs($this->admin)->post('/admin/doctors', [
        ...$this->attributes, 'name' => str_repeat('a', 150), 'display_name' => str_repeat('b', 150), 'speciality' => $speciality,
    ])->assertSessionHasNoErrors()->assertRedirect('/admin/doctors');
    $doctor = Doctor::query()->sole();
    expect($doctor->display_name)->toBe(str_repeat('b', 150))->and($doctor->speciality)->toBe($speciality)
        ->and($doctor->user()->firstOrFail()->name)->toBe(str_repeat('a', 150));
})->with([null, str_repeat('c', 100)]);

it('D-78: field wajib yang hilang ditolak dengan pesan Indonesia tanpa membuat akun atau audit', function () {
    $this->actingAs($this->admin)->postJson('/admin/doctors', [])->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'phone', 'display_name', 'branch_ids'])
        ->assertJsonPath('errors.name.0', 'Nama lengkap wajib diisi.')
        ->assertJsonPath('errors.phone.0', 'Nomor HP wajib diisi.');
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('doctors', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-49, D-78: form menolak nilai field yang tidak valid', function (string $field, mixed $value) {
    $this->actingAs($this->admin)->postJson('/admin/doctors', [...$this->attributes, $field => $value])
        ->assertUnprocessable()->assertJsonValidationErrors($field);
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('doctors', 0);
    $this->assertDatabaseCount('doctor_branches', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    ['name', null], ['name', 42], ['name', str_repeat('a', 151)],
    ['display_name', null], ['display_name', []], ['display_name', str_repeat('a', 151)],
    ['phone', null], ['phone', 81234567890], ['phone', 'nomor salah'],
    ['speciality', []], ['speciality', str_repeat('a', 101)],
    ['branch_ids', null], ['branch_ids', '1'], ['branch_ids', []],
]);

it('D-78: cabang harus aktif ada berupa integer dan tidak berulang', function (string $case) {
    $inactive = Branch::factory()->create(['is_active' => false]);
    $branchIds = match ($case) {
        'inactive' => [$this->branch->id, $inactive->id],
        'missing' => [$this->branch->id, $inactive->id + 1000],
        'duplicate' => [$this->branch->id, $this->branch->id],
        'invalid' => [$this->branch->id, 'bukan-id'],
    };
    $this->actingAs($this->admin)->postJson('/admin/doctors', [...$this->attributes, 'branch_ids' => $branchIds])
        ->assertUnprocessable()->assertJsonValidationErrors('branch_ids.1');
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('doctors', 0);
    $this->assertDatabaseCount('doctor_branches', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['inactive', 'missing', 'duplicate', 'invalid']);

it('D-49, D-78: nomor ternormalisasi tetap unik termasuk milik akun nonaktif', function (AccountStatus $status) {
    $existing = User::factory()->create(['phone' => '6281234567890', 'account_status' => $status]);
    $before = $existing->refresh()->getRawOriginal();
    $this->actingAs($this->admin)->from('/admin/doctors')->post('/admin/doctors', $this->attributes)
        ->assertRedirect('/admin/doctors')->assertSessionHasErrors(['phone' => 'Nomor HP sudah dipakai.']);
    expect($existing->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('users', 2);
    $this->assertDatabaseCount('doctors', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with([AccountStatus::Active, AccountStatus::Inactive]);

it('ACCESS-08, D-78: tamu harus login untuk melihat dan membuat dokter', function () {
    $this->get('/admin/doctors')->assertRedirect(route('login'));
    $this->post('/admin/doctors', $this->attributes)->assertRedirect(route('login'));
    $this->assertDatabaseCount('doctors', 0);
});

it('ACCESS-08, ACCESS-09, D-78: akun tanpa branches.manage ditolak walaupun punya users.manage', function (?string $role) {
    $user = User::factory()->withCurrentConsent()->create();
    if ($role !== null) {
        $user->assignRole($role);
    }
    $user->givePermissionTo('users.manage');
    $fixtureDoctor = $role === 'assistant' ? Doctor::factory()->for($this->admin)->create() : null;
    $fixtureAssignment = $fixtureDoctor === null ? null : DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $fixtureDoctor->id, 'branch_id' => $this->branch->id,
        'assistant_user_id' => $user->id, 'status' => AssignmentStatus::Active, 'configured_at' => now(),
    ]);
    $this->actingAs($user)->get('/admin/doctors')->assertForbidden();
    $this->post('/admin/doctors', $this->attributes)->assertForbidden();
    // Hapus hanya fixture gerbang agar hitungan lama tetap mendeteksi dokter yang mungkin dibuat endpoint.
    $fixtureAssignment?->delete();
    $fixtureDoctor?->delete();
    $this->assertDatabaseCount('doctors', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with([null, 'patient', 'assistant', 'doctor', 'admin']);

it('ACCESS-09, D-78, D-244 (P4), D-439, D-555: pemegang izin branches.manage eksplisit non-Admin tidak boleh mengelola dokter (403)', function () {
    // D-244 (3): Admin tanpa cabang ditolak gerbang; D-439: izin langsung tanpa role Superadmin/Admin tidak membuka pengelolaan dokter.
    $user = User::factory()->withCurrentConsent()->create();
    $user->givePermissionTo('branches.manage');
    $this->actingAs($user)->get('/admin/doctors')->assertForbidden();
    $this->post('/admin/doctors', $this->attributes)->assertForbidden();
    $this->assertDatabaseCount('doctors', 0);
    expect(Activity::query()->where('log_name', 'access')->exists())->toBeFalse();
});

it('ACCESS-08, D-78: superadmin tidak melewati pemeriksaan permission', function () {
    Role::findByName('superadmin', 'web')->revokePermissionTo('branches.manage');
    $this->admin->unsetRelation('roles');
    $this->actingAs($this->admin)->get('/admin/doctors')->assertForbidden();
    $this->post('/admin/doctors', $this->attributes)->assertForbidden();
    $this->assertDatabaseCount('doctors', 0);
});

it('D-62, D-64, D-78: gerbang password dan persetujuan berlaku sebelum pengelolaan dokter', function () {
    $this->admin->update(['must_change_password' => true]);
    $this->actingAs($this->admin)->get('/admin/doctors')->assertRedirect(route('temporary-password.edit'));
    $this->post('/admin/doctors', $this->attributes)->assertRedirect(route('temporary-password.edit'));
    $this->admin->update(['must_change_password' => false]);
    Consent::query()->where('user_id', $this->admin->id)->delete();
    $this->get('/admin/doctors')->assertRedirect(route('consent.edit'));
    $this->post('/admin/doctors', $this->attributes)->assertRedirect(route('consent.edit'));
    $this->assertDatabaseCount('doctors', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-35, D-36, D-62, D-78: login pertama dokter baru wajib diarahkan ke penggantian password', function () {
    $this->actingAs($this->admin)->post('/admin/doctors', $this->attributes)->assertSessionHasNoErrors();
    $user = Doctor::query()->sole()->user()->firstOrFail();
    $this->post(route('logout'))->assertRedirect();
    $this->post(route('login.store'), ['phone' => $user->phone, 'password' => TemporaryPassword::VALUE])
        ->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);
    $this->get(route('dashboard'))->assertRedirect(route('temporary-password.edit'));
    $this->get('/admin/doctors')->assertRedirect(route('temporary-password.edit'));
    $this->get(route('temporary-password.edit'))->assertOk();
    expect($user->refresh()->must_change_password)->toBeTrue()->and($user->last_login_at)->not->toBeNull();
    expect(Activity::query()->where('description', 'login')->sole()->properties->all())
        ->toEqual(['user_id' => $user->id, 'result' => 'success', 'method' => 'phone_password']);
});

it('D-78: kegagalan salah satu audit membatalkan akun role profil cabang dan seluruh audit', function (string $logName) {
    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, function (Activity $activity) use ($logName): void {
        if ($activity->log_name === $logName) {
            throw new RuntimeException('Audit gagal.');
        }
    });
    try {
        expect(fn () => app(CreateDoctor::class)->handle([
            ...$this->attributes, 'phone' => '6281234567890',
        ], $this->admin))->toThrow(RuntimeException::class, 'Audit gagal.');
    } finally {
        Event::forget($event);
    }
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('doctors', 0);
    $this->assertDatabaseCount('doctor_branches', 0);
    $this->assertDatabaseCount('activity_log', 0);
    expect(DB::table('model_has_roles')->count())->toBe(1);
})->with(['auth', 'access']);
