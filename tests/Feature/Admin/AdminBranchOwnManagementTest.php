<?php

use App\Actions\Admin\CreateBranch;
use App\Actions\Admin\UpdateBranch;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

/*
| Admin mengubah cabangnya + audit tambah/ubah cabang (MT-T10.4-01). Harapan dari D-241 butir 1 (OQ-31), D-242 butir 3a,
| D-244 butir 2 ("urutan pemasangan"), P2, P4: role admin mendapat `branches.manage` bersama lingkupnya; Admin hanya melihat dan
| mengubah NAMA dan ALAMAT cabangnya (zona waktu/status → 422), tidak membuat cabang; halaman Dokter tetap tertutup bagi Admin
| sampai MT-T10.4-02; pemegang izin non-Admin dan Superadmin tidak berubah; setiap tambah/ubah tercatat di log `branches`.
*/

beforeEach(function () {
    $clinic = Clinic::factory()->create();
    $this->branchA = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Alpha', 'address' => 'Jl. Alpha 1', 'timezone' => 'Asia/Jakarta']);
    $this->branchB = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Beta', 'address' => 'Jl. Beta 2', 'timezone' => 'Asia/Jakarta']);
    $this->adminA = User::factory()->withCurrentConsent()->adminOf($this->branchA)->create();
    $this->adminNone = User::factory()->withCurrentConsent()->adminOf()->create();
    $this->superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->holder = User::factory()->withCurrentConsent()->create()->givePermissionTo('branches.manage');
});

// ---------------------------------------------------------------- izin dan daftar

it('D-244 (2): role admin mendapat branches.manage (+ audit-log.view MT-T10.4-04, users.manage MT-T10.4-03)', function () {
    $admin = Role::findByName('admin', 'web');

    expect($admin->hasPermissionTo('branches.manage', 'web'))->toBeTrue()
        ->and($admin->hasPermissionTo('users.manage', 'web'))->toBeTrue() // MT-T10.4-03
        ->and($admin->hasPermissionTo('audit-log.view', 'web'))->toBeTrue(); // MT-T10.4-04
});

it('D-242 (3a), D-439, D-555: daftar cabang Admin hanya cabangnya; Superadmin melihat semua dan pemegang izin langsung non-Admin ditolak; flag can_manage_all', function () {
    $this->actingAs($this->adminA)->get('/admin/branches')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('branches.data', 1)->where('branches.data.0.id', $this->branchA->id)->where('can_manage_all', false));
    foreach ([$this->superadmin] as $actor) {
        $this->actingAs($actor)->get('/admin/branches')->assertInertia(fn (Assert $page) => $page->has('branches.data', 2)->where('can_manage_all', true));
    }
    $this->actingAs($this->holder)->get('/admin/branches')->assertForbidden();
});

it('D-244 (3): Admin tanpa cabang ditolak 403 di semua aksi cabang', function () {
    $this->actingAs($this->adminNone)->get('/admin/branches')->assertForbidden();
    $this->post('/admin/branches', ['name' => 'Baru'])->assertForbidden();
    $this->patch('/admin/branches/'.$this->branchA->id, ['name' => 'Ubah'])->assertForbidden();
});

// ---------------------------------------------------------------- ubah (nama + alamat)

it('P2, D-242 (3a): Admin mengubah nama dan alamat cabangnya; hasil dan toast', function () {
    $this->actingAs($this->adminA)->patch('/admin/branches/'.$this->branchA->id, ['name' => 'Alpha Baru', 'address' => 'Jl. Baru 9'])
        ->assertSessionHasNoErrors()->assertRedirect('/admin/branches');

    expect($this->branchA->refresh()->name)->toBe('Alpha Baru')->and($this->branchA->address)->toBe('Jl. Baru 9')
        ->and($this->branchA->timezone)->toBe('Asia/Jakarta')->and($this->branchA->is_active)->toBeTrue();
});

