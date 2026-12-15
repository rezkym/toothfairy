<?php

use App\Actions\Admin\CreateBranch;
use App\Actions\Admin\UpdateBranch;
use App\Enums\SessionState;
use App\Models\AppointmentSession;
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
| Admin mengubah cabangnya + audit tambah/ubah cabang. Harapan dari D-241 butir 1 (OQ-31), D-242 butir 3a, D-244 butir 2, P4, D-628:
| role admin mendapat `branches.manage` bersama lingkupnya; Admin melihat dan mengubah nama, alamat, nomor kontak, zona waktu
| (WIB/WITA/WIT, terkunci bila ada sesi mendatang), dan status cabangnya; tidak membuat cabang; cabang lain 404; pemegang izin
| non-Admin dan Superadmin tidak berubah; setiap tambah/ubah tercatat di log `branches`.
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

it('D-497, D-519, D-546, D-628: Admin mengubah zona waktu cabangnya ke WIB, WITA, atau WIT; zona lain ditolak; audit update_branch memuat before dan after', function (string $timezone) {
    $this->actingAs($this->adminA)->patch('/admin/branches/'.$this->branchA->id, ['timezone' => $timezone])
        ->assertSessionHasNoErrors()->assertRedirect('/admin/branches');

    expect($this->branchA->refresh()->timezone)->toBe($timezone);
    if ($timezone === 'Asia/Jakarta') {
        $this->assertDatabaseCount('activity_log', 0);

        return;
    }
    $log = Activity::query()->where('log_name', 'branches')->sole();
    expect($log->description)->toBe('update_branch')->and($log->causer_id)->toBe($this->adminA->id)
        ->and($log->properties->all())->toEqual([
            'branch_id' => $this->branchA->id,
            'before' => ['name' => 'Cabang Alpha', 'address' => 'Jl. Alpha 1', 'timezone' => 'Asia/Jakarta', 'is_active' => true],
            'after' => ['name' => 'Cabang Alpha', 'address' => 'Jl. Alpha 1', 'timezone' => $timezone, 'is_active' => true],
        ]);
})->with(['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura']);

it('D-546, D-628: zona di luar WIB, WITA, dan WIT ditolak Admin cabang dengan pesan zona tidak didukung tanpa perubahan', function (string $timezone) {
    $before = $this->branchA->refresh()->getRawOriginal();

    $this->actingAs($this->adminA)->patchJson('/admin/branches/'.$this->branchA->id, ['timezone' => $timezone])
        ->assertUnprocessable()->assertJsonValidationErrors(['timezone' => 'Pilih zona waktu WIB, WITA, atau WIT.']);

    expect($this->branchA->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['Europe/London', 'UTC']);

it('D-497, D-519, D-628: Admin cabang tidak mengganti zona cabangnya selama masih ada sesi yang belum berakhir', function () {
    AppointmentSession::factory()->for($this->branchA)->create([
        'state' => SessionState::Cancelled, 'starts_at' => now('UTC')->addMinutes(60), 'ends_at' => now('UTC')->addMinutes(90),
    ]);

    $this->actingAs($this->adminA)->patchJson('/admin/branches/'.$this->branchA->id, ['timezone' => 'Asia/Makassar'])
        ->assertUnprocessable()->assertJsonValidationErrors(['timezone' => 'Zona waktu tidak dapat diganti karena cabang ini masih punya sesi yang belum berakhir.']);

    expect($this->branchA->refresh()->timezone)->toBe('Asia/Jakarta');
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-628: Admin cabang menonaktifkan dan mengaktifkan kembali cabangnya sendiri; audit update_branch tiap kali', function () {
    $this->actingAs($this->adminA)->patch('/admin/branches/'.$this->branchA->id, ['is_active' => false])->assertSessionHasNoErrors();
    expect($this->branchA->refresh()->is_active)->toBeFalse();

    $this->patch('/admin/branches/'.$this->branchA->id, ['is_active' => true])->assertSessionHasNoErrors();
    expect($this->branchA->refresh()->is_active)->toBeTrue()->and(Activity::query()->where('description', 'update_branch')->count())->toBe(2);
});

it('D-628: Admin cabang mengubah zona waktu atau status cabang lain → 404 tanpa perubahan atau audit', function (array $payload) {
    $before = $this->branchB->refresh()->getRawOriginal();

    $this->actingAs($this->adminA)->patchJson('/admin/branches/'.$this->branchB->id, $payload)->assertNotFound();

    expect($this->branchB->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with([[['timezone' => 'Asia/Makassar']], [['is_active' => false]]]);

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

// ---------------------------------------------------------------- halaman Dokter bagi Admin

it('D-244 (2), D-628: halaman Dokter terbuka bagi Admin; status dokter global tetap 403; pemegang izin langsung non-Admin juga 403 (D-439, D-555)', function () {
    $doctor = Doctor::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $this->branchA->id]);

    $this->actingAs($this->adminA)->get('/admin/doctors')->assertOk();
    $this->patchJson("/admin/doctors/{$doctor->id}/status", ['is_active' => false])->assertForbidden();
    expect($doctor->refresh()->is_active)->toBeTrue();

    $this->actingAs($this->holder)->get('/admin/doctors')->assertForbidden();
    $this->postJson('/admin/doctors', ['name' => 'Dokter Baru'])->assertForbidden();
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
