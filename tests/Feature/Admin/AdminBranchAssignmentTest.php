<?php

use App\Actions\Admin\UpdateUserAccess;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/*
| Superadmin menetapkan cabang Admin (MT-T10.2-01). Harapan dari D-242 butir 1–2 dan D-244 butir 1–2:
| `PUT admin/users/{user}/access` menerima `branch_ids` (wajib ≥ 1 cabang aktif saat role admin dipilih), izin langsung tidak
| lagi diberikan ke Admin, pencabutan role admin melepas kaitan cabang, perubahan diaudit (cabang sebelum/sesudah), resource
| dan props memuat cabang. Hanya Superadmin (D-213/D-220).
*/

beforeEach(function () {
    $this->superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->target = User::factory()->withCurrentConsent()->create()->assignRole('patient');
    $this->branchA = Branch::factory()->create(['name' => 'Cabang Alpha']);
    $this->branchB = Branch::factory()->create(['name' => 'Cabang Beta']);
});

function abaPut(User $actor, User $target, array $body)
{
    return test()->actingAs($actor)->putJson(route('admin.users.access.update', $target), $body);
}

function abaBranchIds(User $user): array
{
    return DB::table('admin_branches')->where('admin_user_id', $user->id)->orderBy('branch_id')->pluck('branch_id')->map(fn ($id): int => (int) $id)->all();
}

function abaRoles(User $user): array
{
    return User::query()->findOrFail($user->id)->getRoleNames()->sort()->values()->all();
}

it('D-242 (1), D-244 (1): Superadmin menetapkan role admin beserta cabangnya', function () {
    abaPut($this->superadmin, $this->target, ['roles' => ['admin'], 'permissions' => [], 'branch_ids' => [$this->branchB->id, $this->branchA->id]])->assertRedirect();

    expect(abaRoles($this->target))->toBe(['admin', 'patient'])
        ->and(abaBranchIds($this->target))->toBe([$this->branchA->id, $this->branchB->id])
        ->and($this->target->fresh()->isAdminWithoutBranch())->toBeFalse();
});

it('D-242 (1): role admin wajib minimal satu cabang', function (array $branchIds) {
    abaPut($this->superadmin, $this->target, ['roles' => ['admin'], 'permissions' => [], ...$branchIds])
        ->assertUnprocessable()->assertJsonValidationErrors(['branch_ids' => 'Pilih minimal satu cabang untuk Admin.']);

    expect(abaRoles($this->target))->toBe(['patient'])->and(abaBranchIds($this->target))->toBe([]);
    $this->assertDatabaseCount('activity_log', 0);
})->with([[[]], [['branch_ids' => []]]]);

it('D-242 (1): hanya cabang aktif yang ada, bilangan bulat, tanpa duplikat', function (array $branchIds, string $errorKey) {
    $inactive = Branch::factory()->create(['is_active' => false]);
    $ids = array_map(fn ($id) => $id === 'nonaktif' ? $inactive->id : ($id === 'A' ? $this->branchA->id : $id), $branchIds);

    abaPut($this->superadmin, $this->target, ['roles' => ['admin'], 'permissions' => [], 'branch_ids' => $ids])
        ->assertUnprocessable()->assertJsonValidationErrors([$errorKey]);

    expect(abaRoles($this->target))->toBe(['patient'])->and(abaBranchIds($this->target))->toBe([]);
})->with([
    'cabang nonaktif' => [['nonaktif'], 'branch_ids.0'],
    'cabang tidak ada' => [[999999], 'branch_ids.0'],
    'bukan bilangan bulat' => [['abc'], 'branch_ids.0'],
    'duplikat' => [['A', 'A'], 'branch_ids.0'],
]);

it('D-242 (1): branch_ids bukan array ditolak dengan pesan Indonesia', function () {
    abaPut($this->superadmin, $this->target, ['roles' => ['admin'], 'permissions' => [], 'branch_ids' => 'x'])
        ->assertUnprocessable()->assertJsonValidationErrors(['branch_ids']);
});

it('D-242 (1): cabang hanya berlaku untuk role admin', function () {
    abaPut($this->superadmin, $this->target, ['roles' => ['assistant'], 'permissions' => [], 'branch_ids' => [$this->branchA->id]])
        ->assertUnprocessable()->assertJsonValidationErrors(['branch_ids' => 'Cabang hanya berlaku untuk role Admin.']);
});

it('D-242 (2): akun ber-role admin tidak menerima izin langsung (422)', function () {
    abaPut($this->superadmin, $this->target, ['roles' => ['admin'], 'permissions' => ['reports.view'], 'branch_ids' => [$this->branchA->id]])
        ->assertUnprocessable()->assertJsonValidationErrors(['permissions' => 'Admin tidak menerima izin tambahan; izin Admin mengikuti paket role dan cabangnya.']);

    expect(abaRoles($this->target))->toBe(['patient'])->and($this->target->fresh()->getDirectPermissions())->toHaveCount(0);
});