it('P2: Admin yang mengirim zona waktu atau status → 422 tanpa perubahan (ditolak, bukan diabaikan)', function (array $payload, string $field, string $message) {
    $before = $this->branchA->refresh()->getRawOriginal();

    $this->actingAs($this->adminA)->patchJson('/admin/branches/'.$this->branchA->id, ['name' => 'Alpha Baru', ...$payload])
        ->assertUnprocessable()->assertJsonValidationErrors([$field => $message]);

    expect($this->branchA->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    'zona waktu' => [['timezone' => 'Asia/Makassar'], 'timezone', 'Zona waktu cabang hanya dapat diubah Superadmin.'],
    'status' => [['is_active' => false], 'is_active', 'Status cabang hanya dapat diubah Superadmin.'],
]);

it('D-244, D-546: Admin cabang yang mengirim zona waktu, sama dengan tersimpan atau di luar tiga zona, tetap ditolak timezone_superadmin_only tanpa perubahan', function (string $timezone) {
    $before = $this->branchA->refresh()->getRawOriginal();

    $this->actingAs($this->adminA)->patchJson('/admin/branches/'.$this->branchA->id, ['timezone' => $timezone])
        ->assertUnprocessable()->assertJsonValidationErrors(['timezone' => 'Zona waktu cabang hanya dapat diubah Superadmin.']);

    expect($this->branchA->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['Asia/Jakarta', 'Europe/London']);

it('D-242 (3a): Admin membuat cabang → 403; cabang lain → 404 tanpa perubahan', function () {
    $before = $this->branchB->refresh()->getRawOriginal();

    $this->actingAs($this->adminA)->postJson('/admin/branches', ['name' => 'Baru'])->assertForbidden();
    $this->patchJson('/admin/branches/'.$this->branchB->id, ['name' => 'Ubah Beta'])->assertNotFound();

    expect($this->branchB->refresh()->getRawOriginal())->toBe($before)->and(Branch::query()->count())->toBe(2);
});

it('P4, D-76, D-439, D-555: Superadmin membuat dan mengubah semua field; pemegang izin non-Admin ditolak 403 tanpa perubahan', function (string $who) {
    $actor = $who === 'superadmin' ? $this->superadmin : $this->holder;
    $before = $this->branchB->refresh()->getRawOriginal();

    if ($who === 'holder') {
        $this->actingAs($actor)->post('/admin/branches', ['name' => 'Cabang Gamma', 'timezone' => 'Asia/Makassar', 'is_active' => true])->assertForbidden();
        $this->patch('/admin/branches/'.$this->branchB->id, ['timezone' => 'Asia/Jayapura', 'is_active' => false])->assertForbidden();

        expect(Branch::query()->where('name', 'Cabang Gamma')->exists())->toBeFalse()->and($this->branchB->refresh()->getRawOriginal())->toBe($before);

        return;
    }

    $this->actingAs($actor)->post('/admin/branches', ['name' => 'Cabang Gamma', 'timezone' => 'Asia/Makassar', 'is_active' => true])->assertSessionHasNoErrors();
    $this->patch('/admin/branches/'.$this->branchB->id, ['timezone' => 'Asia/Jayapura', 'is_active' => false])->assertSessionHasNoErrors();

    expect(Branch::query()->where('name', 'Cabang Gamma')->value('timezone'))->toBe('Asia/Makassar')
        ->and($this->branchB->refresh()->timezone)->toBe('Asia/Jayapura')->and($this->branchB->is_active)->toBeFalse();
})->with(['superadmin', 'holder']);

// ---------------------------------------------------------------- halaman Dokter tetap tertutup bagi Admin (sampai MT-T10.4-02)

it('D-244 (2), MT-T10.4-02: halaman Dokter terbuka terbatas bagi Admin; tambah dokter, set penuh, dan status global tetap 403; pemegang izin langsung non-Admin juga 403 (D-439, D-555)', function () {
    // Lama (MT-T10.4-01): GET admin/doctors 403 (penahanan sementara) → baru: 200 terbatas cabangnya (D-242 butir 3b).
    $doctor = Doctor::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $this->branchA->id]);

    $this->actingAs($this->adminA)->get('/admin/doctors')->assertOk();
    $this->post('/admin/doctors', ['name' => 'Dokter Baru'])->assertForbidden();
    $this->putJson("/admin/doctors/{$doctor->id}/branches", ['branch_ids' => [$this->branchA->id]])->assertForbidden();
    $this->patchJson("/admin/doctors/{$doctor->id}/status", ['is_active' => false])->assertForbidden();
    expect($doctor->refresh()->is_active)->toBeTrue();

    $this->actingAs($this->holder)->get('/admin/doctors')->assertForbidden();
});

// ---------------------------------------------------------------- audit log branches

it('OQ-31, D-241: CreateBranch menulis log branches create_branch dengan pelaku, objek, dan after lengkap (before null)', function () {
    $this->actingAs($this->superadmin)->post('/admin/branches', ['name' => 'Cabang Gamma', 'address' => 'Jl. Gamma 3', 'timezone' => 'Asia/Makassar', 'is_active' => true])
        ->assertSessionHasNoErrors();

    $branch = Branch::query()->where('name', 'Cabang Gamma')->sole();
    $log = Activity::query()->where('log_name', 'branches')->sole();
    expect($log->description)->toBe('create_branch')->and($log->causer_id)->toBe($this->superadmin->id)
        ->and($log->subject_id)->toBe($branch->id)->and($log->subject_type)->toBe(Branch::class)
        ->and($log->properties->all())->toEqual([
            'branch_id' => $branch->id, 'before' => null,
            'after' => ['name' => 'Cabang Gamma', 'address' => 'Jl. Gamma 3', 'timezone' => 'Asia/Makassar', 'is_active' => true],
        ]);
});

it('OQ-31, D-241: UpdateBranch menulis update_branch dengan before dan after nama, alamat, zona waktu, status', function () {
    $this->actingAs($this->superadmin)->patch('/admin/branches/'.$this->branchA->id, ['name' => 'Alpha Baru', 'timezone' => 'Asia/Makassar', 'is_active' => false])
        ->assertSessionHasNoErrors();

    $log = Activity::query()->where('log_name', 'branches')->sole();
    expect($log->description)->toBe('update_branch')->and($log->causer_id)->toBe($this->superadmin->id)->and($log->subject_id)->toBe($this->branchA->id)
        ->and($log->properties->all())->toEqual([
            'branch_id' => $this->branchA->id,
            'before' => ['name' => 'Cabang Alpha', 'address' => 'Jl. Alpha 1', 'timezone' => 'Asia/Jakarta', 'is_active' => true],
            'after' => ['name' => 'Alpha Baru', 'address' => 'Jl. Alpha 1', 'timezone' => 'Asia/Makassar', 'is_active' => false],
        ]);
});

it('OQ-31: Admin yang mengubah nama tercatat sebagai pelaku; tanpa perubahan nyata tidak ada log dan tidak ada tulis', function () {
    $this->actingAs($this->adminA)->patch('/admin/branches/'.$this->branchA->id, ['name' => 'Cabang Alpha', 'address' => 'Jl. Alpha 1'])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('activity_log', 0);

    $this->patch('/admin/branches/'.$this->branchA->id, ['name' => 'Alpha Baru'])->assertSessionHasNoErrors();
    expect(Activity::query()->where('log_name', 'branches')->sole()->causer_id)->toBe($this->adminA->id);
});

it('OQ-31: kegagalan audit membatalkan perubahan cabang (satu transaksi)', function () {
    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, function (): void {
        throw new RuntimeException('Audit gagal.');
    });
    try {
        expect(fn () => app(UpdateBranch::class)->handle($this->branchA, ['name' => 'Alpha Baru'], $this->superadmin))
            ->toThrow(RuntimeException::class, 'Audit gagal.')
            ->and(fn () => app(CreateBranch::class)->handle(['name' => 'Cabang Gamma'], $this->superadmin))
            ->toThrow(RuntimeException::class, 'Audit gagal.');
    } finally {
        Event::forget($event);
    }

    expect($this->branchA->refresh()->name)->toBe('Cabang Alpha')->and(Branch::query()->count())->toBe(2);
});

