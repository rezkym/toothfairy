<?php

use App\Actions\Admin\CreateAssistant;
use App\Enums\AccountStatus;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Support\TemporaryPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/*
| Admin cabang membuat akun asisten untuk cabangnya (PK-06, D-627). Harapan: akun menyimpan cabang pembuat di `users.created_for_branch_id`
| (satu cabang otomatis, lebih dari satu wajib dipilih, id di luar lingkup → 422 dengan pesan yang sama seperti id tidak ada); akun
| masuk "akun di cabangnya" (UserPolicy::inBranchScope, juga ListUsers) selama BELUM PERNAH punya baris penugasan apa pun; begitu ada satu
| baris (pending/active/revoked) penanda tidak dipakai lagi selamanya; Admin hanya lihat, nonaktif/aktif, dan reset sandi — tidak
| mengubah role/cabang Admin dan tidak mengganti nomor HP; akun buatan Superadmin (null) tidak terpengaruh.
*/

beforeEach(function () {
    $clinic = Clinic::factory()->create();
    $this->a = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Alpha']);
    $this->b = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Beta']);
    $this->c = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Gamma', 'is_active' => false]);
    $this->adminA = User::factory()->withCurrentConsent()->adminOf($this->a)->create(['name' => 'Admin Alpha']);
    $this->adminB = User::factory()->withCurrentConsent()->adminOf($this->b)->create(['name' => 'Admin Beta']);
    $this->adminAB = User::factory()->withCurrentConsent()->adminOf($this->a, $this->b)->create(['name' => 'Admin Alpha Beta']);
    $this->adminNone = User::factory()->withCurrentConsent()->adminOf()->create();
    $this->superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->holder = User::factory()->withCurrentConsent()->create()->assignRole('doctor')->givePermissionTo('users.manage');
    $this->doctor = Doctor::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->a->id]);
    $this->body = ['verification_method' => 'Menunjukkan KTP asli', 'reason' => 'Lupa password'];
    $this->createdBy = function (User $admin, Branch $branch, string $name = 'Asisten Baru', string $phone = '0812 0000 0001'): User {
        test()->actingAs($admin)->post('/admin/users', ['name' => $name, 'phone' => $phone, 'created_for_branch_id' => $branch->id])->assertSessionHasNoErrors();

        return User::query()->where('name', $name)->sole();
    };
    $this->listed = fn (User $viewer): array => collect(test()->actingAs($viewer)->get('/admin/users')->assertOk()->inertiaProps('users.data'))->pluck('id')->map(fn ($id): int => (int) $id)->all();
});

// ---------------------------------------------------------------- membuat

it('D-627: Admin satu cabang membuat asisten tanpa memilih cabang; akun tersimpan untuk cabangnya, sandi sementara, tanpa penugasan', function () {
    $this->actingAs($this->adminA)->post('/admin/users', ['name' => 'Asisten Baru', 'phone' => '0812 0000 0001'])
        ->assertSessionHasNoErrors()->assertRedirect('/admin/users');

    $user = User::query()->where('name', 'Asisten Baru')->sole();
    expect($user->created_for_branch_id)->toBe($this->a->id)->and($user->getRoleNames()->all())->toBe(['assistant'])
        ->and($user->phone)->toBe('6281200000001')->and($user->must_change_password)->toBeTrue()
        ->and($user->account_status)->toBe(AccountStatus::Active)->and(Hash::check(TemporaryPassword::VALUE, $user->password))->toBeTrue()
        ->and(DoctorAssistantAssignment::query()->where('assistant_user_id', $user->id)->exists())->toBeFalse();
    $this->get('/admin/users')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', ['type' => 'success', 'message' => 'Pengguna Asisten Baru berhasil ditambahkan.']));
});

it('D-627: Admin dua cabang wajib memilih cabang; dengan pilihan akun tersimpan untuk cabang itu', function () {
    $this->actingAs($this->adminAB)->postJson('/admin/users', ['name' => 'Asisten Baru', 'phone' => '0812 0000 0001'])
        ->assertUnprocessable()->assertJsonValidationErrors(['created_for_branch_id' => 'Cabang wajib diisi.']);
    expect(User::query()->where('name', 'Asisten Baru')->exists())->toBeFalse();

    $this->post('/admin/users', ['name' => 'Asisten Beta', 'phone' => '0812 0000 0002', 'created_for_branch_id' => $this->b->id])->assertSessionHasNoErrors();
    expect(User::query()->where('name', 'Asisten Beta')->value('created_for_branch_id'))->toBe($this->b->id);
});

