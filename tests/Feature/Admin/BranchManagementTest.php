<?php

use App\Actions\Admin\CreateBranch;
use App\Actions\Admin\UpdateBranch;
use App\Enums\AssignmentStatus;
use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\Consent;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\MultipleRecordsFoundException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->admin = User::factory()->withCurrentConsent()->create();
    $this->admin->assignRole('superadmin');
});

it('SCHED-01, D-76: daftar kosong memakai kontrak halaman admin cabang', function () {
    $this->actingAs($this->admin)->get('/admin/branches')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/branches')->where('branches.data', []));

    expect(route('admin.branches.index', absolute: false))->toBe('/admin/branches')
        ->and(route('admin.branches.store', absolute: false))->toBe('/admin/branches')
        ->and(route('admin.branches.update', 123, absolute: false))->toBe('/admin/branches/123');
});

it('SCHED-01, D-76: daftar memuat seluruh cabang urut ID dan whitelist Resource', function () {
    $clinic = Clinic::factory()->create();
    $first = Branch::factory()->for($clinic)->create(['name' => 'Z Cabang', 'address' => null, 'is_active' => false]);
    $second = Branch::factory()->for($clinic)->create(['name' => 'A Cabang', 'timezone' => 'Asia/Makassar']);

    $this->actingAs($this->admin)->get('/admin/branches')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/branches')->where('branches.data', [
            ['id' => $first->id, 'name' => 'Z Cabang', 'address' => null, 'timezone' => 'Asia/Jakarta', 'is_active' => false, 'contact_phone' => null, 'can_manage_opening_hours' => true],
            ['id' => $second->id, 'name' => 'A Cabang', 'address' => $second->address, 'timezone' => 'Asia/Makassar', 'is_active' => true, 'contact_phone' => null, 'can_manage_opening_hours' => true],
        ])->missing('branches.data.0.clinic_id')->missing('branches.data.0.created_at')->missing('branches.data.0.doctors'));
});

it('ACCESS-08, SCHED-01, D-76: superadmin menambah cabang dengan default dari skema dan toast bernama cabang', function () {
    $clinic = Clinic::factory()->create();
    $this->actingAs($this->admin)->post('/admin/branches', ['name' => 'Cabang Baru'])
        ->assertSessionHasNoErrors()->assertRedirect('/admin/branches');

    $branch = Branch::query()->sole();
    expect($branch->name)->toBe('Cabang Baru')->and($branch->clinic_id)->toBe($clinic->id)
        ->and($branch->address)->toBeNull()->and($branch->timezone)->toBe('Asia/Jakarta')
        ->and($branch->is_active)->toBeTrue();

    $this->get('/admin/branches')->assertInertia(fn (Assert $page) => $page
        ->component('admin/branches')->hasFlash('toast', [
            'type' => 'success', 'message' => 'Cabang Cabang Baru berhasil ditambahkan.',
        ]));
});

it('SCHED-01, OPS-07, D-76, D-497: tambah menerima batas nama 150, tiga zona Indonesia dan status nonaktif', function (string $timezone) {
    $clinic = Clinic::factory()->create();
    $this->actingAs($this->admin)->post('/admin/branches', [
        'name' => str_repeat('a', 150), 'address' => 'Alamat fiktif', 'timezone' => $timezone, 'is_active' => false,
        'clinic_id' => $clinic->id + 100, 'id' => 999999, 'created_at' => '2000-01-01 00:00:00',
    ])->assertSessionHasNoErrors()->assertRedirect('/admin/branches');

    $branch = Branch::query()->sole();
    expect($branch->name)->toBe(str_repeat('a', 150))->and($branch->address)->toBe('Alamat fiktif')
        ->and($branch->timezone)->toBe($timezone)->and($branch->is_active)->toBeFalse()
        ->and($branch->clinic_id)->toBe($clinic->id)->and($branch->id)->not->toBe(999999)
        ->and($branch->created_at->year)->not->toBe(2000);
})->with(['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura']);

it('D-497: tambah menolak zona IANA di luar tiga zona Indonesia', function (string $timezone) {
    Clinic::factory()->create();

    $this->actingAs($this->admin)->post('/admin/branches', ['name' => 'Cabang Baru', 'timezone' => $timezone])
        ->assertSessionHasErrors(['timezone' => 'Pilih zona waktu WIB, WITA, atau WIT.']);

    expect(Branch::query()->exists())->toBeFalse();
})->with(['Europe/London', 'UTC']);