it('D-242 (2), D-244 P8: izin langsung lama akun Admin dilepas saat disimpan, izin klinis di luar 13 izin tidak disentuh', function () {
    $this->target->assignRole('admin');
    $this->target->adminBranches()->attach($this->branchA->id);
    $this->target->givePermissionTo(['reports.view', 'queue.manage', 'medical-records.view']);

    abaPut($this->superadmin, $this->target, ['roles' => ['admin'], 'permissions' => [], 'branch_ids' => [$this->branchA->id]])->assertRedirect();

    expect(User::query()->findOrFail($this->target->id)->getDirectPermissions()->pluck('name')->all())->toBe(['medical-records.view']);
});

it('D-244 (1): role admin dicabut → semua kaitan cabang dilepas (baris admin_branches dihapus, bukan data medis)', function () {
    $this->target->assignRole('admin');
    $this->target->adminBranches()->attach([$this->branchA->id, $this->branchB->id]);

    abaPut($this->superadmin, $this->target, ['roles' => [], 'permissions' => []])->assertRedirect();

    expect(abaRoles($this->target))->toBe(['patient'])->and(abaBranchIds($this->target))->toBe([]);
    $this->assertDatabaseCount('admin_branches', 0);
});

it('D-244 (1): mengganti set cabang Admin melepas yang tidak dikirim dan menambah yang baru', function () {
    $this->target->assignRole('admin');
    $this->target->adminBranches()->attach($this->branchA->id);

    abaPut($this->superadmin, $this->target, ['roles' => ['admin'], 'permissions' => [], 'branch_ids' => [$this->branchB->id]])->assertRedirect();

    expect(abaBranchIds($this->target))->toBe([$this->branchB->id]);
});

it('D-244 (1): kaitan ke cabang nonaktif dipertahankan saat menyimpan, tetapi minimal satu cabang aktif tetap wajib', function () {
    $inactive = Branch::factory()->create(['is_active' => false]);
    $this->target->assignRole('admin');
    $this->target->adminBranches()->attach($inactive->id);

    abaPut($this->superadmin, $this->target, ['roles' => ['admin'], 'permissions' => [], 'branch_ids' => []])->assertUnprocessable()->assertJsonValidationErrors('branch_ids');
    abaPut($this->superadmin, $this->target, ['roles' => ['admin'], 'permissions' => [], 'branch_ids' => [$this->branchA->id]])->assertRedirect();

    expect(abaBranchIds($this->target))->toBe([$this->branchA->id, $inactive->id]);
});

it('D-242, D-244 (3): admin tidak boleh digabung dengan superadmin; admin bersama asisten boleh', function () {
    abaPut($this->superadmin, $this->target, ['roles' => ['admin', 'superadmin'], 'permissions' => [], 'branch_ids' => [$this->branchA->id]])
        ->assertUnprocessable()->assertJsonValidationErrors(['roles' => 'Admin tidak dapat digabung dengan Superadmin.']);

    abaPut($this->superadmin, $this->target, ['roles' => ['admin', 'assistant'], 'permissions' => [], 'branch_ids' => [$this->branchA->id]])->assertRedirect();
    expect(abaRoles($this->target))->toBe(['admin', 'assistant', 'patient'])->and(abaBranchIds($this->target))->toBe([$this->branchA->id]);
});

