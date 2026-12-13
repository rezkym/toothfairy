<?php

use App\Enums\AssignmentStatus;
use App\Enums\SystemSettingKey;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Consent;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->admin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->setting = SystemSetting::factory()->create(['value' => 5]);
    $this->payload = ['key' => SystemSettingKey::DefaultSessionCapacity->value, 'value' => 12];
});

it('OPS-07, D-108: kontrak GET hanya mengirim nilai pengaturan terdaftar', function () {
    SystemSetting::factory()->create(['key' => 'unregistered', 'value' => ['secret' => 'hidden']]);
    $this->actingAs($this->admin)->get('/admin/settings')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/settings')->where('systemSettings', ['default_session_capacity' => 5])
        ->missing('systemSettings.updated_by_user_id')->missing('systemSettings.unregistered'));

    expect(route('admin.settings.index', absolute: false))->toBe('/admin/settings')
        ->and(route('admin.settings.update', absolute: false))->toBe('/admin/settings');
});

it('OPS-07, SCHED-07, D-108: superadmin menyimpan integer dan audit whitelist beserta toast', function (int|string $capacity) {
    $this->actingAs($this->admin)->patch('/admin/settings', array_replace($this->payload, [
        'value' => $capacity, 'updated_by_user_id' => null, 'created_at' => '2000-01-01',
        'default_session_capacity' => 999, 'other_setting' => 'ignored',
    ]))->assertRedirect('/admin/settings')->assertSessionHasNoErrors();

    expect($this->setting->refresh()->value)->toBe((int) $capacity)
        ->and($this->setting->updated_by_user_id)->toBe($this->admin->id)
        ->and($this->setting->created_at->year)->not->toBe(2000);
    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('system-settings')->and($audit->description)->toBe('update_system_setting')
        ->and($audit->causer_type)->toBe(User::class)->and($audit->causer_id)->toBe($this->admin->id)
        ->and($audit->subject_type)->toBeNull()->and($audit->subject_id)->toBeNull()
        ->and($audit->properties->all())->toEqual([
            'key' => 'default_session_capacity', 'before' => ['value' => 5], 'after' => ['value' => (int) $capacity],
        ]);
    $this->get('/admin/settings')->assertInertia(fn (Assert $page) => $page
        ->where('systemSettings', ['default_session_capacity' => (int) $capacity])
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Pengaturan berhasil disimpan.']));
})->with([1, 12, 65535, '15']);

it('OPS-07, D-108: nilai sama tidak menulis ulang aktor waktu atau audit', function () {
    $before = $this->setting->refresh()->getRawOriginal();
    $this->travel(2)->minutes();
    $this->actingAs($this->admin)->patch('/admin/settings', array_replace($this->payload, ['value' => '5']))
        ->assertRedirect('/admin/settings')->assertSessionHasNoErrors();
    expect($this->setting->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
});

it('OPS-07, D-108: input tidak sah ditolak dengan galat Indonesia tanpa write', function (array $input, string $field, string $message) {
    $before = $this->setting->refresh()->getRawOriginal();
    $this->actingAs($this->admin)->patchJson('/admin/settings', $input)->assertUnprocessable()
        ->assertJsonValidationErrors([$field])->assertJsonPath('errors.'.$field.'.0', $message);
    expect($this->setting->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    'key kosong' => [['value' => 12], 'key', 'Pilih pengaturan yang akan diubah.'],
    'key asing' => [['key' => 'unknown', 'value' => 12], 'key', 'Pengaturan ini tidak tersedia.'],
    'key array' => [['key' => ['default_session_capacity'], 'value' => 12], 'key', 'Pengaturan ini tidak tersedia.'],
    'nilai kosong' => [['key' => 'default_session_capacity'], 'value', 'Isi kuota default.'],
    'nilai null' => [['key' => 'default_session_capacity', 'value' => null], 'value', 'Isi kuota default.'],
    'nol' => [['key' => 'default_session_capacity', 'value' => 0], 'value', 'Kuota default minimal 1.'],
    'negatif' => [['key' => 'default_session_capacity', 'value' => -1], 'value', 'Kuota default minimal 1.'],
    'pecahan' => [['key' => 'default_session_capacity', 'value' => 1.5], 'value', 'Kuota default harus berupa bilangan bulat.'],
    'teks' => [['key' => 'default_session_capacity', 'value' => 'abc'], 'value', 'Kuota default harus berupa bilangan bulat.'],
    'array' => [['key' => 'default_session_capacity', 'value' => [12]], 'value', 'Kuota default harus berupa bilangan bulat.'],
    'terlalu besar' => [['key' => 'default_session_capacity', 'value' => 65536], 'value', 'Kuota default maksimal 65535.'],
]);

it('OPS-07, D-108: key asing yang ada di database tetap ditolak enum', function () {
    $unknown = SystemSetting::factory()->create(['key' => 'unknown', 'value' => 7]);
    $this->actingAs($this->admin)->patchJson('/admin/settings', ['key' => 'unknown', 'value' => 12])
        ->assertUnprocessable()->assertJsonValidationErrors(['key']);
    expect($unknown->refresh()->value)->toBe(7)->and($this->setting->refresh()->value)->toBe(5);
    $this->assertDatabaseCount('activity_log', 0);
});

it('OPS-07, D-108: role lain tanpa permission ditolak sebelum validasi', function (string $role) {
    $user = User::factory()->withCurrentConsent()->create()->assignRole($role);
    if ($role === 'assistant') {
        DoctorAssistantAssignment::factory()->create([
            'assistant_user_id' => $user->id, 'status' => AssignmentStatus::Active, 'configured_at' => now(),
        ]);
    }
    $this->actingAs($user)->get('/admin/settings')->assertForbidden();
    $this->patchJson('/admin/settings', [])->assertForbidden();
    expect($this->setting->refresh()->value)->toBe(5);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['patient', 'doctor', 'assistant', 'admin']);

it('ACCESS-09, D-108, D-244 (P4), D-439, D-555: pemegang permission eksplisit non-Admin ditolak membaca dan menyimpan (403)', function () {
    // D-244 (3): Admin tanpa cabang ditolak gerbang; D-439, D-577: izin langsung tanpa role Superadmin tidak membuka pengaturan sistem.
    $user = User::factory()->withCurrentConsent()->create()->givePermissionTo('settings.manage');
    $this->actingAs($user)->get('/admin/settings')->assertForbidden();
    $this->patch('/admin/settings', $this->payload)->assertForbidden();
    expect($this->setting->refresh()->updated_by_user_id)->not->toBe($user->id)->and($this->setting->value)->toBe(5);
    $this->assertDatabaseCount('activity_log', 0);
});

it('OPS-07, D-108: superadmin tanpa permission tidak mendapat bypass', function () {
    Role::findByName('superadmin')->revokePermissionTo('settings.manage');
    $this->actingAs($this->admin)->get('/admin/settings')->assertForbidden();
    $this->patchJson('/admin/settings', $this->payload)->assertForbidden();
    expect($this->setting->refresh()->value)->toBe(5);
    $this->assertDatabaseCount('activity_log', 0);
});

it('AUTH-07, AUTH-15, D-108: tamu password sementara dan consent tetap digerbang', function () {
    $this->get('/admin/settings')->assertRedirect(route('login'));
    $this->patch('/admin/settings', $this->payload)->assertRedirect(route('login'));
    $this->admin->update(['must_change_password' => true]);
    $this->actingAs($this->admin)->get('/admin/settings')->assertRedirect(route('temporary-password.edit'));
    $this->patch('/admin/settings', $this->payload)->assertRedirect(route('temporary-password.edit'));
    $this->admin->update(['must_change_password' => false]);
    Consent::query()->where('user_id', $this->admin->id)->delete();
    $this->get('/admin/settings')->assertRedirect(route('consent.edit'));
    $this->patch('/admin/settings', $this->payload)->assertRedirect(route('consent.edit'));
    expect($this->setting->refresh()->value)->toBe(5);
    $this->assertDatabaseCount('activity_log', 0);
});

it('OPS-07, D-108: setting hilang menghasilkan 404 tanpa fallback atau upsert', function () {
    $this->setting->delete();
    $this->actingAs($this->admin)->get('/admin/settings')->assertNotFound();
    $this->patch('/admin/settings', $this->payload)->assertNotFound();
    $this->assertDatabaseCount('system_settings', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('OPS-07, D-108: audit gagal membatalkan nilai dan updated_by_user_id', function () {
    $before = $this->setting->refresh()->getRawOriginal();
    Event::listen('eloquent.creating: '.Activity::class, function (): void {
        throw new RuntimeException('Audit tidak tersedia');
    });
    $this->withoutExceptionHandling();
    try {
        expect(fn () => $this->actingAs($this->admin)->patch('/admin/settings', $this->payload))
            ->toThrow(RuntimeException::class, 'Audit tidak tersedia');
    } finally {
        Event::forget('eloquent.creating: '.Activity::class);
    }
    expect($this->setting->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
});

it('SCHED-07, D-90/92/100/108: perubahan default dibaca ulang pada form jadwal sesi dan onboarding tanpa mengubah data lama', function () {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $doctor = $owner->doctor()->sole();
    $branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $schedule = PracticeSchedule::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'default_capacity' => 3]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'capacity' => 4]);
    $assistant = User::factory()->withCurrentConsent()->create()->assignRole('assistant');
    $assignment = DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'assistant_user_id' => $assistant->id,
        'status' => AssignmentStatus::PendingConfiguration,
    ]);
    $beforeSchedule = $schedule->refresh()->getRawOriginal();
    $beforeSession = $session->refresh()->getRawOriginal();
    foreach ([5, 12] as $capacity) {
        if ($capacity === 12) {
            $this->actingAs($this->admin)->patch('/admin/settings', $this->payload)
                ->assertRedirect('/admin/settings')->assertSessionHasNoErrors();
        }
        $this->actingAs($owner)->get(route('staff.schedules.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('staff/schedules/index')->where('scheduleSettings.default_session_capacity', $capacity));
        $this->get(route('staff.sessions.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('staff/sessions/index')->where('sessionSettings.default_session_capacity', $capacity));
        $this->actingAs($assistant)->get(route('staff.onboarding.show', $assignment))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('staff/onboarding/show')->where('scheduleSettings.default_session_capacity', $capacity));
    }
    expect($schedule->refresh()->getRawOriginal())->toBe($beforeSchedule)
        ->and($session->refresh()->getRawOriginal())->toBe($beforeSession);
});
