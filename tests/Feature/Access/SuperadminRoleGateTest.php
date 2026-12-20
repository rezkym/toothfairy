<?php

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Support\Audit\AuditLogViewerScope;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

/*
| Operasi khusus Superadmin mensyaratkan role `superadmin` DAN izinnya (D-439, D-577, D-578; domains/02-access-organization/spec.md §4.1 butir 3,
| §4.2, §4.4 butir 5). Akun tanpa role (atau berrole non-Superadmin) yang memegang izin kelola tidak lulus gerbang mana pun; Superadmin yang
| izinnya dicabut tetap ditolak; Admin cabang tetap tidak membuat cabang dan tidak mengubah status dokter global (membuat dokter dan akun asisten dalam lingkup cabangnya: D-628).
*/

/** Setiap route khusus Superadmin beserta izin yang dulu cukup untuk membukanya: [izin, metode, nama route, parameter]. */
dataset('srg-routes', [
    'cabang daftar' => ['branches.manage', 'get', 'admin.branches.index', []],
    'cabang buat' => ['branches.manage', 'post', 'admin.branches.store', []],
    'dokter daftar' => ['branches.manage', 'get', 'admin.doctors.index', []],
    'dokter buat' => ['branches.manage', 'post', 'admin.doctors.store', []],
    'pengguna daftar' => ['users.manage', 'get', 'admin.users.index', []],
    'pengguna buat' => ['users.manage', 'post', 'admin.users.store', []],
    'pengaturan lihat' => ['settings.manage', 'get', 'admin.settings.index', []],
    'masa simpan audit simpan' => ['settings.manage', 'patch', 'admin.settings.audit-retention.update', []],
    'kontak bantuan simpan' => ['settings.manage', 'patch', 'admin.settings.help-contact.update', []],
    'kuota semua cabang simpan' => ['settings.manage', 'patch', 'admin.settings.session-quotas.update-all', []],
    'kondisi gigi daftar' => ['settings.manage', 'get', 'admin.tooth-conditions.index', []],
    'kondisi gigi buat' => ['settings.manage', 'post', 'admin.tooth-conditions.store', []],
    'teks persetujuan daftar' => ['consent-texts.manage', 'get', 'admin.consent-texts.index', []],
    'teks persetujuan buat' => ['consent-texts.manage', 'post', 'admin.consent-texts.store', []],
    'WhatsApp lihat' => ['whatsapp.manage', 'get', 'admin.whatsapp.show', []],
    'WhatsApp sambung ulang nomor utama' => ['whatsapp.manage', 'post', 'admin.whatsapp.main.reset', []],
]);

dataset('srg-holder-roles', [null, 'patient', 'doctor']);

beforeEach(function () {
    Http::preventStrayRequests();
});

it('D-439, D-577: pemegang izin langsung tanpa role Superadmin ditolak 403 di semua route khusus Superadmin', function (string $permission, string $method, string $route, array $parameters, ?string $role) {
    $holder = User::factory()->withCurrentConsent()->create();
    if ($role !== null) {
        $holder->assignRole($role);
    }
    $holder->givePermissionTo($permission);

    $this->withoutVite()->actingAs($holder)->{$method}(route($route, $parameters))->assertForbidden();
    Http::assertNothingSent();
})->with('srg-routes', 'srg-holder-roles');

it('D-439, D-577: pemegang izin langsung ditolak 403 mengubah cabang, hubungan dokter-cabang, status dokter, dan status akun', function (?string $role) {
    $holder = User::factory()->withCurrentConsent()->create();
    if ($role !== null) {
        $holder->assignRole($role);
    }
    $holder->givePermissionTo(['branches.manage', 'users.manage']);
    $branch = Branch::factory()->create();
    $doctor = Doctor::factory()->create();
    $target = User::factory()->create()->assignRole('assistant');
    $this->actingAs($holder);

    $this->patchJson(route('admin.branches.update', $branch), ['name' => 'Cabang Baru'])->assertForbidden();
    $this->putJson(route('admin.doctors.branches.update', $doctor), ['branch_ids' => [$branch->id]])->assertForbidden();
    $this->patchJson(route('admin.doctors.status.update', $doctor), ['is_active' => false])->assertForbidden();
    $this->patchJson(route('admin.users.status.update', $target), ['account_status' => 'inactive'])->assertForbidden();
    $this->postJson(route('admin.users.password-reset.store', $target))->assertForbidden();
})->with('srg-holder-roles');