it('D-213, D-244 butir 2: tanpa perubahan nyata (role, izin, cabang sama) tidak menulis apa pun', function () {
    $this->target->assignRole('admin');
    $this->target->adminBranches()->attach($this->branchA->id);
    $before = DB::table('admin_branches')->get()->toArray();

    abaPut($this->superadmin, $this->target, ['roles' => ['admin'], 'permissions' => [], 'branch_ids' => [$this->branchA->id]])->assertRedirect();

    expect(DB::table('admin_branches')->get()->toArray() == $before)->toBeTrue();
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-213, D-244: hanya Superadmin yang boleh; Admin ber-cabang dan pemegang users.manage non-Admin tetap 403 tanpa perubahan', function (string $kind) {
    $actor = match ($kind) {
        'admin cabang' => User::factory()->withCurrentConsent()->adminOf($this->branchA)->create(),
        'pemegang users.manage' => User::factory()->withCurrentConsent()->create()->givePermissionTo('users.manage'),
    };

    abaPut($actor, $this->target, ['roles' => ['admin'], 'permissions' => [], 'branch_ids' => [$this->branchA->id]])->assertForbidden();

    expect(abaRoles($this->target))->toBe(['patient'])->and(abaBranchIds($this->target))->toBe([]);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['admin cabang', 'pemegang users.manage']);

it('D-244: Action menolak cabang nonaktif atau kosong untuk role admin walau dipanggil langsung', function () {
    $inactive = Branch::factory()->create(['is_active' => false]);

    expect(fn () => app(UpdateUserAccess::class)->handle($this->target, ['admin'], [], $this->superadmin, []))->toThrow(ValidationException::class)
        ->and(fn () => app(UpdateUserAccess::class)->handle($this->target, ['admin'], [], $this->superadmin, [$inactive->id]))->toThrow(ValidationException::class);

    expect(abaRoles($this->target))->toBe(['patient'])->and(abaBranchIds($this->target))->toBe([]);
});

// ---------------------------------------------------------------- audit

it('D-244 (1), 04-security-privacy.md §Audit: audit update_user_access memuat cabang sebelum dan sesudah (id dan nama) hanya bila role admin terlibat', function () {
    abaPut($this->superadmin, $this->target, ['roles' => ['admin'], 'permissions' => [], 'branch_ids' => [$this->branchA->id]])->assertRedirect();
    abaPut($this->superadmin, $this->target, ['roles' => ['admin'], 'permissions' => [], 'branch_ids' => [$this->branchB->id, $this->branchA->id]])->assertRedirect();
    abaPut($this->superadmin, $this->target, ['roles' => [], 'permissions' => []])->assertRedirect();

    $logs = Activity::query()->where('log_name', 'access')->where('description', 'update_user_access')->orderBy('id')->get();
    $a = ['id' => $this->branchA->id, 'name' => 'Cabang Alpha'];
    $b = ['id' => $this->branchB->id, 'name' => 'Cabang Beta'];

    expect($logs)->toHaveCount(3)
        ->and($logs[0]->properties['before'])->toEqual(['roles' => ['patient'], 'permissions' => [], 'branches' => []])
        ->and($logs[0]->properties['after'])->toEqual(['roles' => ['admin', 'patient'], 'permissions' => [], 'branches' => [$a]])
        ->and($logs[1]->properties['before']['branches'])->toBe([$a])
        ->and($logs[1]->properties['after']['branches'])->toBe([$a, $b])
        ->and($logs[2]->properties['before']['branches'])->toBe([$a, $b])
        ->and($logs[2]->properties['after'])->toEqual(['roles' => ['patient'], 'permissions' => [], 'branches' => []]);
});

it('04-security-privacy.md §Audit: audit perubahan akses non-Admin tidak memuat kunci branches (bentuk lama tetap)', function () {
    abaPut($this->superadmin, $this->target, ['roles' => ['assistant'], 'permissions' => ['reports.view']])->assertRedirect();

    $log = Activity::query()->where('description', 'update_user_access')->sole();
    expect(array_keys($log->properties['before']))->toBe(['roles', 'permissions'])->and(array_keys($log->properties['after']))->toBe(['roles', 'permissions']);
});

it('OPS-05, D-218, D-244 (1): halaman audit menampilkan cabang sebelum/sesudah dengan label Cabang', function () {
    abaPut($this->superadmin, $this->target, ['roles' => ['admin'], 'permissions' => [], 'branch_ids' => [$this->branchA->id]])->assertRedirect();

    $this->actingAs($this->superadmin)->get('/admin/audit-log')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('logs.data.0.detail.after.branches', [['id' => $this->branchA->id, 'name' => 'Cabang Alpha']])
        ->where('logs.data.0.detail.before.branches', [])
        ->where('property_labels.branches', 'Cabang'));
});

// ---------------------------------------------------------------- resource dan props

it('D-244 (1), D-289: AdminUserResource memuat cabang Admin (id dan nama), kosong untuk akun lain', function () {
    $admin = User::factory()->withCurrentConsent()->adminOf($this->branchA, $this->branchB)->create();

    $this->actingAs($this->superadmin)->get('/admin/users')->assertOk()->assertInertia(function (Assert $page) use ($admin) {
        $rows = collect($page->toArray()['props']['users']['data'])->keyBy('id');
        expect($rows[$admin->id]['branches'])->toBe([['id' => $this->branchA->id, 'name' => 'Cabang Alpha'], ['id' => $this->branchB->id, 'name' => 'Cabang Beta']])
            ->and($rows[$this->target->id]['branches'])->toBe([])
            ->and(array_key_exists('branches', $rows[$this->superadmin->id]))->toBeTrue();
    });
});

it('D-244 (1): props admin/users memuat branch_options (cabang aktif saja) untuk Superadmin dan kosong bagi pemegang users.manage non-Superadmin', function () {
    Branch::factory()->create(['is_active' => false, 'name' => 'Cabang Tutup']);

    $this->actingAs($this->superadmin)->get('/admin/users')->assertInertia(fn (Assert $page) => $page
        ->where('branch_options', [['id' => $this->branchA->id, 'name' => 'Cabang Alpha'], ['id' => $this->branchB->id, 'name' => 'Cabang Beta']]));

    $holder = User::factory()->withCurrentConsent()->create()->givePermissionTo('users.manage');
    $this->actingAs($holder)->get('/admin/users')->assertInertia(fn (Assert $page) => $page->where('branch_options', []));
});

it('D-244: pengguna ber-role asisten bersama admin tetap dapat dikelola tanpa melanggar gerbang', function () {
    $assistant = User::factory()->withCurrentConsent()->assistantOf(Doctor::factory()->create(), Branch::factory()->create())->create()->assignRole('assistant');

    abaPut($this->superadmin, $assistant, ['roles' => ['assistant', 'admin'], 'permissions' => [], 'branch_ids' => [$this->branchB->id]])->assertRedirect();

    expect(abaBranchIds($assistant))->toBe([$this->branchB->id]);
    expect(DoctorAssistantAssignment::query()->where('assistant_user_id', $assistant->id)->count())->toBe(1);
});
