<?php

use App\Actions\Admin\UpdateUserAccess;
use App\Enums\AssignmentStatus;
use App\Models\Branch;
use App\Models\Consent;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

const UA_ASSIGNABLE_PERMISSIONS = [
    'appointments.manage', 'patients.manage', 'patients.move-account', 'schedules.manage', 'queue.manage',
    'reports.view', 'reports.export', 'users.manage', 'branches.manage', 'settings.manage',
    'consent-texts.manage', 'audit-log.view', 'whatsapp.manage',
];

beforeEach(function () {
    $this->superadmin = User::factory()->withCurrentConsent()->create();
    $this->superadmin->assignRole('superadmin');
    $this->target = User::factory()->withCurrentConsent()->create();
    $this->target->assignRole('patient');
});

function uaPut(User $actor, User|int $target, array $body)
{
    return test()->actingAs($actor)->putJson(route('admin.users.access.update', $target), $body);
}

function uaRoleNames(User $user): array
{
    return User::query()->findOrFail($user->id)->getRoleNames()->sort()->values()->all();
}

function uaDirectPermissions(User $user): array
{
    return User::query()->findOrFail($user->id)->getDirectPermissions()->pluck('name')->sort()->values()->all();
}

it('ACCESS-08, D-213: route kelola role dan izin bernama dan berbentuk persis', function () {
    expect(route('admin.users.access.update', 7, absolute: false))->toBe('/admin/users/7/access');
});

it('ACCESS-08, D-213, D-439, D-555: Superadmin mengubah role; role dokter/pasien tetap dan isian permissions lama tidak membuat izin langsung', function () {
    uaPut($this->superadmin, $this->target, ['roles' => ['assistant'], 'permissions' => ['reports.view', 'queue.manage']])
        ->assertRedirect();

    expect(uaRoleNames($this->target))->toBe(['assistant', 'patient'])
        ->and(uaDirectPermissions($this->target))->toBe([]);
});

it('ACCESS-08, D-213, D-439, D-555: kiriman role adalah set lengkap pengganti; izin langsung yang masih ada tidak disentuh dan tidak bertambah dari isian permissions', function () {
    $this->target->assignRole('admin');
    $this->target->givePermissionTo(['reports.view', 'queue.manage', 'medical-records.view']);

    uaPut($this->superadmin, $this->target, ['roles' => [], 'permissions' => ['queue.manage', 'audit-log.view']])->assertRedirect();

    expect(uaRoleNames($this->target))->toBe(['patient'])
        ->and(uaDirectPermissions($this->target))->toBe(['medical-records.view', 'queue.manage', 'reports.view']);
});

it('ACCESS-08, D-213: Superadmin boleh memberi dan mencabut role superadmin akun lain', function () {
    uaPut($this->superadmin, $this->target, ['roles' => ['superadmin'], 'permissions' => []])->assertRedirect();
    expect(uaRoleNames($this->target))->toBe(['patient', 'superadmin']);

    uaPut($this->superadmin, $this->target, ['roles' => [], 'permissions' => []])->assertRedirect();
    expect(uaRoleNames($this->target))->toBe(['patient']);
});

it('D-213: role dokter tetap pada akun yang punya profil dokter walau kiriman kosong', function () {
    $doctor = User::factory()->doctor()->create();
    $doctor->assignRole('doctor');

    uaPut($this->superadmin, $doctor, ['roles' => [], 'permissions' => []])->assertRedirect();

    expect(uaRoleNames($doctor))->toBe(['doctor']);
    $this->assertDatabaseCount('doctors', 1);
    expect(DB::table('activity_log')->where('log_name', 'access')->count())->toBe(0);
});