it('OPS-05, D-218, OQ-31: halaman audit menampilkan log cabang berlabel dan filter jenis log branches diterima', function () {
    $this->actingAs($this->superadmin)->patch('/admin/branches/'.$this->branchA->id, ['name' => 'Alpha Baru'])->assertSessionHasNoErrors();

    $this->get('/admin/audit-log?log_name=branches')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('logs.data.0.log_label', 'Cabang')->where('logs.data.0.action_label', 'Ubah cabang')
        ->where('logs.data.0.subject', ['type_label' => 'Cabang', 'id' => $this->branchA->id])
        ->where('logs.data.0.detail.after.name', 'Alpha Baru')->where('logs.data.0.detail.before.name', 'Cabang Alpha')
        ->where('logs.data.0.detail.info.branch_id', $this->branchA->id)
        ->where('property_labels.address', 'Alamat')->where('property_labels.timezone', 'Zona waktu')->where('property_labels.is_active', 'Aktif')
        ->where('options.log_names', fn ($names) => collect($names)->pluck('value')->contains('branches')));
});

it('OQ-31: nama aksi tambah cabang berlabel "Tambah cabang"', function () {
    $this->actingAs($this->superadmin)->post('/admin/branches', ['name' => 'Cabang Gamma'])->assertSessionHasNoErrors();

    $this->get('/admin/audit-log?log_name=branches')->assertInertia(fn (Assert $page) => $page->where('logs.data.0.action_label', 'Tambah cabang'));
});

it('D-244 (2): tidak ada penghapusan cabang atau kaitan oleh aksi cabang', function () {
    $count = DB::table('branches')->count();
    $this->actingAs($this->adminA)->patch('/admin/branches/'.$this->branchA->id, ['name' => 'Alpha Baru']);

    expect(DB::table('branches')->count())->toBe($count);
});