it('D-608: ubah menolak zona di luar tiga pilihan termasuk nilai lama', function (string $stored, string $submitted) {
    $branch = Branch::factory()->create(['timezone' => $stored]);

    $this->actingAs($this->admin)->patch('/admin/branches/'.$branch->id, ['timezone' => $submitted])
        ->assertSessionHasErrors(['timezone' => 'Pilih zona waktu WIB, WITA, atau WIT.']);

    expect($branch->refresh()->timezone)->toBe($stored);
})->with([['Asia/Jakarta', 'UTC'], ['Europe/London', 'Europe/London']]);

it('D-497, D-519, D-607: sesi yang belum berakhir menolak perubahan zona tanpa audit', function (SessionState $state, int $startMinutes) {
    $branch = Branch::factory()->create();
    AppointmentSession::factory()->for($branch)->create([
        'state' => $state,
        'starts_at' => now('UTC')->addMinutes($startMinutes),
        'ends_at' => now('UTC')->addMinutes($startMinutes + 30),
    ]);

    $this->actingAs($this->admin)->patch('/admin/branches/'.$branch->id, ['timezone' => 'Asia/Makassar'])
        ->assertSessionHasErrors(['timezone' => 'Zona waktu tidak dapat diganti karena cabang ini masih punya sesi yang belum berakhir.']);

    expect($branch->refresh()->timezone)->toBe('Asia/Jakarta')
        ->and(Activity::query()->where('description', 'update_branch')->exists())->toBeFalse();
})->with([
    'dibuka' => [SessionState::Open, 60],
    'ditutup' => [SessionState::Closed, 60],
    'dibatalkan' => [SessionState::Cancelled, 60],
    'sedang berlangsung' => [SessionState::Open, -15],
]);

it('D-607: sesi yang berakhir tepat sekarang dan sesi mendatang cabang lain tidak mengunci zona', function () {
    $this->freezeSecond();
    $branch = Branch::factory()->create();
    $other = Branch::factory()->for($branch->clinic)->create();
    AppointmentSession::factory()->for($branch)->create([
        'starts_at' => now('UTC')->subMinutes(30), 'ends_at' => now('UTC'),
    ]);
    AppointmentSession::factory()->for($other)->create();

    $this->actingAs($this->admin)->patch('/admin/branches/'.$branch->id, ['timezone' => 'Asia/Makassar'])
        ->assertSessionHasNoErrors();

    expect($branch->refresh()->timezone)->toBe('Asia/Makassar')
        ->and(Activity::query()->where('description', 'update_branch')->sole()->subject_id)->toBe($branch->id);
});

it('D-607: nama dapat diubah sambil mengirim zona yang sama saat ada sesi mendatang', function () {
    $branch = Branch::factory()->create();
    AppointmentSession::factory()->for($branch)->create();

    $this->actingAs($this->admin)->patch('/admin/branches/'.$branch->id, [
        'name' => 'Cabang Timur', 'timezone' => $branch->timezone,
    ])->assertSessionHasNoErrors();

    expect($branch->refresh()->name)->toBe('Cabang Timur')->and($branch->timezone)->toBe('Asia/Jakarta');
});

it('ACCESS-08, OPS-07, D-76: superadmin mengubah hanya cabang target dan empat field yang diizinkan', function () {
    $branch = Branch::factory()->create();
    $other = Branch::factory()->for($branch->clinic)->create();
    $before = $branch->refresh()->getRawOriginal();
    $otherBefore = $other->refresh()->getRawOriginal();

    $this->actingAs($this->admin)->patch('/admin/branches/'.$branch->id, [
        'name' => 'Cabang Diperbarui', 'address' => 'Alamat baru', 'timezone' => 'Asia/Jayapura', 'is_active' => false,
        'clinic_id' => $branch->clinic_id + 100, 'id' => $other->id, 'created_at' => '2000-01-01 00:00:00',
    ])->assertSessionHasNoErrors()->assertRedirect('/admin/branches');

    $branch->refresh();
    expect($branch->name)->toBe('Cabang Diperbarui')->and($branch->address)->toBe('Alamat baru')
        ->and($branch->timezone)->toBe('Asia/Jayapura')->and($branch->is_active)->toBeFalse()
        ->and(collect($branch->getRawOriginal())->except(['name', 'address', 'timezone', 'is_active', 'updated_at'])->all())
        ->toBe(collect($before)->except(['name', 'address', 'timezone', 'is_active', 'updated_at'])->all())
        ->and($other->refresh()->getRawOriginal())->toBe($otherBefore);

    $this->get('/admin/branches')->assertInertia(fn (Assert $page) => $page
        ->component('admin/branches')->hasFlash('toast', [
            'type' => 'success', 'message' => 'Cabang Cabang Diperbarui berhasil diperbarui.',
        ]));
});

