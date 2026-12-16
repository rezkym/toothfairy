<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/*
| Admin mengatur praktik dokter di cabangnya (MT-T10.4-02). Harapan dari D-242 butir 3b, D-222 butir 1, D-244 butir 2, P5, P6, P9:
| Admin melihat hanya dokter yang praktik di cabangnya dan hanya cabang miliknya; mengaktif/nonaktifkan pasangan
| `doctor_branches.is_active` DI CABANGNYA saja lewat route per cabang (bukan set penuh Superadmin), dengan penolakan yang sama
| seperti D-222 butir 1 (jadwal rutin aktif, pendaftaran belum selesai di cabang itu), diaudit di log `access` dengan cabang;
| tidak mengubah status global; tambah dokter dan set cabang praktik dalam lingkupnya (D-628) diuji di AdminBranchDoctorRightsTest;
| Superadmin dan pemegang non-Admin tidak berubah.
*/

beforeEach(function () {
    $clinic = Clinic::factory()->create();
    $this->branchA = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Alpha']);
    $this->branchB = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Beta']);
    $this->doctorA = Doctor::factory()->create(['display_name' => 'drg. Alpha']);
    $this->doctorB = Doctor::factory()->create(['display_name' => 'drg. Beta']);
    $this->doctorBoth = Doctor::factory()->create(['display_name' => 'drg. Lintas']);
    $this->pairA = DoctorBranch::factory()->create(['doctor_id' => $this->doctorA->id, 'branch_id' => $this->branchA->id]);
    $this->pairB = DoctorBranch::factory()->create(['doctor_id' => $this->doctorB->id, 'branch_id' => $this->branchB->id]);
    $this->bothA = DoctorBranch::factory()->create(['doctor_id' => $this->doctorBoth->id, 'branch_id' => $this->branchA->id]);
    $this->bothB = DoctorBranch::factory()->create(['doctor_id' => $this->doctorBoth->id, 'branch_id' => $this->branchB->id]);
    $this->adminA = User::factory()->withCurrentConsent()->adminOf($this->branchA)->create();
    $this->adminNone = User::factory()->withCurrentConsent()->adminOf()->create();
    $this->superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->holder = User::factory()->withCurrentConsent()->create()->givePermissionTo('branches.manage');
    $this->practiceUrl = fn (Doctor $doctor, Branch $branch): string => "/admin/doctors/{$doctor->id}/branches/{$branch->id}/status";
});

// ---------------------------------------------------------------- daftar (P6)

it('D-242 (3b), P6: Admin hanya melihat dokter yang praktik di cabangnya dan hanya cabang miliknya, tanpa data cabang lain', function () {
    $assistant = User::factory()->create()->assignRole('assistant');
    DoctorAssistantAssignment::factory()->create(['doctor_id' => $this->doctorBoth->id, 'branch_id' => $this->branchA->id, 'assistant_user_id' => $assistant->id, 'status' => 'active', 'configured_at' => now()]);
    $assistantB = User::factory()->create()->assignRole('assistant');
    DoctorAssistantAssignment::factory()->create(['doctor_id' => $this->doctorBoth->id, 'branch_id' => $this->branchB->id, 'assistant_user_id' => $assistantB->id, 'status' => 'active', 'configured_at' => now()]);

    $response = $this->actingAs($this->adminA)->get('/admin/doctors')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('doctors.data', 2)->where('can_manage_all', false)
        ->where('doctors.data.0.id', $this->doctorA->id)->where('doctors.data.1.id', $this->doctorBoth->id)
        ->where('doctors.data.1.branches', [['id' => $this->branchA->id, 'name' => 'Cabang Alpha', 'practice_active' => true]])
        ->where('doctors.data.1.assistants_count', 1));

    expect($response->getContent())->not->toContain('Cabang Beta')->not->toContain('drg. Beta');
});

it('P9, D-242 (3b): pasangan nonaktif di cabang Admin tetap tampil (agar dapat diaktifkan lagi) dengan practice_active false', function () {
    $this->pairA->update(['is_active' => false]);

    $this->actingAs($this->adminA)->get('/admin/doctors')->assertInertia(fn (Assert $page) => $page
        ->where('doctors.data.0.branches', [['id' => $this->branchA->id, 'name' => 'Cabang Alpha', 'practice_active' => false]]));
});

it('P4, D-439, D-555: Superadmin melihat semua dokter dengan bentuk lama dan can_manage_all true; pemegang izin non-Admin ditolak 403', function (string $who) {
    $actor = $who === 'superadmin' ? $this->superadmin : $this->holder;

    if ($who === 'holder') {
        $this->actingAs($actor)->get('/admin/doctors')->assertForbidden();
        $this->getJson('/admin/doctors')->assertForbidden();

        return;
    }

    $this->actingAs($actor)->get('/admin/doctors')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('doctors.data', 3)->where('can_manage_all', true)->missing('doctors.data.0.branches.0.practice_active'));
})->with(['superadmin', 'holder']);