it('D-213: role doctor dan patient tidak bisa diberi atau dicabut dari halaman ini', function (string $role) {
    uaPut($this->superadmin, $this->target, ['roles' => [$role], 'permissions' => []])
        ->assertUnprocessable()
        ->assertJsonPath('errors.roles.0', 'Role Dokter dan Pasien tidak dapat diubah dari halaman ini.');

    expect(uaRoleNames($this->target))->toBe(['patient']);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['doctor', 'patient']);

it('D-213, D-49, D-439, D-555: isian role ditolak bila tidak valid, tanpa perubahan dan audit', function (array $body, string $errorKey) {
    uaPut($this->superadmin, $this->target, $body)->assertUnprocessable()->assertJsonValidationErrors($errorKey);

    expect(uaRoleNames($this->target))->toBe(['patient'])->and(uaDirectPermissions($this->target))->toBe([]);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    'roles hilang' => [['permissions' => []], 'roles'],
    'roles bukan array' => [['roles' => 'admin', 'permissions' => []], 'roles'],
    'role tidak dikenal' => [['roles' => ['hacker'], 'permissions' => []], 'roles.0'],
    'role ganda' => [['roles' => ['admin', 'admin'], 'permissions' => []], 'roles.0'],
    'role bukan string' => [['roles' => [1], 'permissions' => []], 'roles.0'],
]);

it('D-213, D-49, D-439, D-555: isian permissions apa pun diabaikan, bukan galat validasi; tanpa izin langsung, perubahan, dan audit', function (array $body) {
    uaPut($this->superadmin, $this->target, $body)->assertRedirect()->assertSessionHasNoErrors();

    expect(uaRoleNames($this->target))->toBe(['patient'])->and(uaDirectPermissions($this->target))->toBe([]);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    'permissions hilang' => [['roles' => []]],
    'permissions bukan array' => [['roles' => [], 'permissions' => 'reports.view']],
    'izin tidak dikenal' => [['roles' => [], 'permissions' => ['bebas.apa-saja']]],
    'izin ganda' => [['roles' => [], 'permissions' => ['reports.view', 'reports.view']]],
    'izin klinis' => [['roles' => [], 'permissions' => ['medical-records.view']]],
    'izin klinis edit' => [['roles' => [], 'permissions' => ['medical-records.edit']]],
    'izin klinis ajukan' => [['roles' => [], 'permissions' => ['medical-records.request-change']]],
    'izin lampiran' => [['roles' => [], 'permissions' => ['medical-files.manage']]],
    'izin dokter' => [['roles' => [], 'permissions' => ['assistants.manage']]],
    'izin pasien' => [['roles' => [], 'permissions' => ['appointments.book-own']]],
]);

it('ACCESS-08, D-213, D-439, D-555: tiga belas izin non-klinis lama tidak lagi bisa diberikan langsung', function () {
    uaPut($this->superadmin, $this->target, ['roles' => [], 'permissions' => UA_ASSIGNABLE_PERMISSIONS])->assertRedirect();

    expect(uaDirectPermissions($this->target))->toBe([]);
});

it('D-213: isian sisipan (id, status, password, isi role) diabaikan', function () {
    $before = $this->target->refresh()->getRawOriginal();

    uaPut($this->superadmin, $this->target, [
        'roles' => ['admin'], 'permissions' => [], 'branch_ids' => [Branch::factory()->create()->id], 'id' => 999, 'account_status' => 'inactive', 'password' => 'Sisipan123!',
        'name' => 'Nama Baru', 'phone' => '6281200000000',
    ])->assertRedirect();

    expect($this->target->refresh()->getRawOriginal())->toBe($before);
});

it('04-security-privacy.md §Otorisasi berlapis, D-213, D-439, D-555: kiriman permissions tidak membuka halaman pengelolaan; target tetap 403 pada request berikutnya', function () {
    // D-244 (3): Admin tanpa cabang ditolak gerbang; target memakai role asisten (penugasan aktif).
    $this->target->assignRole('assistant');
    DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $this->target->id, 'status' => AssignmentStatus::Active, 'configured_at' => now()]);
    $targetId = $this->target->id;

    $this->actingAs(User::query()->findOrFail($targetId))->get('/admin/branches')->assertForbidden();

    uaPut($this->superadmin, $this->target, ['roles' => ['assistant'], 'permissions' => ['branches.manage']])->assertRedirect();
    $this->actingAs(User::query()->findOrFail($targetId))->get('/admin/branches')->assertForbidden();

    uaPut($this->superadmin, $this->target, ['roles' => ['assistant'], 'permissions' => []])->assertRedirect();
    $this->actingAs(User::query()->findOrFail($targetId))->get('/admin/branches')->assertForbidden();
});

it('04-security-privacy.md §Otorisasi berlapis, D-213: cache izin di-reset saat role superadmin diberikan', function () {
    $targetId = $this->target->id;
    $this->actingAs(User::query()->findOrFail($targetId))->get('/admin/branches')->assertForbidden();

    uaPut($this->superadmin, $this->target, ['roles' => ['superadmin'], 'permissions' => []])->assertRedirect();

    $this->actingAs(User::query()->findOrFail($targetId))->get('/admin/branches')->assertOk();
});