it('OPS-07, D-76: PATCH parsial mempertahankan field absen dan bisa mengaktifkan kembali cabang', function () {
    $branch = Branch::factory()->create(['timezone' => 'Asia/Makassar', 'is_active' => false]);
    $name = $branch->name;
    $this->actingAs($this->admin)->patch('/admin/branches/'.$branch->id, ['address' => null])
        ->assertSessionHasNoErrors()->assertRedirect('/admin/branches');
    expect($branch->refresh()->address)->toBeNull()->and($branch->name)->toBe($name)
        ->and($branch->timezone)->toBe('Asia/Makassar')->and($branch->is_active)->toBeFalse();

    $this->patch('/admin/branches/'.$branch->id, ['is_active' => true])
        ->assertSessionHasNoErrors()->assertRedirect('/admin/branches');
    expect($branch->refresh()->is_active)->toBeTrue()->and(Branch::query()->count())->toBe(1);
});

dataset('input cabang invalid', [
    'nama kosong' => ['name', ''], 'nama null' => ['name', null],
    'nama bukan teks' => ['name', []], 'nama panjang' => ['name', str_repeat('a', 151)],
    'alamat bukan teks' => ['address', []],
    'zona null' => ['timezone', null], 'zona kosong' => ['timezone', ''],
    'zona bukan teks' => ['timezone', []], 'zona asing' => ['timezone', 'Asia/Padang'],
    'offset bukan IANA' => ['timezone', '+07:00'], 'zona panjang' => ['timezone', str_repeat('a', 65)],
    'status null' => ['is_active', null], 'status kosong' => ['is_active', ''],
    'status bukan boolean' => ['is_active', 'active'], 'status angka lain' => ['is_active', 2],
]);

it('SCHED-01, D-76: tambah menolak input invalid tanpa menyimpan cabang', function (string $field, mixed $value) {
    Clinic::factory()->create();
    $this->actingAs($this->admin)->postJson('/admin/branches', ['name' => 'Cabang Baru', $field => $value])
        ->assertUnprocessable()->assertJsonValidationErrors($field);
    expect(Branch::query()->count())->toBe(0);
})->with('input cabang invalid');

it('OPS-07, D-76: ubah menolak input invalid tanpa mengubah cabang', function (string $field, mixed $value) {
    $branch = Branch::factory()->create();
    $before = $branch->refresh()->getRawOriginal();
    $this->actingAs($this->admin)->patchJson('/admin/branches/'.$branch->id, [$field => $value])
        ->assertUnprocessable()->assertJsonValidationErrors($field);
    expect($branch->refresh()->getRawOriginal())->toBe($before);
})->with('input cabang invalid');

it('SCHED-01, D-76: nama wajib dan galat form memakai key field berbahasa Indonesia', function () {
    Clinic::factory()->create();
    $this->actingAs($this->admin)->from('/admin/branches')->post('/admin/branches', [])
        ->assertRedirect('/admin/branches')->assertSessionHasErrors(['name' => 'Nama cabang wajib diisi.']);

    $this->postJson('/admin/branches', ['name' => 'Cabang Baru', 'timezone' => 'Asia/Padang'])
        ->assertUnprocessable()->assertJsonValidationErrors(['timezone' => 'Zona waktu harus berupa zona waktu yang valid.']);
});

it('ACCESS-08, D-76: tamu diarahkan login pada setiap endpoint cabang', function () {
    $branch = Branch::factory()->create();
    $this->get('/admin/branches')->assertRedirect(route('login'));
    $this->post('/admin/branches', ['name' => 'Cabang Baru'])->assertRedirect(route('login'));
    $this->patch('/admin/branches/'.$branch->id, ['name' => 'Cabang Baru'])->assertRedirect(route('login'));
});

it('ACCESS-08, D-76: role bawaan selain superadmin ditolak tanpa perubahan', function (string $role) {
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole($role);
    $branch = Branch::factory()->create();
    if ($role === 'assistant') {
        DoctorAssistantAssignment::factory()->create([
            'doctor_id' => Doctor::factory()->for($this->admin), 'branch_id' => $branch->id,
            'assistant_user_id' => $user->id, 'status' => AssignmentStatus::Active, 'configured_at' => now(),
        ]);
    }
    $before = $branch->refresh()->getRawOriginal();
    $this->actingAs($user)->get('/admin/branches')->assertForbidden();
    $this->post('/admin/branches', [])->assertForbidden();
    $this->patch('/admin/branches/'.$branch->id, ['name' => null])->assertForbidden();
    expect($branch->refresh()->getRawOriginal())->toBe($before)->and(Branch::query()->count())->toBe(1);
})->with(['patient', 'assistant', 'doctor', 'admin']);