it('D-439, D-578: Superadmin yang izinnya dicabut tetap ditolak (tanpa pintasan role) di buat cabang, dokter, dan akun', function () {
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    Role::findByName('superadmin', 'web')->revokePermissionTo(['branches.manage', 'users.manage']);

    $this->actingAs($superadmin)->postJson(route('admin.branches.store'), ['name' => 'Cabang X'])->assertForbidden();
    $this->postJson(route('admin.doctors.store'))->assertForbidden();
    $this->postJson(route('admin.users.store'))->assertForbidden();
});

it('D-439, ACCESS-09, D-628: Admin cabang tetap tidak membuat cabang dan tidak mengubah status dokter global; membuat dokter dan akun asisten kini dalam lingkup cabangnya', function () {
    $branch = Branch::factory()->create();
    $admin = User::factory()->withCurrentConsent()->adminOf($branch)->create();
    $doctor = Doctor::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);

    $this->actingAs($admin)->postJson(route('admin.branches.store'), ['name' => 'Cabang X'])->assertForbidden();
    $this->patchJson(route('admin.doctors.status.update', $doctor), ['is_active' => false])->assertForbidden();
    // Sampai ke validasi karena Admin cabang boleh membuat dokter dan akun asisten dalam lingkup cabangnya [D-628].
    $this->postJson(route('admin.doctors.store'))->assertUnprocessable();
    $this->postJson(route('admin.users.store'))->assertUnprocessable();
    $this->putJson(route('admin.doctors.branches.update', $doctor), ['branch_ids' => [$branch->id]])->assertRedirect();
});

it('D-439, D-577, D-625: Admin cabang tetap tidak mengubah pengaturan lain dan tidak membuka kondisi gigi, teks persetujuan, dan nomor utama WhatsApp', function () {
    $admin = User::factory()->withCurrentConsent()->adminOf(Branch::factory()->create())->create();

    foreach (['admin.tooth-conditions.index', 'admin.consent-texts.index', 'admin.whatsapp.main.qr'] as $route) {
        $this->withoutVite()->actingAs($admin)->get(route($route))->assertForbidden();
    }
    $this->patchJson(route('admin.settings.audit-retention.update'), ['log_name' => 'auth', 'retention' => 2])->assertForbidden();
    $this->patchJson(route('admin.settings.help-contact.update'), ['help_contact_phone' => '0751123456'])->assertForbidden();
    $this->patchJson(route('admin.settings.session-quotas.update-all'), ['initial_capacity' => 6, 'max_capacity' => 12])->assertForbidden();
    $this->post(route('admin.whatsapp.main.reset'))->assertForbidden();
    Http::assertNothingSent();
});

it('D-439, D-577: Superadmin berizin tetap membuka route WhatsApp (service dihubungi)', function () {
    config(['services.whatsapp.url' => 'http://whatsapp.test:3001', 'services.whatsapp.secret' => 'f3a1c9d07b5e42a688d0e1f4a9c27b36510de8a47c93b2f6e0d18a5c4b7f9e21']);
    Http::fake(['*' => Http::response(['connection' => 'connected'])]);
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');

    $this->withoutVite()->actingAs($superadmin)->get(route('admin.whatsapp.show'))->assertOk();
});

it('D-439, D-578: Superadmin tanpa izin whatsapp.manage ditolak di route WhatsApp walau berrole superadmin', function () {
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    Role::findByName('superadmin', 'web')->revokePermissionTo('whatsapp.manage');

    $this->actingAs($superadmin)->get(route('admin.whatsapp.show'))->assertForbidden();
    $this->post(route('admin.whatsapp.main.reset'))->assertForbidden();
    Http::assertNothingSent();
});

it('D-439, spec 10 §2: akun tanpa role petugas yang memegang audit-log.view ditolak 403 di halaman audit', function (?string $role) {
    $holder = User::factory()->withCurrentConsent()->create();
    if ($role !== null) {
        $holder->assignRole($role);
    }
    $holder->givePermissionTo('audit-log.view');

    $this->withoutVite()->actingAs($holder)->get(route('admin.audit-log.index'))->assertForbidden();
})->with([null, 'patient']);

it('D-439, spec 10 §4.2: lingkup audit "all" hanya untuk Superadmin; akun tanpa role gagal-tertutup sebagai lapis kedua', function () {
    $holder = User::factory()->create();
    $holder->givePermissionTo('audit-log.view');
    $superadmin = User::factory()->create()->assignRole('superadmin');

    expect(AuditLogViewerScope::for($superadmin)->isAll())->toBeTrue()
        ->and(AuditLogViewerScope::for($holder)->isAll())->toBeFalse()
        ->and(AuditLogViewerScope::for($holder)->allowedLogNames())->toBe([])
        ->and(AuditLogViewerScope::for($holder)->canViewMedicalLogs())->toBeFalse();
});