it('D-244 (3): Admin tanpa cabang ditolak 403 di halaman dan aksi dokter', function () {
    $this->actingAs($this->adminNone)->get('/admin/doctors')->assertForbidden();
    $this->patchJson(($this->practiceUrl)($this->doctorA, $this->branchA), ['is_active' => false])->assertForbidden();
});

// ---------------------------------------------------------------- aktif/nonaktif praktik di cabang

it('D-242 (3b): Admin menonaktifkan dan mengaktifkan kembali praktik dokter di cabangnya saja; cabang lain dokter itu tidak tersentuh', function () {
    $url = ($this->practiceUrl)($this->doctorBoth, $this->branchA);

    $this->actingAs($this->adminA)->patch($url, ['is_active' => false])->assertSessionHasNoErrors()->assertRedirect('/admin/doctors');
    expect($this->bothA->refresh()->is_active)->toBeFalse()->and($this->bothB->refresh()->is_active)->toBeTrue()
        ->and($this->doctorBoth->refresh()->is_active)->toBeTrue();

    $this->patch($url, ['is_active' => true])->assertSessionHasNoErrors();
    expect($this->bothA->refresh()->is_active)->toBeTrue();
});

it('D-222 (1), D-242 (3b): menonaktifkan ditolak bila jadwal rutin aktif ada di cabang itu; jadwal di cabang lain tidak menahan', function () {
    PracticeSchedule::factory()->create(['doctor_id' => $this->doctorBoth->id, 'branch_id' => $this->branchB->id, 'is_active' => true]);
    PracticeSchedule::factory()->create(['doctor_id' => $this->doctorBoth->id, 'branch_id' => $this->branchA->id, 'is_active' => true]);
    $url = ($this->practiceUrl)($this->doctorBoth, $this->branchA);

    $this->actingAs($this->adminA)->patchJson($url, ['is_active' => false])->assertUnprocessable()
        ->assertJsonPath('errors.is_active.0', 'Cabang Cabang Alpha masih memiliki jadwal rutin aktif untuk dokter ini. Nonaktifkan jadwalnya lebih dulu.');
    expect($this->bothA->refresh()->is_active)->toBeTrue();
    $this->assertDatabaseCount('activity_log', 0);

    PracticeSchedule::query()->where('branch_id', $this->branchA->id)->update(['is_active' => false]);
    $this->patch($url, ['is_active' => false])->assertSessionHasNoErrors();
    expect($this->bothA->refresh()->is_active)->toBeFalse();
});

it('D-222 (1), D-213: menonaktifkan ditolak bila ada pendaftaran belum selesai di cabang itu; di cabang lain tidak menahan', function () {
    $open = function (Branch $branch, int $days) {
        $session = AppointmentSession::factory()->create([
            'doctor_id' => $this->doctorBoth->id, 'branch_id' => $branch->id,
            'starts_at' => now()->addDays($days), 'ends_at' => now()->addDays($days)->addMinutes(30),
        ]);
        Appointment::factory()->create(['appointment_session_id' => $session->id, 'status' => AppointmentStatus::Registered]);
    };
    $open($this->branchB, 1);
    $url = ($this->practiceUrl)($this->doctorBoth, $this->branchA);

    $this->actingAs($this->adminA)->patch($url, ['is_active' => false])->assertSessionHasNoErrors();
    expect($this->bothA->refresh()->is_active)->toBeFalse();

    $this->patch($url, ['is_active' => true]);
    $open($this->branchA, 2);
    $this->patchJson($url, ['is_active' => false])->assertUnprocessable()
        ->assertJsonPath('errors.is_active.0', 'Cabang Cabang Alpha masih memiliki pendaftaran pada sesi yang belum selesai. Batalkan atau pindahkan pendaftarannya lebih dulu.');
    expect($this->bothA->refresh()->is_active)->toBeTrue();
});

it('D-242 (3b), D-244 butir 5: audit access update_doctor_branch_status memuat cabang (scope.branch_id), pelaku, before/after; tanpa log bila tidak berubah', function () {
    $url = ($this->practiceUrl)($this->doctorBoth, $this->branchA);

    $this->actingAs($this->adminA)->patch($url, ['is_active' => true])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('activity_log', 0);

    $this->patch($url, ['is_active' => false])->assertSessionHasNoErrors();
    $log = Activity::query()->where('log_name', 'access')->sole();
    $doctorUser = $this->doctorBoth->user()->firstOrFail();
    expect($log->description)->toBe('update_doctor_branch_status')->and($log->causer_id)->toBe($this->adminA->id)
        ->and($log->subject_id)->toBe($doctorUser->id)
        ->and($log->properties->all())->toEqual([
            'giver_user_id' => $this->adminA->id, 'receiver_user_id' => $doctorUser->id,
            'scope' => ['doctor_id' => $this->doctorBoth->id, 'branch_id' => $this->branchA->id],
            'before' => ['is_active' => true], 'after' => ['is_active' => false],
        ]);
});