it('ACCESS-09, D-242 (2), D-244 (2), D-625, D-880, D-890: role admin hanya punya paket 10 izin (7 operasional + branches.manage + audit-log.view + users.manage); WhatsApp dan kuota hanya untuk cabangnya', function () {
    expect(Role::findByName('admin', 'web')->permissions()->count())->toBe(10);
    $plain = User::factory()->withCurrentConsent()->create();
    $branch = Branch::factory()->create(['name' => 'Cabang Uji Akses']);

    uaPut($this->superadmin, $plain, ['roles' => ['admin'], 'permissions' => [], 'branch_ids' => [$branch->id]])->assertRedirect(); // D-244 (1): cabang wajib

    expect(uaRoleNames($plain))->toBe(['admin'])->and(User::query()->findOrFail($plain->id)->getAllPermissions())->toHaveCount(10);
    // D-244 (2), MT-T10.4-01: /admin/branches kini terbuka bagi Admin ber-cabang (lingkup cabangnya); /admin/doctors terbuka terbatas sejak MT-T10.4-02; /admin/users sejak MT-T10.4-03.
    $admin = User::query()->findOrFail($plain->id);
    expect($admin->can('whatsapp.manage'))->toBeFalse();
    config(['services.whatsapp.url' => 'http://whatsapp.test:3001', 'services.whatsapp.secret' => 'rahasia-uji-akses']);
    Http::preventStrayRequests();
    Http::fake(['http://whatsapp.test:3001/internal/sessions' => whatsappSessionsResponse([
        ['key' => 'main', 'connection' => 'connected'],
        ['key' => 'branch:'.$branch->id, 'connection' => 'connected'],
    ])]);
    $this->actingAs($admin)->get('/admin/whatsapp')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/whatsapp')
        ->has('numbers', 1)
        ->where('numbers.0.session', 'branch:'.$branch->id)
        ->where('numbers.0.branch.id', $branch->id)
        ->where('deliveries', null)->where('filters', null));
    // D-625: /admin/settings terbuka bagi Admin cabang, tetapi hanya dengan seksi kuota cabangnya; tanpa props milik Superadmin (padanan di SystemSettingManagementTest).
    $this->actingAs(User::query()->findOrFail($plain->id))->get('/admin/settings')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/settings')
        ->has('sessionQuotas', 1)
        ->where('sessionQuotas.0.branch_id', $branch->id)
        ->missing('quotaDefaults')
        ->where('canApplyToAll', false)
        ->missing('auditRetention')->missing('helpContact'));
});

it('ACCESS-09, D-213, D-220 (1), D-244 (3): admin tanpa cabang ber-users.manage langsung ditolak gerbang di semua aksi pengguna', function () {
    // D-242 (2), D-244 (3): Admin tidak lagi menerima izin langsung dan Admin tanpa cabang ditolak gerbang; izin langsung diberikan manual.
    $admin = User::factory()->withCurrentConsent()->adminOf()->create()->givePermissionTo('users.manage');
    $other = User::factory()->create();
    $other->assignRole('patient');

    $this->actingAs($admin)->get('/admin/users')->assertForbidden();
    uaPut($admin, $other, ['roles' => ['admin'], 'permissions' => []])->assertForbidden();
    $this->actingAs($admin)->patchJson(route('admin.users.status.update', $other), ['account_status' => 'inactive'])->assertForbidden();
    expect(uaRoleNames($other))->toBe(['patient'])->and(User::query()->findOrFail($other->id)->account_status->value)->toBe('active');
});

