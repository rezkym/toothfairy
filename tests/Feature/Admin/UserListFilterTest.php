<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = User::factory()->withCurrentConsent()->create(['name' => 'Zeta Superadmin', 'phone' => '6280000000001']);
    $this->admin->assignRole('superadmin');
});

function ulUser(string $name, string $phone, array $roles = ['patient']): User
{
    $user = User::factory()->create(['name' => $name, 'phone' => $phone]);
    $user->assignRole($roles);

    return $user;
}

function ulIds(Assert $page): array
{
    return collect($page->toArray()['props']['users'])->pluck('id')->all();
}

it('ACCESS-08, D-213: cari berdasarkan potongan nama tanpa membedakan huruf besar kecil', function () {
    $sari = ulUser('Sari Anisa', '6281211110001');
    ulUser('Budi Santoso', '6281211110002');

    $this->actingAs($this->admin)->get('/admin/users?search=sARI')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/users')->where('users.0.id', $sari->id)->has('users', 1)
            ->where('filters', ['search' => 'sARI', 'role' => null]));
});

it('ACCESS-08, D-213: cari berdasarkan nomor HP format lokal, internasional, atau potongan', function (string $search) {
    $match = ulUser('Pencocok', '6281234567890');
    ulUser('Bukan Cocok', '6285999999999');

    $this->actingAs($this->admin)->get('/admin/users?'.http_build_query(['search' => $search]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('users', 1)->where('users.0.id', $match->id));
})->with(['0812 3456', '+62 812-3456', '62812345', '812345', '1234567890']);

it('D-213: kata kunci campuran huruf dan angka hanya mencari nama, bukan nomor', function () {
    ulUser('Nomor Biasa', '6281234567890');
    $named = ulUser('Agus 0812', '6285111111111');

    $this->actingAs($this->admin)->get('/admin/users?search='.urlencode('Agus 0812'))
        ->assertInertia(fn (Assert $page) => $page->has('users', 1)->where('users.0.id', $named->id));
});

it('D-213: karakter wildcard LIKE pada kata kunci dicari apa adanya', function (string $search) {
    ulUser('Sari Anisa', '6281211110001');

    $this->actingAs($this->admin)->get('/admin/users?'.http_build_query(['search' => $search]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('users', 0));
})->with(['%', '_', 'S_ri', '%Sari']);

it('ACCESS-08, D-213: filter role menampilkan semua akun yang memiliki role itu, termasuk yang multi-role', function () {
    $doctor = ulUser('Dokter Satu', '6281211110001', ['doctor']);
    $both = ulUser('Dokter Sekaligus Admin', '6281211110002', ['doctor', 'admin']);
    ulUser('Pasien Biasa', '6281211110003');

    $this->actingAs($this->admin)->get('/admin/users?role=doctor')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('users', 2)->where('users.0.id', $doctor->id)
            ->where('users.1.id', $both->id)->where('filters', ['search' => null, 'role' => 'doctor']));
});

it('ACCESS-08, D-213: cari dan filter role digabung', function () {
    ulUser('Sari Dokter', '6281211110001', ['doctor']);
    $match = ulUser('Sari Admin', '6281211110002', ['admin']);

    $this->actingAs($this->admin)->get('/admin/users?search=Sari&role=admin')
        ->assertInertia(fn (Assert $page) => $page->has('users', 1)->where('users.0.id', $match->id));
});

it('D-213: tanpa cari dan filter semua akun tampil urut ID dengan filters kosong', function () {
    $one = ulUser('Satu', '6281211110001');

    $this->actingAs($this->admin)->get('/admin/users')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('users.0.id', $this->admin->id)->where('users.1.id', $one->id)
            ->where('filters', ['search' => null, 'role' => null]));
});

it('D-213, D-49: parameter cari, role, dan halaman yang tidak valid ditolak 422', function (array $query, string $errorKey) {
    $this->actingAs($this->admin)->getJson('/admin/users?'.http_build_query($query))
        ->assertUnprocessable()->assertJsonValidationErrors($errorKey);
})->with([
    'role tidak dikenal' => [['role' => 'hacker'], 'role'],
    'role larik' => [['role' => ['doctor']], 'role'],
    'cari terlalu panjang' => [['search' => str_repeat('a', 101)], 'search'],
    'cari larik' => [['search' => ['a']], 'search'],
    'halaman nol' => [['page' => 0], 'page'],
    'halaman bukan angka' => [['page' => 'dua'], 'page'],
]);

it('ACCESS-08, D-213: tanpa kecocokan daftar kosong dan pagination total nol', function () {
    $this->actingAs($this->admin)->get('/admin/users?search=tidakadayangcocok')
        ->assertInertia(fn (Assert $page) => $page->has('users', 0)->where('pagination', [
            'current_page' => 1, 'last_page' => 1, 'per_page' => 20, 'total' => 0, 'from' => null, 'to' => null,
        ]));
});