it('D-627: cabang di luar lingkup, nonaktif, atau tidak ada ditolak 422 dengan pesan yang sama tanpa membuat akun atau audit', function (string $case) {
    $branchId = match ($case) {
        'cabang lain' => $this->b->id, 'cabang nonaktif' => $this->c->id, 'tidak ada' => 999999,
    };

    $response = $this->actingAs($this->adminA)->postJson('/admin/users', ['name' => 'Asisten Baru', 'phone' => '0812 0000 0001', 'created_for_branch_id' => $branchId])
        ->assertUnprocessable()->assertJsonValidationErrors(['created_for_branch_id' => 'Cabang yang dipilih tidak valid.']);

    expect($response->getContent())->not->toContain('Cabang Beta')->and(User::query()->where('name', 'Asisten Baru')->exists())->toBeFalse();
    $this->assertDatabaseCount('activity_log', 0);
})->with(['cabang lain', 'cabang nonaktif', 'tidak ada']);

it('D-627, D-244 (3): Admin tanpa cabang dan pemegang izin langsung non-Admin ditolak 403 membuat asisten', function () {
    foreach ([$this->adminNone, $this->holder] as $actor) {
        $this->actingAs($actor)->postJson('/admin/users', ['name' => 'Asisten Baru', 'phone' => '0812 0000 0001', 'created_for_branch_id' => $this->a->id])->assertForbidden();
    }

    expect(User::query()->where('name', 'Asisten Baru')->exists())->toBeFalse();
});

it('D-627 butir 4: Admin tidak dapat menyelipkan role, izin, atau penanda lain saat membuat asisten', function () {
    $this->actingAs($this->adminA)->post('/admin/users', [
        'name' => 'Asisten Baru', 'phone' => '0812 0000 0001', 'roles' => ['admin'], 'branch_ids' => [$this->a->id],
        'permissions' => ['users.manage'], 'is_primary_superadmin' => true, 'account_status' => 'inactive',
    ])->assertSessionHasNoErrors();

    $user = User::query()->where('name', 'Asisten Baru')->sole();
    expect($user->getRoleNames()->all())->toBe(['assistant'])->and($user->getDirectPermissions())->toHaveCount(0)
        ->and($user->adminBranches()->count())->toBe(0)->and($user->is_primary_superadmin)->toBeFalse()
        ->and($user->account_status)->toBe(AccountStatus::Active);
});

it('D-627: akun asisten buatan Superadmin tidak menyimpan cabang pembuat walau isian dikirim; audit tidak berubah', function () {
    $this->actingAs($this->superadmin)->post('/admin/users', ['name' => 'Asisten Super', 'phone' => '0812 0000 0003', 'created_for_branch_id' => $this->a->id])
        ->assertSessionHasNoErrors();

    $user = User::query()->where('name', 'Asisten Super')->sole();
    expect($user->created_for_branch_id)->toBeNull()
        ->and(Activity::query()->where('log_name', 'auth')->sole()->properties->all())->toEqual(['user_id' => $user->id, 'result' => 'success', 'method' => 'admin_assistant'])
        ->and(Activity::query()->where('log_name', 'access')->sole()->properties->all())->toEqual([
            'giver_user_id' => $this->superadmin->id, 'receiver_user_id' => $user->id, 'scope' => ['assignment_ids' => []],
            'before' => ['roles' => []], 'after' => ['roles' => ['assistant']],
        ]);
});

it('D-627, D-628 butir audit: pembuatan oleh Admin mencatat cabang pembuat tanpa HP atau sandi dan tampil di audit cabang itu saja', function () {
    $user = ($this->createdBy)($this->adminA, $this->a);

    $auth = Activity::query()->where('log_name', 'auth')->sole();
    $access = Activity::query()->where('log_name', 'access')->sole();
    expect($auth->properties->all())->toEqual(['user_id' => $user->id, 'result' => 'success', 'method' => 'admin_assistant', 'branch_id' => $this->a->id])
        ->and($access->properties->all())->toEqual([
            'giver_user_id' => $this->adminA->id, 'receiver_user_id' => $user->id,
            'scope' => ['assignment_ids' => [], 'branch_id' => $this->a->id],
            'before' => ['roles' => []], 'after' => ['roles' => ['assistant']],
        ])
        ->and(Activity::query()->get()->toJson())->not->toContain(TemporaryPassword::VALUE)
        ->not->toContain($user->phone)
        ->and(DB::table('activity_log_branches')->whereIn('activity_log_id', [$auth->id, $access->id])->pluck('branch_id')->unique()->values()->all())->toBe([$this->a->id]);
});