it('ACCESS-08, ACCESS-09, D-213: hanya Superadmin yang boleh; role lain atau tanpa role 403 walau diberi izin', function (?string $role) {
    $actor = User::factory()->withCurrentConsent()->create();
    if ($role !== null) {
        $actor->assignRole($role);
    }
    $actor->givePermissionTo(['users.manage', 'branches.manage']);
    $before = $this->target->refresh()->getRawOriginal();

    uaPut($actor, $this->target, ['roles' => ['admin'], 'permissions' => ['reports.view']])->assertForbidden();

    expect(uaRoleNames($this->target))->toBe(['patient'])->and(uaDirectPermissions($this->target))->toBe([])
        ->and($this->target->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with([null, 'patient', 'assistant', 'doctor', 'admin']);

it('ACCESS-08, D-213: Superadmin yang izin users.manage-nya dicabut ditolak', function () {
    Role::findByName('superadmin', 'web')->revokePermissionTo('users.manage');

    uaPut(User::query()->findOrFail($this->superadmin->id), $this->target, ['roles' => ['admin'], 'permissions' => []])->assertForbidden();

    expect(uaRoleNames($this->target))->toBe(['patient']);
});

it('D-213: akun sendiri tidak boleh diubah role dan izinnya oleh siapa pun', function () {
    uaPut($this->superadmin, $this->superadmin, ['roles' => [], 'permissions' => ['reports.view']])->assertForbidden();

    expect(uaRoleNames($this->superadmin))->toBe(['superadmin'])->and(uaDirectPermissions($this->superadmin))->toBe([]);
    $this->assertDatabaseCount('activity_log', 0);
});

it('ACCESS-08, D-80: tamu diarahkan login; user tidak ada 404; gerbang password dan persetujuan berlaku', function () {
    $this->putJson(route('admin.users.access.update', $this->target), ['roles' => [], 'permissions' => []])->assertUnauthorized();
    uaPut($this->superadmin, User::query()->max('id') + 1000, ['roles' => [], 'permissions' => []])->assertNotFound();

    $this->superadmin->update(['must_change_password' => true]);
    $this->actingAs($this->superadmin)->put(route('admin.users.access.update', $this->target), ['roles' => ['admin'], 'permissions' => []])
        ->assertRedirect(route('temporary-password.edit'));
    $this->superadmin->update(['must_change_password' => false]);
    Consent::query()->where('user_id', $this->superadmin->id)->delete();
    $this->put(route('admin.users.access.update', $this->target), ['roles' => ['admin'], 'permissions' => []])
        ->assertRedirect(route('consent.edit'));
    expect(uaRoleNames($this->target))->toBe(['patient']);
});

it('OPS-05, ACCESS-08, D-213, D-439, D-555: perubahan tercatat activitylog access before/after (role dan cabang) tanpa izin langsung, nama, atau nomor HP', function () {
    $this->target->assignRole('admin');
    $this->target->givePermissionTo(['reports.view', 'medical-records.view']);

    uaPut($this->superadmin, $this->target, ['roles' => ['assistant', 'superadmin'], 'permissions' => ['queue.manage', 'audit-log.view']])
        ->assertRedirect();

    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('access')->and($audit->description)->toBe('update_user_access')
        ->and($audit->causer_id)->toBe($this->superadmin->id)->and($audit->causer_type)->toBe(User::class)
        ->and($audit->subject_id)->toBe($this->target->id)->and($audit->subject_type)->toBe(User::class)
        ->and($audit->properties->all())->toEqual([
            'giver_user_id' => $this->superadmin->id, 'receiver_user_id' => $this->target->id,
            'scope' => ['assignment_ids' => []],
            // D-244 (1): role admin terlibat (dicabut) → kunci `branches` ikut tercatat. D-439: tanpa bagian izin langsung.
            'before' => ['roles' => ['admin', 'patient'], 'branches' => []],
            'after' => ['roles' => ['assistant', 'patient', 'superadmin'], 'branches' => []],
        ]);
    foreach ([$this->target->name, $this->target->phone] as $privateValue) {
        expect($audit->toJson())->not->toContain($privateValue);
    }
});

it('D-213: nilai sama dengan keadaan sekarang tidak menulis perubahan maupun audit', function () {
    // D-242 (2), D-244: Admin ber-cabang tanpa izin langsung; nilai sama (role, izin, cabang) → tanpa tulis.
    $branch = Branch::factory()->create();
    $this->target->assignRole('admin');
    $this->target->adminBranches()->attach($branch->id);

    uaPut($this->superadmin, $this->target, ['roles' => ['admin'], 'permissions' => [], 'branch_ids' => [$branch->id]])->assertRedirect();

    $this->assertDatabaseCount('activity_log', 0);
    expect(uaRoleNames($this->target))->toBe(['admin', 'patient']);
});

it('D-213, D-244, D-439: kegagalan audit membatalkan role dan kaitan cabang', function () {
    $branchId = Branch::factory()->create()->id;
    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, function (): void {
        throw new RuntimeException('Audit gagal.');
    });
    try {
        expect(fn () => app(UpdateUserAccess::class)->handle($this->target, ['admin'], $this->superadmin, [$branchId]))
            ->toThrow(RuntimeException::class, 'Audit gagal.');
    } finally {
        Event::forget($event);
    }

    expect(uaRoleNames($this->target))->toBe(['patient'])->and(uaDirectPermissions($this->target))->toBe([]);
    $this->assertDatabaseCount('admin_branches', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-213: sukses kembali ke halaman asal dengan toast', function () {
    $response = $this->actingAs($this->superadmin)->from('/admin/users?role=patient&page=1')
        ->put(route('admin.users.access.update', $this->target), ['roles' => ['admin'], 'permissions' => [], 'branch_ids' => [Branch::factory()->create()->id]]);

    $response->assertRedirect('/admin/users?role=patient&page=1')->assertSessionHasNoErrors();
    $this->get('/admin/users')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Role dan izin '.$this->target->name.' berhasil disimpan.',
    ]));
});