it('ACCESS-09, D-76, D-244 (P4), D-439, D-555: pemegang permission eksplisit non-Admin tidak dapat mengelola cabang (403)', function () {
    // D-244 (3): Admin tanpa cabang ditolak gerbang; D-439: izin langsung tanpa role Superadmin/Admin tidak membuka pengelolaan cabang.
    Clinic::factory()->create();
    $user = User::factory()->withCurrentConsent()->create();
    $user->givePermissionTo('branches.manage');
    $branch = Branch::factory()->create(['name' => 'Cabang Awal']);
    $this->actingAs($user)->get('/admin/branches')->assertForbidden();
    $this->post('/admin/branches', ['name' => 'Cabang Admin'])->assertForbidden();
    $this->patch('/admin/branches/'.$branch->id, ['name' => 'Cabang Admin Baru'])->assertForbidden();
    expect($branch->refresh()->name)->toBe('Cabang Awal')->and(Branch::query()->count())->toBe(1);
    $this->assertDatabaseMissing('branches', ['name' => 'Cabang Admin']);
    $this->assertDatabaseMissing('branches', ['name' => 'Cabang Admin Baru']);
});

it('ACCESS-08, D-76: superadmin tanpa permission tidak mendapatkan bypass', function () {
    Role::findByName('superadmin')->revokePermissionTo('branches.manage');
    $branch = Branch::factory()->create();
    $this->actingAs($this->admin)->get('/admin/branches')->assertForbidden();
    $this->post('/admin/branches', ['name' => 'Ditolak'])->assertForbidden();
    $this->patch('/admin/branches/'.$branch->id, ['name' => 'Ditolak'])->assertForbidden();
});

it('AUTH-07, AUTH-15, D-76: gerbang password dan persetujuan melindungi admin cabang', function () {
    $branch = Branch::factory()->create();
    $this->admin->update(['must_change_password' => true]);
    $this->actingAs($this->admin)->get('/admin/branches')->assertRedirect(route('temporary-password.edit'));
    $this->post('/admin/branches', ['name' => 'Ditunda'])->assertRedirect(route('temporary-password.edit'));
    $this->patch('/admin/branches/'.$branch->id, ['name' => 'Ditunda'])->assertRedirect(route('temporary-password.edit'));
    $this->admin->update(['must_change_password' => false]);
    Consent::query()->where('user_id', $this->admin->id)->delete();
    $this->get('/admin/branches')->assertRedirect(route('consent.edit'));
    $this->post('/admin/branches', ['name' => 'Ditunda'])->assertRedirect(route('consent.edit'));
    $this->patch('/admin/branches/'.$branch->id, ['name' => 'Ditunda'])->assertRedirect(route('consent.edit'));
    expect($branch->refresh()->name)->not->toBe('Ditunda')->and(Branch::query()->count())->toBe(1);
});

it('SCHED-01, D-76: Action tidak memilih klinik saat organisasi kosong atau lebih dari satu', function (int $clinicCount, string $exception) {
    Clinic::factory()->count($clinicCount)->create();
    expect(fn () => app(CreateBranch::class)->handle(['name' => 'Tidak tersimpan'], $this->admin))->toThrow($exception);
    expect(Branch::query()->count())->toBe(0);
})->with([[0, ModelNotFoundException::class], [2, MultipleRecordsFoundException::class]]);

it('SCHED-01, D-76: Action mempertahankan whitelist juga saat dipanggil langsung', function () {
    $clinic = Clinic::factory()->create();
    $branch = app(CreateBranch::class)->handle(['name' => 'Cabang Aman', 'clinic_id' => $clinic->id + 1, 'id' => 999999], $this->admin); // D-241: pelaku untuk audit
    expect($branch->clinic_id)->toBe($clinic->id)->and($branch->id)->not->toBe(999999);

    app(UpdateBranch::class)->handle($branch, ['address' => 'Alamat Baru', 'clinic_id' => $clinic->id + 1, 'id' => 999999], $this->admin);
    expect($branch->refresh()->clinic_id)->toBe($clinic->id)->and($branch->id)->not->toBe(999999)
        ->and($branch->address)->toBe('Alamat Baru');
});