it('D-628 butir audit: halaman audit Admin cabang pembuat memuat pembuatan akun dan pemberian role asisten; Admin cabang lain tidak', function () {
    ($this->createdBy)($this->adminA, $this->a);
    $descriptions = fn (User $viewer): array => collect($this->actingAs($viewer)->get('/admin/audit-log')->assertOk()->inertiaProps('logs.data'))->pluck('description')->all();

    expect($descriptions($this->adminA))->toEqualCanonicalizing(['create_temporary_account', 'assign_role'])
        ->and($descriptions($this->adminB))->toBe([])
        ->and(collect($this->actingAs($this->adminA)->get('/admin/audit-log?log_name=auth')->inertiaProps('logs.data'))->first()['detail']['info'])
        ->toMatchArray(['method' => 'admin_assistant', 'branch_id' => $this->a->id]);
});

it('D-627: kegagalan audit membatalkan akun dan role (satu transaksi)', function () {
    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, function (): void {
        throw new RuntimeException('Audit gagal.');
    });
    try {
        expect(fn () => app(CreateAssistant::class)->handle(['name' => 'Asisten Baru', 'phone' => '6281200000001', 'created_for_branch_id' => $this->a->id], $this->adminA))
            ->toThrow(RuntimeException::class, 'Audit gagal.');
    } finally {
        Event::forget($event);
    }

    expect(User::query()->where('name', 'Asisten Baru')->exists())->toBeFalse();
});

// ---------------------------------------------------------------- lingkup "akun di cabangnya"

it('D-627 butir 2: akun tampil di daftar Pengguna cabang pembuat, tidak di cabang lain, dan akses langsung dari cabang lain 404', function () {
    $user = ($this->createdBy)($this->adminA, $this->a);

    expect(($this->listed)($this->adminA))->toContain($user->id)
        ->and(($this->listed)($this->adminB))->not->toContain($user->id)
        ->and(($this->listed)($this->adminAB))->toContain($user->id);
    $this->actingAs($this->adminB)->postJson(route('admin.users.password-reset.store', $user), $this->body)->assertNotFound();
    $this->patchJson(route('admin.users.status.update', $user), ['account_status' => 'inactive'])->assertNotFound();
    expect($user->refresh()->account_status)->toBe(AccountStatus::Active);
});

it('D-627 butir 2: akun buatan Superadmin dan akun lama tanpa cabang pembuat tidak masuk lingkup Admin', function () {
    $this->actingAs($this->superadmin)->post('/admin/users', ['name' => 'Asisten Super', 'phone' => '0812 0000 0003'])->assertSessionHasNoErrors();
    $user = User::query()->where('name', 'Asisten Super')->sole();

    expect(($this->listed)($this->adminA))->not->toContain($user->id);
    $this->actingAs($this->adminA)->postJson(route('admin.users.password-reset.store', $user), $this->body)->assertNotFound();
});

it('D-627 butir 3: penanda cabang pembuat dilepas selamanya begitu akun punya satu baris penugasan apa pun, dan tidak kembali setelah dicabut', function (string $status, string $branchKey) {
    $user = ($this->createdBy)($this->adminA, $this->a);
    expect(($this->listed)($this->adminA))->toContain($user->id);

    $assignment = DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->{$branchKey}->id, 'assistant_user_id' => $user->id, 'status' => $status,
    ]);
    expect(($this->listed)($this->adminA))->not->toContain($user->id);
    $this->actingAs($this->adminA)->postJson(route('admin.users.password-reset.store', $user), $this->body)->assertNotFound();

    $assignment->update(['status' => 'revoked', 'revoked_at' => now()]);
    expect(($this->listed)($this->adminA))->not->toContain($user->id)
        ->and($user->refresh()->created_for_branch_id)->toBe($this->a->id);
})->with([
    'pending di cabang pembuat' => ['pending_configuration', 'a'],
    'pending di cabang lain' => ['pending_configuration', 'b'],
    'aktif di cabang lain' => ['active', 'b'],
    'dicabut di cabang pembuat' => ['revoked', 'a'],
]);

it('D-627 butir 3: asisten aktif di cabang pembuat tetap terlihat lewat penugasan aktif, dan asisten aktif di cabang lain terlihat Admin cabang lain', function () {
    $user = ($this->createdBy)($this->adminA, $this->a);
    DoctorAssistantAssignment::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->a->id, 'assistant_user_id' => $user->id, 'status' => 'active']);
    expect(($this->listed)($this->adminA))->toContain($user->id)->and(($this->listed)($this->adminB))->not->toContain($user->id);

    $other = Doctor::factory()->create();
    DoctorAssistantAssignment::factory()->create(['doctor_id' => $other->id, 'branch_id' => $this->b->id, 'assistant_user_id' => $user->id, 'status' => 'active']);
    expect(($this->listed)($this->adminB))->toContain($user->id);
});