it('D-213, ACCESS-06: role asisten tidak dicabut selama masih punya penugasan aktif atau perlu konfigurasi', function (AssignmentStatus $status) {
    $assistant = User::factory()->create();
    DoctorAssistantAssignment::factory()->create([
        'doctor_id' => Doctor::factory(), 'assistant_user_id' => $assistant->id, 'status' => $status,
    ]);
    expect(uaRoleNames($assistant))->toBe(['assistant']);

    uaPut($this->superadmin, $assistant, ['roles' => [], 'permissions' => []])->assertUnprocessable()
        ->assertJsonPath('errors.roles.0', 'Asisten ini masih memiliki penugasan aktif. Minta dokter mencabutnya lebih dulu.');

    expect(uaRoleNames($assistant))->toBe(['assistant']);
    $this->assertDatabaseCount('activity_log', 0);
    expect(DoctorAssistantAssignment::query()->sole()->status)->toBe($status);
})->with([AssignmentStatus::Active, AssignmentStatus::PendingConfiguration]);

it('D-213, ACCESS-06: role asisten boleh dicabut bila penugasan sudah dicabut atau tidak ada; penugasan tidak disentuh', function () {
    $assistant = User::factory()->create();
    DoctorAssistantAssignment::factory()->create([
        'doctor_id' => Doctor::factory(), 'assistant_user_id' => $assistant->id, 'status' => AssignmentStatus::Revoked,
        'revoked_at' => now(),
    ]);
    $without = User::factory()->create();
    $without->assignRole('assistant');

    uaPut($this->superadmin, $assistant, ['roles' => [], 'permissions' => []])->assertRedirect();
    uaPut($this->superadmin, $without, ['roles' => [], 'permissions' => []])->assertRedirect();

    expect(uaRoleNames($assistant))->toBe([])->and(uaRoleNames($without))->toBe([]);
    $this->assertDatabaseCount('doctor_assistant_assignments', 1);
    expect(DoctorAssistantAssignment::query()->sole()->status)->toBe(AssignmentStatus::Revoked);
});

it('D-213: memberi role asisten tidak membuat penugasan atau data lain', function () {
    uaPut($this->superadmin, $this->target, ['roles' => ['assistant'], 'permissions' => []])->assertRedirect();

    $this->assertDatabaseCount('doctor_assistant_assignments', 0);
    $this->assertDatabaseCount('doctors', 0);
});

it('D-213: Superadmin aktif terakhir tidak boleh kehilangan role walau aktor sudah nonaktif', function () {
    $inactiveSuperadmin = User::factory()->withCurrentConsent()->create(['account_status' => 'inactive']);
    $inactiveSuperadmin->assignRole('superadmin');

    uaPut($inactiveSuperadmin, $this->superadmin, ['roles' => [], 'permissions' => []])->assertUnprocessable()
        ->assertJsonPath('errors.roles.0', 'Tidak dapat dilakukan karena ini Superadmin aktif terakhir.');

    expect(uaRoleNames($this->superadmin))->toBe(['superadmin']);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-213: role superadmin boleh dicabut dari akun lain selama masih ada Superadmin aktif lain', function () {
    $second = User::factory()->withCurrentConsent()->create();
    $second->assignRole('superadmin');

    uaPut($this->superadmin, $second, ['roles' => [], 'permissions' => []])->assertRedirect();

    expect(uaRoleNames($second))->toBe([])->and(uaRoleNames($this->superadmin))->toBe(['superadmin']);
});

it('D-213: role superadmin pada akun nonaktif boleh dicabut karena tidak mengurangi Superadmin aktif', function () {
    $inactive = User::factory()->create(['account_status' => 'inactive']);
    $inactive->assignRole('superadmin');

    uaPut($this->superadmin, $inactive, ['roles' => [], 'permissions' => []])->assertRedirect();

    expect(uaRoleNames($inactive))->toBe([]);
});

it('D-213: tidak ada penghapusan data akun atau pasien', function () {
    $patientsBefore = DB::table('patients')->count();
    $usersBefore = DB::table('users')->count();

    uaPut($this->superadmin, $this->target, ['roles' => ['admin'], 'permissions' => [], 'branch_ids' => [Branch::factory()->create()->id]])->assertRedirect();

    expect(DB::table('users')->count())->toBe($usersBefore)->and(DB::table('patients')->count())->toBe($patientsBefore);
});