it('OPS-05, D-218: halaman audit memberi label aksi "Ubah praktik dokter di cabang"', function () {
    $this->actingAs($this->adminA)->patch(($this->practiceUrl)($this->doctorBoth, $this->branchA), ['is_active' => false]);

    $this->actingAs($this->superadmin)->get('/admin/audit-log?log_name=access')->assertInertia(fn (Assert $page) => $page
        ->where('logs.data.0.action_label', 'Ubah praktik dokter di cabang'));
});

it('P9, D-222: setelah dinonaktifkan Admin tidak dapat mengoperasikan pasangan itu sampai diaktifkan lagi', function () {
    $url = ($this->practiceUrl)($this->doctorBoth, $this->branchA);
    $admin = $this->adminA;
    expect($admin->canOperatePractice($this->doctorBoth, $this->branchA))->toBeTrue();

    $this->actingAs($admin)->patch($url, ['is_active' => false]);
    $admin = $admin->fresh();
    expect($admin->canOperatePractice($this->doctorBoth, $this->branchA))->toBeFalse()
        ->and(DoctorBranch::query()->operableBy($admin)->pluck('id')->all())->not->toContain($this->bothA->id);

    $this->patch($url, ['is_active' => true]);
    expect($admin->fresh()->canOperatePractice($this->doctorBoth, $this->branchA))->toBeTrue();
});

// ---------------------------------------------------------------- yang tidak boleh dilakukan Admin

it('D-242 (3b), D-628: Admin tidak boleh mengubah status dokter global — 403; tambah dokter dan cabang praktik berlaku di lingkup cabangnya (AdminBranchDoctorRightsTest)', function () {
    $this->actingAs($this->adminA)->patchJson("/admin/doctors/{$this->doctorA->id}/status", ['is_active' => false])->assertForbidden();

    expect($this->doctorA->refresh()->is_active)->toBeTrue()->and(Doctor::query()->count())->toBe(3)
        ->and(DoctorBranch::query()->where('doctor_id', $this->doctorA->id)->count())->toBe(1);
    $this->assertDatabaseCount('activity_log', 0);
});

it('TC-36, D-242 (3b): praktik di cabang lain atau dokter tanpa pasangan di cabang Admin → 404 tanpa perubahan', function () {
    $this->actingAs($this->adminA);

    $this->patchJson(($this->practiceUrl)($this->doctorBoth, $this->branchB), ['is_active' => false])->assertNotFound();
    $this->patchJson(($this->practiceUrl)($this->doctorB, $this->branchB), ['is_active' => false])->assertNotFound();
    $this->patchJson(($this->practiceUrl)($this->doctorB, $this->branchA), ['is_active' => false])->assertNotFound();
    $this->patchJson('/admin/doctors/999999/branches/'.$this->branchA->id.'/status', ['is_active' => false])->assertNotFound();

    expect($this->bothB->refresh()->is_active)->toBeTrue()->and($this->pairB->refresh()->is_active)->toBeTrue();
    $this->assertDatabaseCount('activity_log', 0);
});

it('P4, D-222, D-439, D-555: Superadmin memakai set penuh dan status global (route per cabang juga); pemegang izin non-Admin ditolak 403', function () {
    $this->actingAs($this->superadmin)->putJson("/admin/doctors/{$this->doctorA->id}/branches", ['branch_ids' => [$this->branchA->id, $this->branchB->id]])->assertRedirect();
    $this->patchJson("/admin/doctors/{$this->doctorB->id}/status", ['is_active' => false])->assertRedirect();
    $this->patchJson(($this->practiceUrl)($this->doctorBoth, $this->branchB), ['is_active' => false])->assertRedirect();
    expect($this->bothB->refresh()->is_active)->toBeFalse();

    $this->actingAs($this->holder)->patchJson("/admin/doctors/{$this->doctorB->id}/status", ['is_active' => true])->assertForbidden();
    expect($this->doctorB->refresh()->is_active)->toBeFalse();
});

it('D-85, P5: toleransi keterlambatan tidak berubah — Admin tetap boleh mengubah dokter di cabangnya, tidak di cabang lain', function () {
    PracticeSchedule::factory()->create(['doctor_id' => $this->doctorBoth->id, 'branch_id' => $this->branchA->id]); // PK-24, D-648: toleransi perlu batas
    $this->actingAs($this->adminA)->patch(route('staff.doctors.late-tolerance.update', $this->doctorBoth), ['late_after_minutes' => 25])->assertSessionHasNoErrors();
    expect($this->doctorBoth->refresh()->late_after_minutes)->toBe(25);
    $this->patch(route('staff.doctors.late-tolerance.update', $this->doctorB), ['late_after_minutes' => 25])->assertNotFound();
});