it('ACCESS-08, D-213: paginasi 20 per halaman urut ID dengan filter terbawa', function () {
    User::factory()->count(24)->create(); // total 25 bersama Superadmin
    $ids = User::query()->orderBy('id')->pluck('id')->all();

    $this->actingAs($this->admin)->get('/admin/users')
        ->assertInertia(fn (Assert $page) => $page->has('users', 20)->where('users.0.id', $ids[0])->where('users.19.id', $ids[19])
            ->where('pagination', ['current_page' => 1, 'last_page' => 2, 'per_page' => 20, 'total' => 25, 'from' => 1, 'to' => 20]));
    $this->get('/admin/users?page=2')
        ->assertInertia(fn (Assert $page) => $page->has('users', 5)->where('users.0.id', $ids[20])->where('users.4.id', $ids[24])
            ->where('pagination', ['current_page' => 2, 'last_page' => 2, 'per_page' => 20, 'total' => 25, 'from' => 21, 'to' => 25]));
});

it('ACCESS-08, D-213: opsi role dan opsi izin untuk sheet persis glossary', function () {
    $this->actingAs($this->admin)->get('/admin/users')->assertInertia(fn (Assert $page) => $page
        ->where('role_options', [
            ['name' => 'patient', 'label' => 'Pasien', 'assignable' => false],
            ['name' => 'assistant', 'label' => 'Asisten', 'assignable' => true],
            ['name' => 'doctor', 'label' => 'Dokter', 'assignable' => false],
            ['name' => 'admin', 'label' => 'Admin', 'assignable' => true],
            ['name' => 'superadmin', 'label' => 'Superadmin', 'assignable' => true],
        ])
        ->where('permission_options', [
            ['name' => 'appointments.manage', 'label' => 'Mengelola pendaftaran pasien'],
            ['name' => 'patients.manage', 'label' => 'Mengelola data pasien'],
            ['name' => 'patients.move-account', 'label' => 'Memindahkan pasien ke akun lain'],
            ['name' => 'schedules.manage', 'label' => 'Mengelola jadwal dan sesi'],
            ['name' => 'queue.manage', 'label' => 'Mengelola antrean'],
            ['name' => 'reports.view', 'label' => 'Melihat laporan'],
            ['name' => 'reports.export', 'label' => 'Mengekspor laporan'],
            ['name' => 'users.manage', 'label' => 'Mengelola pengguna'],
            ['name' => 'branches.manage', 'label' => 'Mengelola cabang dan dokter'],
            ['name' => 'settings.manage', 'label' => 'Mengelola pengaturan sistem'],
            ['name' => 'consent-texts.manage', 'label' => 'Mengelola teks persetujuan'],
            ['name' => 'audit-log.view', 'label' => 'Melihat log audit'],
            ['name' => 'whatsapp.manage', 'label' => 'Mengelola koneksi WhatsApp'],
        ]));
});

it('ACCESS-08, D-213: tiap baris memuat izin langsung urut abjad dan flag kewenangan per baris', function () {
    $user = ulUser('Admin Berizin', '6281211110001', ['admin']);
    $user->givePermissionTo(['reports.view', 'audit-log.view']);

    $this->actingAs($this->admin)->get('/admin/users?role=admin')->assertInertia(fn (Assert $page) => $page
        ->where('users.0.permissions', ['audit-log.view', 'reports.view'])
        ->where('users.0.can_update_access', true)->where('users.0.can_update_status', true)->where('users.0.can_reset_password', true));
    $this->get('/admin/users?role=superadmin')->assertInertia(fn (Assert $page) => $page
        ->where('users.0.id', $this->admin->id)->where('users.0.can_update_access', false)->where('users.0.can_update_status', false)
        ->where('users.0.can_reset_password', false));
});

it('D-213, D-220 (1), D-244 (P4): pemegang users.manage non-Admin melihat daftar; flag ubah role selalu false, nonaktif dan reset hanya untuk akun non-Superadmin', function () {
    $patient = ulUser('Pasien Uji', '6281211110009');
    // D-244 (3): Admin tanpa cabang ditolak gerbang; pemegang izin langsung non-Admin (tanpa role) tetap global.
    $actor = User::factory()->withCurrentConsent()->create();
    $actor->givePermissionTo('users.manage');

    $this->actingAs($actor)->get('/admin/users')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('users.0.id', $this->admin->id)
        ->where('users.0.can_update_access', false)->where('users.0.can_update_status', false)->where('users.0.can_reset_password', false)
        ->where('users.1.id', $patient->id)
        ->where('users.1.can_update_access', false)->where('users.1.can_update_status', true)->where('users.1.can_reset_password', true)
        ->where('users.2.id', $actor->id)
        ->where('users.2.can_update_access', false)->where('users.2.can_update_status', false)->where('users.2.can_reset_password', false));
});

it('ACCESS-08, D-213: cari dan filter tetap memerlukan users.manage', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole('patient');

    $this->actingAs($user)->get('/admin/users?search=a&role=doctor')->assertForbidden();
});
