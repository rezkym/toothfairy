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
    return collect($page->toArray()['props']['users']['data'])->pluck('id')->all();
}

it('ACCESS-08, D-213, D-289: cari berdasarkan potongan nama tanpa membedakan huruf besar kecil', function () {
    $sari = ulUser('Sari Anisa', '6281211110001');
    ulUser('Budi Santoso', '6281211110002');

    $this->actingAs($this->admin)->get('/admin/users?q=sARI')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/users')->where('users.data.0.id', $sari->id)->has('users.data', 1)
            ->where('filters', ['q' => 'sARI', 'role' => null]));
});

it('ACCESS-08, D-213, D-289: cari berdasarkan nomor HP format lokal, internasional, atau potongan', function (string $search) {
    $match = ulUser('Pencocok', '6281234567890');
    ulUser('Bukan Cocok', '6285999999999');

    $this->actingAs($this->admin)->get('/admin/users?'.http_build_query(['q' => $search]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('users.data', 1)->where('users.data.0.id', $match->id));
})->with(['0812 3456', '+62 812-3456', '62812345', '812345', '1234567890']);

it('D-213, D-289: kata kunci campuran huruf dan angka hanya mencari nama, bukan nomor', function () {
    ulUser('Nomor Biasa', '6281234567890');
    $named = ulUser('Agus 0812', '6285111111111');

    $this->actingAs($this->admin)->get('/admin/users?q='.urlencode('Agus 0812'))
        ->assertInertia(fn (Assert $page) => $page->has('users.data', 1)->where('users.data.0.id', $named->id));
});

it('D-213, D-289: karakter wildcard LIKE pada kata kunci dicari apa adanya', function (string $search) {
    ulUser('Sari Anisa', '6281211110001');

    $this->actingAs($this->admin)->get('/admin/users?'.http_build_query(['q' => $search]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('users.data', 0));
})->with(['%', '_', 'S_ri', '%Sari']);

it('ACCESS-08, D-213, D-289: filter role menampilkan semua akun yang memiliki role itu, termasuk yang multi-role', function () {
    $doctor = ulUser('Dokter Satu', '6281211110001', ['doctor']);
    $both = ulUser('Dokter Sekaligus Admin', '6281211110002', ['doctor', 'admin']);
    ulUser('Pasien Biasa', '6281211110003');

    $this->actingAs($this->admin)->get('/admin/users?role=doctor')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('users.data', 2)->where('users.data.0.id', $doctor->id)
            ->where('users.data.1.id', $both->id)->where('filters', ['q' => null, 'role' => 'doctor']));
});

it('ACCESS-08, D-213, D-289: cari dan filter role digabung', function () {
    ulUser('Sari Dokter', '6281211110001', ['doctor']);
    $match = ulUser('Sari Admin', '6281211110002', ['admin']);

    $this->actingAs($this->admin)->get('/admin/users?q=Sari&role=admin')
        ->assertInertia(fn (Assert $page) => $page->has('users.data', 1)->where('users.data.0.id', $match->id));
});

it('D-213, D-289: tanpa cari dan filter semua akun tampil urut ID dengan filters kosong', function () {
    $one = ulUser('Satu', '6281211110001');

    $this->actingAs($this->admin)->get('/admin/users')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('users.data.0.id', $this->admin->id)->where('users.data.1.id', $one->id)
            ->where('filters', ['q' => null, 'role' => null]));
});

it('D-213, D-49: parameter cari, role, dan halaman yang tidak valid ditolak 422', function (array $query, string $errorKey) {
    $this->actingAs($this->admin)->getJson('/admin/users?'.http_build_query($query))
        ->assertUnprocessable()->assertJsonValidationErrors($errorKey);
})->with([
    'role tidak dikenal' => [['role' => 'hacker'], 'role'],
    'role larik' => [['role' => ['doctor']], 'role'],
    'cari terlalu panjang' => [['q' => str_repeat('a', 101)], 'q'],
    'cari larik' => [['q' => ['a']], 'q'],
    'halaman nol' => [['page' => 0], 'page'],
    'halaman bukan angka' => [['page' => 'dua'], 'page'],
]);

it('ACCESS-08, D-213, D-289: tanpa kecocokan daftar kosong dan meta total nol', function () {
    $this->actingAs($this->admin)->get('/admin/users?q=tidakadayangcocok')
        ->assertInertia(fn (Assert $page) => $page->has('users.data', 0)->where('users.meta.current_page', 1)->where('users.meta.last_page', 1)
            ->where('users.meta.per_page', 10)->where('users.meta.total', 0)->where('users.meta.from', null)->where('users.meta.to', null)
            ->missing('pagination')->missing('links'));
});