it('D-627: jumlah query daftar Pengguna Admin tetap saat asisten buatan bertambah (tanpa N+1)', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->adminA)->get('/admin/users')->assertOk();
        $total = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $total;
    };
    ($this->createdBy)($this->adminA, $this->a);
    $count();
    $few = $count();
    foreach (range(2, 7) as $number) {
        User::factory()->create(['created_for_branch_id' => $this->a->id])->assignRole('assistant');
    }

    expect($count())->toBe($few);
});

// ---------------------------------------------------------------- yang boleh dan tidak boleh atas akun itu

it('D-627 butir 4: Admin mereset sandi, menonaktifkan, dan mengaktifkan kembali akun asisten buatannya', function () {
    $user = ($this->createdBy)($this->adminA, $this->a);

    $this->postJson(route('admin.users.password-reset.store', $user), $this->body)->assertCreated()->assertJsonStructure(['code', 'valid_minutes']);
    $this->patchJson(route('admin.users.status.update', $user), ['account_status' => 'inactive'])->assertRedirect();
    expect($user->refresh()->account_status)->toBe(AccountStatus::Inactive);
    $this->patchJson(route('admin.users.status.update', $user), ['account_status' => 'active'])->assertRedirect();
    expect($user->refresh()->account_status)->toBe(AccountStatus::Active);
});

it('D-627 butir 4: Admin tidak mengubah role atau cabang Admin dan tidak mengganti nomor HP akun asisten buatannya', function () {
    $user = ($this->createdBy)($this->adminA, $this->a);
    $user->update(['account_status' => AccountStatus::Inactive]);
    $phone = $user->phone;

    $this->actingAs($this->adminA)->putJson(route('admin.users.access.update', $user), ['roles' => ['admin'], 'branch_ids' => [$this->a->id]])->assertForbidden();
    $this->patchJson(route('admin.users.phone.update', $user), ['phone' => '081299990000', 'reason' => 'Nomor lama hilang'])->assertForbidden();

    expect($user->refresh()->getRoleNames()->all())->toBe(['assistant'])->and($user->adminBranches()->count())->toBe(0)->and($user->phone)->toBe($phone);
    $row = collect($this->get('/admin/users')->inertiaProps('users.data'))->firstWhere('id', $user->id);
    expect($row)->toMatchArray(['can_update_access' => false, 'can_change_phone' => false, 'can_reset_password' => true, 'can_update_status' => true]);
});

it('D-627 butir 4: Superadmin tetap mengelola akun asisten buatan Admin (akses, status, sandi)', function () {
    $user = ($this->createdBy)($this->adminA, $this->a);

    $row = collect($this->actingAs($this->superadmin)->get('/admin/users')->inertiaProps('users.data'))->firstWhere('id', $user->id);
    expect($row)->toMatchArray(['can_update_access' => true, 'can_reset_password' => true, 'can_update_status' => true]);
    $this->postJson(route('admin.users.password-reset.store', $user), $this->body)->assertCreated();
});

it('D-627: Admin cabang tetap tidak melihat, mereset, atau menonaktifkan Admin lain atau Superadmin', function () {
    foreach ([$this->adminB, $this->adminAB, $this->superadmin] as $target) {
        $this->actingAs($this->adminA)->postJson(route('admin.users.password-reset.store', $target), $this->body)->assertNotFound();
        $this->patchJson(route('admin.users.status.update', $target), ['account_status' => 'inactive'])->assertNotFound();
    }
    expect(($this->listed)($this->adminA))->not->toContain($this->adminB->id)
        ->not->toContain($this->adminAB->id)
        ->not->toContain($this->superadmin->id);
});

// ---------------------------------------------------------------- props

it('D-627: props admin/users — can_create untuk Admin dan Superadmin; pilihan cabang asisten hanya cabang aktif yang dipegang Admin', function () {
    $this->actingAs($this->adminA)->get('/admin/users')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('can_create', true)->where('can_manage_all', false)
        ->where('assistant_branch_options', [['id' => $this->a->id, 'name' => 'Cabang Alpha']]));
    $this->actingAs($this->adminAB)->get('/admin/users')->assertInertia(fn (Assert $page) => $page
        ->where('assistant_branch_options', [['id' => $this->a->id, 'name' => 'Cabang Alpha'], ['id' => $this->b->id, 'name' => 'Cabang Beta']]));
    $this->actingAs($this->superadmin)->get('/admin/users')->assertInertia(fn (Assert $page) => $page
        ->where('can_create', true)->where('can_manage_all', true)->where('assistant_branch_options', []));
});
