<?php

use App\Enums\AssignmentStatus;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\BranchSessionQuota;
use App\Models\Clinic;
use App\Models\Consent;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\SystemSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

/*
| Pengaturan sistem: kuota sesi per cabang (PK-29; D-623..D-626; domains/11-admin-settings/spec.md §4.B.1, backend.md §2.B, §5,
| ui.md §1.B). Menggantikan kuota default global (D-108): tiap cabang punya kuota awal dan batas maksimal; Superadmin semua cabang
| dan "Terapkan ke semua cabang", Admin cabang hanya cabangnya.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 03:00:00', 'UTC'));
    $clinic = Clinic::factory()->create();
    $this->branchA = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Alpha', 'timezone' => 'Asia/Makassar']);
    $this->branchB = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Beta']);
    $this->branchC = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Cakra']);
    $this->superadmin = User::factory()->withCurrentConsent()->create(['name' => 'Super Satu'])->assignRole('superadmin');
    $this->adminA = User::factory()->withCurrentConsent()->adminOf($this->branchA)->create(['name' => 'Admin Alpha']);
    $this->payload = ['initial_capacity' => 6, 'max_capacity' => 12];
});

function quotaUrl(Branch $branch): string
{
    return "/admin/settings/session-quotas/{$branch->id}";
}

function quotaRow(Branch $branch): ?BranchSessionQuota
{
    return BranchSessionQuota::query()->where('branch_id', $branch->id)->first();
}

function quotaAudits(): Collection
{
    return Activity::query()->where('description', 'update_branch_session_quota')->orderBy('id')->get();
}

it('D-625: rute lama simpan kuota global dihapus (PATCH /admin/settings tidak ada); rute baru bernama', function () {
    $this->actingAs($this->superadmin)->patchJson('/admin/settings', ['key' => 'default_session_capacity', 'value' => 12])->assertStatus(405);

    expect(route('admin.settings.index', absolute: false))->toBe('/admin/settings')
        ->and(route('admin.settings.session-quotas.update', $this->branchA, absolute: false))->toBe(quotaUrl($this->branchA))
        ->and(route('admin.settings.session-quotas.update-all', absolute: false))->toBe('/admin/settings/session-quotas')
        ->and(Route::has('admin.settings.update'))->toBeFalse();
});

// ------------------------------------------------------------------ GET

it('D-624, D-625: Superadmin menerima semua cabang urut nama dengan kuota baris atau bawaan, bawaan global, tombol terapkan, masa simpan, dan kontak bantuan', function () {
    BranchSessionQuota::factory()->create(['branch_id' => $this->branchB->id, 'initial_capacity' => 7, 'max_capacity' => 11, 'updated_by_user_id' => $this->adminA->id]);
    BranchSessionQuota::factory()->create(['branch_id' => $this->branchA->id, 'initial_capacity' => 5, 'max_capacity' => 10]);

    $this->actingAs($this->superadmin)->get('/admin/settings')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/settings')
        ->where('sessionQuotas', [
            [
                'branch_id' => $this->branchA->id, 'branch_name' => 'Cabang Alpha', 'timezone' => 'Asia/Makassar',
                'initial_capacity' => 5, 'max_capacity' => 10, 'updated_by_name' => null, 'updated_at' => null,
            ],
            [
                'branch_id' => $this->branchB->id, 'branch_name' => 'Cabang Beta', 'timezone' => 'Asia/Jakarta',
                'initial_capacity' => 7, 'max_capacity' => 11, 'updated_by_name' => 'Admin Alpha', 'updated_at' => '2026-12-14T03:00:00.000000Z',
            ],
            [
                'branch_id' => $this->branchC->id, 'branch_name' => 'Cabang Cakra', 'timezone' => 'Asia/Jakarta',
                'initial_capacity' => 5, 'max_capacity' => 10, 'updated_by_name' => null, 'updated_at' => null,
            ],
        ])
        ->where('quotaDefaults', ['initial_capacity' => 5, 'max_capacity' => 10])
        ->where('canApplyToAll', true)
        ->has('auditRetention', 15)
        ->where('helpContact', ['help_contact_phone' => null, 'help_contact_hours' => null])
        ->missing('systemSettings'));
});

it('D-108, D-625: kontrak GET hanya mengirim kunci kuota yang terdaftar; pengaturan lain di tabel tidak bocor', function () {
    SystemSetting::factory()->create(['key' => 'unregistered', 'value' => ['secret' => 'hidden']]);
    BranchSessionQuota::factory()->create(['branch_id' => $this->branchA->id, 'updated_by_user_id' => $this->superadmin->id]);

    $this->actingAs($this->superadmin)->get('/admin/settings')->assertInertia(function (Assert $page) {
        $props = $page->toArray()['props'];
        expect(array_keys($props['sessionQuotas'][0]))->toBe(['branch_id', 'branch_name', 'timezone', 'initial_capacity', 'max_capacity', 'updated_by_name', 'updated_at'])
            ->and(json_encode($props))->not->toContain('hidden')->not->toContain('updated_by_user_id');
    });
});

it('D-625: Admin cabang hanya menerima baris cabangnya; tanpa masa simpan, kontak bantuan, dan tombol terapkan', function () {
    $this->actingAs($this->adminA)->get('/admin/settings')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/settings')
        ->has('sessionQuotas', 1)
        ->where('sessionQuotas.0.branch_id', $this->branchA->id)->where('sessionQuotas.0.branch_name', 'Cabang Alpha')
        ->where('sessionQuotas.0.initial_capacity', 5)->where('sessionQuotas.0.max_capacity', 10)
        ->where('quotaDefaults', ['initial_capacity' => 5, 'max_capacity' => 10])
        ->where('canApplyToAll', false)
        ->missing('auditRetention')->missing('helpContact'));
});

it('D-625: Admin cabang dengan dua cabang menerima keduanya urut nama; cabang lain tidak', function () {
    $this->adminA->adminBranches()->attach($this->branchC->id);

    $this->actingAs($this->adminA)->get('/admin/settings')->assertInertia(fn (Assert $page) => $page
        ->has('sessionQuotas', 2)
        ->where('sessionQuotas', fn ($rows) => collect($rows)->pluck('branch_name')->all() === ['Cabang Alpha', 'Cabang Cakra']));
});

it('D-625: dokter, asisten, pasien, dan Admin tanpa cabang menerima 403 pada halaman', function (string $role) {
    $user = User::factory()->withCurrentConsent()->create()->assignRole($role);
    if ($role === 'assistant') {
        DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $user->id, 'status' => AssignmentStatus::Active, 'configured_at' => now()]);
    }

    $this->actingAs($user)->get('/admin/settings')->assertForbidden();
})->with(['patient', 'doctor', 'assistant', 'admin']);

it('ACCESS-09, D-439, D-555: pemegang izin eksplisit non-Admin ditolak membaca dan menyimpan (403)', function () {
    $user = User::factory()->withCurrentConsent()->create()->givePermissionTo('settings.manage');

    $this->actingAs($user)->get('/admin/settings')->assertForbidden();
    $this->patchJson(quotaUrl($this->branchA), $this->payload)->assertForbidden();
    $this->patchJson('/admin/settings/session-quotas', $this->payload)->assertForbidden();
    $this->assertDatabaseCount('branch_session_quotas', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-577: Superadmin tanpa izin settings.manage tidak mendapat bypass', function () {
    Role::findByName('superadmin')->revokePermissionTo('settings.manage');

    $this->actingAs($this->superadmin)->get('/admin/settings')->assertForbidden();
    $this->patchJson(quotaUrl($this->branchA), $this->payload)->assertForbidden();
    $this->patchJson('/admin/settings/session-quotas', $this->payload)->assertForbidden();
    $this->assertDatabaseCount('branch_session_quotas', 0);
});

it('AUTH-07, AUTH-15: tamu, kata sandi sementara, dan persetujuan tetap digerbang di halaman dan dua rute simpan', function () {
    $urls = ['/admin/settings/session-quotas', quotaUrl($this->branchA)];
    $this->get('/admin/settings')->assertRedirect(route('login'));
    foreach ($urls as $url) {
        $this->patch($url, $this->payload)->assertRedirect(route('login'));
    }
    $this->superadmin->update(['must_change_password' => true]);
    $this->actingAs($this->superadmin)->get('/admin/settings')->assertRedirect(route('temporary-password.edit'));
    foreach ($urls as $url) {
        $this->patch($url, $this->payload)->assertRedirect(route('temporary-password.edit'));
    }
    $this->superadmin->update(['must_change_password' => false]);
    Consent::query()->where('user_id', $this->superadmin->id)->delete();
    $this->get('/admin/settings')->assertRedirect(route('consent.edit'));
    foreach ($urls as $url) {
        $this->patch($url, $this->payload)->assertRedirect(route('consent.edit'));
    }
    $this->assertDatabaseCount('branch_session_quotas', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

// ------------------------------------------------------------------ simpan satu cabang

it('D-623, D-624: Superadmin mengubah cabang mana pun; baris dibuat saat pertama diubah, dengan pengubah dan audit whitelist beserta toast', function (int|string $initial, int|string $max) {
    $this->actingAs($this->superadmin)->patch(quotaUrl($this->branchB), [
        'initial_capacity' => $initial, 'max_capacity' => $max, 'updated_by_user_id' => 999, 'branch_id' => $this->branchA->id, 'created_at' => '2000-01-01',
    ])->assertRedirect('/admin/settings')->assertSessionHasNoErrors();

    $row = quotaRow($this->branchB);
    expect($row->initial_capacity)->toBe((int) $initial)->and($row->max_capacity)->toBe((int) $max)
        ->and($row->updated_by_user_id)->toBe($this->superadmin->id)->and($row->created_at->year)->not->toBe(2000)
        ->and(quotaRow($this->branchA))->toBeNull();
    $audit = quotaAudits()->sole();
    expect($audit->log_name)->toBe('system-settings')
        ->and($audit->causer_id)->toBe($this->superadmin->id)->and($audit->causer_type)->toBe(User::class)
        ->and($audit->subject_type)->toBeNull()
        ->and($audit->properties->all())->toEqual([
            'branch_id' => $this->branchB->id,
            'before' => ['initial_capacity' => 5, 'max_capacity' => 10],
            'after' => ['initial_capacity' => (int) $initial, 'max_capacity' => (int) $max],
        ]);
    $this->get('/admin/settings')->assertInertia(fn (Assert $page) => $page
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Kuota Cabang Beta disimpan.']));
})->with([
    'bawah' => [1, 1], 'umum' => [6, 12], 'batas teknis' => [65535, 65535], 'teks angka' => ['3', '15'],
]);

it('D-623, D-625: Admin cabang mengubah kuota awal dan batas maksimal cabangnya sendiri', function () {
    BranchSessionQuota::factory()->create(['branch_id' => $this->branchA->id]);

    $this->actingAs($this->adminA)->patch(quotaUrl($this->branchA), ['initial_capacity' => 8, 'max_capacity' => 14])
        ->assertRedirect('/admin/settings')->assertSessionHasNoErrors();

    $row = quotaRow($this->branchA);
    expect([$row->initial_capacity, $row->max_capacity, $row->updated_by_user_id])->toBe([8, 14, $this->adminA->id])
        ->and(quotaAudits()->sole()->properties['before'])->toEqual(['initial_capacity' => 5, 'max_capacity' => 10]);
});

it('D-625: Admin cabang yang memanggil rute cabang lain mendapat 404 tanpa perubahan; rute terapkan-semua 403', function () {
    $this->actingAs($this->adminA)->patchJson(quotaUrl($this->branchB), $this->payload)->assertNotFound();
    $this->patchJson('/admin/settings/session-quotas', $this->payload)->assertForbidden();

    $this->assertDatabaseCount('branch_session_quotas', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-625: dokter, asisten, pasien, dan Admin tanpa cabang menerima 403 di kedua rute simpan', function (string $role) {
    $user = User::factory()->withCurrentConsent()->create()->assignRole($role);
    if ($role === 'assistant') {
        DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $user->id, 'status' => AssignmentStatus::Active, 'configured_at' => now()]);
    }

    $this->actingAs($user)->patchJson(quotaUrl($this->branchA), $this->payload)->assertForbidden();
    $this->patchJson('/admin/settings/session-quotas', $this->payload)->assertForbidden();
    $this->assertDatabaseCount('branch_session_quotas', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['patient', 'doctor', 'assistant', 'admin']);

it('D-625: cabang yang tidak ada menghasilkan 404', function () {
    $this->actingAs($this->superadmin)->patchJson('/admin/settings/session-quotas/999999', $this->payload)->assertNotFound();
});

it('D-626: input tidak sah ditolak dengan galat Indonesia tanpa tulis dan tanpa audit', function (array $input, string $field, string $message) {
    $this->actingAs($this->superadmin)->patchJson(quotaUrl($this->branchA), $input)->assertUnprocessable()
        ->assertJsonValidationErrors([$field])->assertJsonPath("errors.{$field}.0", $message);

    $this->assertDatabaseCount('branch_session_quotas', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    'awal kosong' => [['max_capacity' => 10], 'initial_capacity', 'Isi kuota awal.'],
    'awal null' => [['initial_capacity' => null, 'max_capacity' => 10], 'initial_capacity', 'Isi kuota awal.'],
    'awal pecahan' => [['initial_capacity' => 1.5, 'max_capacity' => 10], 'initial_capacity', 'Kuota awal harus berupa bilangan bulat.'],
    'awal teks' => [['initial_capacity' => 'abc', 'max_capacity' => 10], 'initial_capacity', 'Kuota awal harus berupa bilangan bulat.'],
    'awal array' => [['initial_capacity' => [5], 'max_capacity' => 10], 'initial_capacity', 'Kuota awal harus berupa bilangan bulat.'],
    'awal nol' => [['initial_capacity' => 0, 'max_capacity' => 10], 'initial_capacity', 'Kuota awal minimal 1.'],
    'awal negatif' => [['initial_capacity' => -1, 'max_capacity' => 10], 'initial_capacity', 'Kuota awal minimal 1.'],
    'awal melebihi batas' => [['initial_capacity' => 11, 'max_capacity' => 10], 'initial_capacity', 'Kuota awal tidak boleh melebihi batas maksimal.'],
    'batas kosong' => [['initial_capacity' => 5], 'max_capacity', 'Isi batas maksimal.'],
    'batas pecahan' => [['initial_capacity' => 5, 'max_capacity' => 10.5], 'max_capacity', 'Batas maksimal harus berupa bilangan bulat.'],
    'batas teks' => [['initial_capacity' => 5, 'max_capacity' => 'x'], 'max_capacity', 'Batas maksimal harus berupa bilangan bulat.'],
    'batas nol' => [['initial_capacity' => 5, 'max_capacity' => 0], 'max_capacity', 'Batas maksimal minimal 1.'],
    'batas terlalu besar' => [['initial_capacity' => 5, 'max_capacity' => 65536], 'max_capacity', 'Batas maksimal paling besar 65535.'],
]);

it('D-626: kuota awal tanpa batas yang sah tidak ikut menghasilkan galat melebihi batas; kedua galat muncul bersamaan bila keduanya salah', function () {
    $this->actingAs($this->superadmin)->patchJson(quotaUrl($this->branchA), ['initial_capacity' => 'abc', 'max_capacity' => 0])
        ->assertUnprocessable()
        ->assertJsonPath('errors.initial_capacity.0', 'Kuota awal harus berupa bilangan bulat.')
        ->assertJsonPath('errors.max_capacity.0', 'Batas maksimal minimal 1.');
});

it('D-624: nilai sama dengan kuota berlaku tidak menulis, tidak mengubah pengubah dan waktu, dan tidak mengaudit (termasuk cabang tanpa baris dengan bawaan)', function () {
    BranchSessionQuota::factory()->create(['branch_id' => $this->branchA->id, 'initial_capacity' => 6, 'max_capacity' => 12]);
    $before = quotaRow($this->branchA)->getRawOriginal();
    $this->travel(2)->minutes();

    $this->actingAs($this->superadmin)->patch(quotaUrl($this->branchA), ['initial_capacity' => '6', 'max_capacity' => '12'])
        ->assertRedirect('/admin/settings')->assertSessionHasNoErrors();
    $this->patch(quotaUrl($this->branchB), ['initial_capacity' => 5, 'max_capacity' => 10])->assertRedirect('/admin/settings');

    expect(quotaRow($this->branchA)->getRawOriginal())->toBe($before)->and(quotaRow($this->branchB))->toBeNull();
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-624: perubahan satu cabang tidak menyentuh cabang lain', function () {
    BranchSessionQuota::factory()->create(['branch_id' => $this->branchB->id, 'initial_capacity' => 4, 'max_capacity' => 9]);

    $this->actingAs($this->superadmin)->patch(quotaUrl($this->branchA), $this->payload);

    expect(quotaRow($this->branchB)->only(['initial_capacity', 'max_capacity']))->toBe(['initial_capacity' => 4, 'max_capacity' => 9]);
});

it('D-625: audit gagal membatalkan simpanan kuota (satu transaksi)', function () {
    Event::listen('eloquent.creating: '.Activity::class, function (): void {
        throw new RuntimeException('Audit tidak tersedia');
    });
    $this->withoutExceptionHandling();
    try {
        expect(fn () => $this->actingAs($this->superadmin)->patch(quotaUrl($this->branchA), $this->payload))
            ->toThrow(RuntimeException::class, 'Audit tidak tersedia');
    } finally {
        Event::forget('eloquent.creating: '.Activity::class);
    }

    $this->assertDatabaseCount('branch_session_quotas', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-625: Masa simpan dan Kontak bantuan tetap hanya Superadmin: Admin cabang menerima 403', function () {
    $this->actingAs($this->adminA)->patchJson('/admin/settings/audit-retention', ['log_name' => 'auth', 'retention' => 2])->assertForbidden();
    $this->patchJson('/admin/settings/help-contact', ['help_contact_phone' => '0751123456'])->assertForbidden();

    $this->assertDatabaseCount('system_settings', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

// ------------------------------------------------------------------ terapkan ke semua cabang

it('D-623: Superadmin menerapkan ke semua cabang termasuk yang belum punya baris; satu audit per cabang yang berubah, yang sudah sama dilewati', function () {
    BranchSessionQuota::factory()->create(['branch_id' => $this->branchA->id, 'initial_capacity' => 6, 'max_capacity' => 12]);
    BranchSessionQuota::factory()->create(['branch_id' => $this->branchB->id, 'initial_capacity' => 3, 'max_capacity' => 9]);
    $alphaBefore = quotaRow($this->branchA)->getRawOriginal();

    $this->actingAs($this->superadmin)->patch('/admin/settings/session-quotas', $this->payload)
        ->assertRedirect('/admin/settings')->assertSessionHasNoErrors();

    expect(quotaRow($this->branchA)->getRawOriginal())->toBe($alphaBefore);
    foreach ([$this->branchB, $this->branchC] as $branch) {
        $row = quotaRow($branch);
        expect([$row->initial_capacity, $row->max_capacity, $row->updated_by_user_id])->toBe([6, 12, $this->superadmin->id]);
    }
    $audits = quotaAudits();
    expect($audits)->toHaveCount(2)
        ->and($audits->pluck('properties.branch_id')->all())->toBe([$this->branchB->id, $this->branchC->id])
        ->and($audits[0]->properties['before'])->toEqual(['initial_capacity' => 3, 'max_capacity' => 9])
        ->and($audits[1]->properties['before'])->toEqual(['initial_capacity' => 5, 'max_capacity' => 10])
        ->and($audits[1]->properties['after'])->toEqual(['initial_capacity' => 6, 'max_capacity' => 12]);
    $this->get('/admin/settings')->assertInertia(fn (Assert $page) => $page
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Kuota semua cabang disimpan.']));
});

it('D-623: terapkan dengan nilai yang sudah berlaku di semua cabang tidak menulis dan tidak mengaudit', function () {
    $this->actingAs($this->superadmin)->patch('/admin/settings/session-quotas', ['initial_capacity' => 5, 'max_capacity' => 10])
        ->assertRedirect('/admin/settings');

    $this->assertDatabaseCount('branch_session_quotas', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-626: terapkan ke semua cabang memakai validasi yang sama', function () {
    $this->actingAs($this->superadmin)->patchJson('/admin/settings/session-quotas', ['initial_capacity' => 11, 'max_capacity' => 10])
        ->assertUnprocessable()->assertJsonPath('errors.initial_capacity.0', 'Kuota awal tidak boleh melebihi batas maksimal.');

    $this->assertDatabaseCount('branch_session_quotas', 0);
});

it('D-625: audit gagal di tengah terapkan-semua membatalkan semua cabang', function () {
    Event::listen('eloquent.creating: '.Activity::class, function (): void {
        throw new RuntimeException('Audit tidak tersedia');
    });
    $this->withoutExceptionHandling();
    try {
        expect(fn () => $this->actingAs($this->superadmin)->patch('/admin/settings/session-quotas', $this->payload))
            ->toThrow(RuntimeException::class);
    } finally {
        Event::forget('eloquent.creating: '.Activity::class);
    }

    $this->assertDatabaseCount('branch_session_quotas', 0);
});

// ------------------------------------------------------------------ audit terlihat

it('D-625: catatan perubahan kuota tampil di Log aktivitas Superadmin (kelompok Pengaturan sistem) dengan before/after dan ID cabang; tidak masuk Log aktivitas Admin cabang', function () {
    $this->actingAs($this->superadmin)->patch(quotaUrl($this->branchA), $this->payload);

    $this->get('/admin/audit-log')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('logs.data.0.log_name', 'system-settings')->where('logs.data.0.log_label', 'Pengaturan sistem')
        ->where('logs.data.0.action_label', 'Ubah kuota sesi cabang')
        ->where('logs.data.0.detail.info', ['branch_id' => $this->branchA->id])
        ->where('logs.data.0.detail.before', ['initial_capacity' => 5, 'max_capacity' => 10])
        ->where('logs.data.0.detail.after', ['initial_capacity' => 6, 'max_capacity' => 12])
        ->where('property_labels.initial_capacity', 'Kuota awal')->where('property_labels.max_capacity', 'Batas maksimal'));

    $this->actingAs($this->adminA)->get('/admin/audit-log')->assertInertia(fn (Assert $page) => $page->has('logs.data', 0));
});

// ------------------------------------------------------------------ pembacaan form petugas

it('SCHED-07, D-623: perubahan kuota dibaca ulang pada form sesi, jadwal, dan onboarding per cabang tanpa mengubah data lama', function () {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $doctor = $owner->doctor()->sole();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $this->branchA->id]);
    $schedule = PracticeSchedule::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $this->branchA->id, 'default_capacity' => 3]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $this->branchA->id, 'capacity' => 4]);
    $assistant = User::factory()->withCurrentConsent()->create()->assignRole('assistant');
    $assignment = DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $this->branchA->id, 'assistant_user_id' => $assistant->id,
        'status' => AssignmentStatus::PendingConfiguration,
    ]);
    $beforeSchedule = $schedule->refresh()->getRawOriginal();
    $beforeSession = $session->refresh()->getRawOriginal();

    foreach ([[5, 10], [6, 12]] as [$initial, $max]) {
        if ($initial === 6) {
            $this->actingAs($this->superadmin)->patch(quotaUrl($this->branchA), $this->payload)->assertRedirect('/admin/settings');
        }
        $expected = [['branch_id' => $this->branchA->id, 'initial_capacity' => $initial, 'max_capacity' => $max]];
        $this->actingAs($owner)->get(route('staff.schedules.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('staff/schedules/index')->where('branchQuotas', $expected)->missing('scheduleSettings'));
        $this->get(route('staff.sessions.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('staff/sessions/index')->where('branchQuotas', $expected)->missing('sessionSettings'));
        $this->actingAs($assistant)->get(route('staff.onboarding.show', $assignment))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('staff/onboarding/show')->where('branchQuotas', $expected)->missing('scheduleSettings'));
    }

    expect($schedule->refresh()->getRawOriginal())->toBe($beforeSchedule)->and($session->refresh()->getRawOriginal())->toBe($beforeSession);
});