it('ACCESS-08, D-213, D-286, D-289: paginasi 10 per halaman urut ID dengan filter terbawa; props users berbentuk {data, meta, links}', function () {
    User::factory()->count(14)->create(); // total 15 bersama Superadmin
    $ids = User::query()->orderBy('id')->pluck('id')->all();

    $this->actingAs($this->admin)->get('/admin/users')
        ->assertInertia(fn (Assert $page) => $page->has('users.data', 10)->where('users.data.0.id', $ids[0])->where('users.data.9.id', $ids[9])
            ->where('users.meta.current_page', 1)->where('users.meta.last_page', 2)->where('users.meta.per_page', 10)->where('users.meta.total', 15)
            ->where('users.meta.from', 1)->where('users.meta.to', 10)->has('users.links')->where('users.links.prev', null)
            ->where('users.links.next', fn (string $url) => str_contains($url, 'page=2')));
    $this->get('/admin/users?page=2')
        ->assertInertia(fn (Assert $page) => $page->has('users.data', 5)->where('users.data.0.id', $ids[10])->where('users.data.4.id', $ids[14])
            ->where('users.meta.current_page', 2)->where('users.meta.last_page', 2)->where('users.meta.per_page', 10)->where('users.meta.total', 15)
            ->where('users.meta.from', 11)->where('users.meta.to', 15));
});

it('D-286: per_page pilihan dipakai; di luar pilihan jatuh ke 10 tanpa galat; bukan bilangan bulat ditolak validasi', function () {
    User::factory()->count(29)->create(); // total 30 bersama Superadmin

    $this->actingAs($this->admin)->get('/admin/users?per_page=25')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('users.data', 25)->where('users.meta.per_page', 25)->where('users.meta.last_page', 2)->where('users.meta.total', 30));
    $this->get('/admin/users?per_page=50')->assertInertia(fn (Assert $page) => $page->has('users.data', 30)->where('users.meta.per_page', 50)->where('users.meta.last_page', 1));
    foreach ([3, 51, 0, -1, 99999] as $outside) {
        $this->get('/admin/users?per_page='.$outside)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('users.data', 10)->where('users.meta.per_page', 10)->where('users.meta.total', 30), "per_page={$outside}");
    }
    $this->get('/admin/users?per_page=25&page=2')->assertInertia(fn (Assert $page) => $page
        ->where('users.links.prev', fn (string $url) => str_contains($url, 'per_page=25')));
    foreach (['abc', '10.5'] as $invalid) {
        $this->from('/admin/users')->get('/admin/users?per_page='.$invalid)->assertRedirect('/admin/users')->assertSessionHasErrors('per_page');
    }
});

it('ACCESS-08, D-213: opsi role dan opsi izin untuk sheet persis domains/02-access-organization/spec.md §6.2 dan §6.3', function () {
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

it('ACCESS-08, D-213, D-289: tiap baris memuat izin langsung urut abjad dan flag kewenangan per baris', function () {
    $user = ulUser('Admin Berizin', '6281211110001', ['admin']);
    $user->givePermissionTo(['reports.view', 'audit-log.view']);

    $this->actingAs($this->admin)->get('/admin/users?role=admin')->assertInertia(fn (Assert $page) => $page
        ->where('users.data.0.permissions', ['audit-log.view', 'reports.view'])
        ->where('users.data.0.can_update_access', true)->where('users.data.0.can_update_status', true)->where('users.data.0.can_reset_password', true));
    $this->get('/admin/users?role=superadmin')->assertInertia(fn (Assert $page) => $page
        ->where('users.data.0.id', $this->admin->id)->where('users.data.0.can_update_access', false)->where('users.data.0.can_update_status', false)
        ->where('users.data.0.can_reset_password', false));
});

it('D-213, D-220 (1), D-244 (P4), D-289: pemegang users.manage non-Admin melihat daftar; flag ubah role selalu false, nonaktif dan reset hanya untuk akun non-Superadmin', function () {
    $patient = ulUser('Pasien Uji', '6281211110009');
    // D-244 (3): Admin tanpa cabang ditolak gerbang; pemegang izin langsung non-Admin (tanpa role) tetap global.
    $actor = User::factory()->withCurrentConsent()->create();
    $actor->givePermissionTo('users.manage');

    $this->actingAs($actor)->get('/admin/users')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('users.data.0.id', $this->admin->id)
        ->where('users.data.0.can_update_access', false)->where('users.data.0.can_update_status', false)->where('users.data.0.can_reset_password', false)
        ->where('users.data.1.id', $patient->id)
        ->where('users.data.1.can_update_access', false)->where('users.data.1.can_update_status', true)->where('users.data.1.can_reset_password', true)
        ->where('users.data.2.id', $actor->id)
        ->where('users.data.2.can_update_access', false)->where('users.data.2.can_update_status', false)->where('users.data.2.can_reset_password', false));
});

it('ACCESS-08, D-213: cari dan filter tetap memerlukan users.manage', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole('patient');

    $this->actingAs($user)->get('/admin/users?q=a&role=doctor')->assertForbidden();
});
