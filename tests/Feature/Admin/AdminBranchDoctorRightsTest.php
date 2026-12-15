<?php

use App\Models\Branch;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/*
| Admin cabang menambah dokter dan mengatur hubungan dokter dengan cabang yang ia pegang (PK-06). Harapan dari D-628 butir 2 dan
| butir audit, spec-aturan-operasional §4.6 butir 5–6, 02 spec §4.2: akun dokter baru dengan cabang praktik hanya di cabangnya
| (satu transaksi, sandi sementara); set cabang praktik hanya menyentuh cabang yang ia pegang dan hubungan dengan cabang lain
| dipertahankan; dokter yang terlihat = ada pasangan (aktif atau nonaktif) di cabangnya; id cabang di luar lingkup → 422 dengan pesan
| yang sama seperti id yang tidak ada; objek di URL di luar lingkup → 404; status dokter global tetap Superadmin.
*/

beforeEach(function () {
    $clinic = Clinic::factory()->create();
    $this->branchA = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Alpha']);
    $this->branchB = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Beta']);
    $this->branchC = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Gamma', 'is_active' => false]);
    $this->doctorA = Doctor::factory()->create(['display_name' => 'drg. Alpha']);
    $this->doctorB = Doctor::factory()->create(['display_name' => 'drg. Beta']);
    $this->doctorBoth = Doctor::factory()->create(['display_name' => 'drg. Lintas']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctorA->id, 'branch_id' => $this->branchA->id]);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctorB->id, 'branch_id' => $this->branchB->id]);
    $this->bothA = DoctorBranch::factory()->create(['doctor_id' => $this->doctorBoth->id, 'branch_id' => $this->branchA->id]);
    $this->bothB = DoctorBranch::factory()->create(['doctor_id' => $this->doctorBoth->id, 'branch_id' => $this->branchB->id]);
    $this->adminA = User::factory()->withCurrentConsent()->adminOf($this->branchA)->create();
    $this->adminAB = User::factory()->withCurrentConsent()->adminOf($this->branchA, $this->branchB)->create();
    $this->adminNone = User::factory()->withCurrentConsent()->adminOf()->create();
    $this->superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->holder = User::factory()->withCurrentConsent()->create()->givePermissionTo('branches.manage');
    $this->newDoctor = fn (array $branchIds): array => [
        'name' => 'Heidi Mariska', 'phone' => '0812 3456 7890', 'display_name' => 'drg. Heidi Mariska', 'branch_ids' => $branchIds,
    ];
});

// ---------------------------------------------------------------- tambah dokter

it('D-628: Admin cabang membuat akun dokter dengan cabang praktik hanya di cabangnya; sandi sementara, role dokter, dan audit seperti Superadmin', function () {
    $this->actingAs($this->adminA)->post('/admin/doctors', ($this->newDoctor)([$this->branchA->id]))
        ->assertSessionHasNoErrors()->assertRedirect('/admin/doctors');

    $doctor = Doctor::query()->where('display_name', 'drg. Heidi Mariska')->sole();
    $user = $doctor->user()->firstOrFail();
    expect($user->getRoleNames()->all())->toBe(['doctor'])->and($user->must_change_password)->toBeTrue()
        ->and($user->phone)->toBe('6281234567890')
        ->and(DoctorBranch::query()->where('doctor_id', $doctor->id)->pluck('branch_id')->all())->toBe([$this->branchA->id]);

    $auth = Activity::query()->where('log_name', 'auth')->sole();
    $access = Activity::query()->where('log_name', 'access')->sole();
    expect($auth->causer_id)->toBe($this->adminA->id)
        ->and($auth->properties->all())->toEqual(['user_id' => $user->id, 'result' => 'success', 'method' => 'admin_doctor'])
        ->and($access->properties->all())->toEqual([
            'giver_user_id' => $this->adminA->id, 'receiver_user_id' => $user->id,
            'scope' => ['doctor_id' => $doctor->id, 'branch_ids' => [$this->branchA->id]],
            'before' => ['roles' => []], 'after' => ['roles' => ['doctor']],
        ]);
});

it('D-628: Admin yang memegang dua cabang boleh memilih keduanya untuk dokter baru', function () {
    $this->actingAs($this->adminAB)->post('/admin/doctors', ($this->newDoctor)([$this->branchA->id, $this->branchB->id]))->assertSessionHasNoErrors();

    $doctor = Doctor::query()->where('display_name', 'drg. Heidi Mariska')->sole();
    expect(DoctorBranch::query()->where('doctor_id', $doctor->id)->orderBy('branch_id')->pluck('branch_id')->all())->toBe([$this->branchA->id, $this->branchB->id]);
});

it('D-628, D-244 (3): id cabang di luar lingkup, nonaktif, atau tidak ada ditolak 422 dengan pesan yang sama tanpa membuat akun', function (string $case) {
    $branchIds = match ($case) {
        'cabang lain' => [$this->branchB->id],
        'campuran' => [$this->branchA->id, $this->branchB->id],
        'cabang nonaktif' => [$this->branchC->id],
        'tidak ada' => [999999],
    };
    $field = $case === 'campuran' ? 'branch_ids.1' : 'branch_ids.0';
    $users = User::query()->count();

    $response = $this->actingAs($this->adminA)->postJson('/admin/doctors', ($this->newDoctor)($branchIds))
        ->assertUnprocessable()->assertJsonValidationErrors([$field => 'Cabang yang dipilih tidak valid.']);

    expect($response->getContent())->not->toContain('Cabang Beta')
        ->and(User::query()->count())->toBe($users)->and(Doctor::query()->count())->toBe(3);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['cabang lain', 'campuran', 'cabang nonaktif', 'tidak ada']);

it('D-628, D-244 (3): Admin tanpa cabang ditolak 403 menambah dokter; pemegang izin langsung non-Admin juga 403', function () {
    $this->actingAs($this->adminNone)->postJson('/admin/doctors', ($this->newDoctor)([$this->branchA->id]))->assertForbidden();
    $this->actingAs($this->holder)->postJson('/admin/doctors', ($this->newDoctor)([$this->branchA->id]))->assertForbidden();

    expect(Doctor::query()->count())->toBe(3);
});

// ---------------------------------------------------------------- cabang praktik (set penuh dalam lingkup)

it('D-628 butir 2: Admin melepas dokter dari cabangnya tanpa menyentuh hubungan dokter itu dengan cabang lain, lalu menghubungkan lagi', function () {
    $this->actingAs($this->adminA)->putJson("/admin/doctors/{$this->doctorBoth->id}/branches", ['branch_ids' => []])->assertRedirect('/admin/doctors');
    expect($this->bothA->refresh()->is_active)->toBeFalse()->and($this->bothB->refresh()->is_active)->toBeTrue();

    $this->putJson("/admin/doctors/{$this->doctorBoth->id}/branches", ['branch_ids' => [$this->branchA->id]])->assertRedirect('/admin/doctors');
    expect($this->bothA->refresh()->is_active)->toBeTrue()->and($this->bothB->refresh()->is_active)->toBeTrue()
        ->and(DoctorBranch::query()->where('doctor_id', $this->doctorBoth->id)->count())->toBe(2);
});

it('D-628 butir 2: dokter yang pasangannya di cabang Admin nonaktif tetap terlihat dan dapat dihubungkan lagi', function () {
    DoctorBranch::query()->where('doctor_id', $this->doctorA->id)->update(['is_active' => false]);

    $this->actingAs($this->adminA)->putJson("/admin/doctors/{$this->doctorA->id}/branches", ['branch_ids' => [$this->branchA->id]])->assertRedirect();

    expect(DoctorBranch::query()->where('doctor_id', $this->doctorA->id)->where('branch_id', $this->branchA->id)->value('is_active'))->toBeTrue();
});

it('D-628, D-244 (3): set cabang praktik dengan id di luar lingkup ditolak 422 tanpa perubahan; dokter yang tidak terlihat 404', function () {
    $this->actingAs($this->adminA);

    $response = $this->putJson("/admin/doctors/{$this->doctorA->id}/branches", ['branch_ids' => [$this->branchA->id, $this->branchB->id]])
        ->assertUnprocessable()->assertJsonValidationErrors(['branch_ids.1' => 'Cabang yang dipilih tidak valid.']);
    expect($response->getContent())->not->toContain('Cabang Beta');
    $this->putJson("/admin/doctors/{$this->doctorB->id}/branches", ['branch_ids' => [$this->branchA->id]])->assertNotFound();
    $this->putJson('/admin/doctors/999999/branches', ['branch_ids' => [$this->branchA->id]])->assertNotFound();

    expect(DoctorBranch::query()->where('doctor_id', $this->doctorA->id)->count())->toBe(1)
        ->and(DoctorBranch::query()->where('doctor_id', $this->doctorB->id)->where('branch_id', $this->branchA->id)->exists())->toBeFalse();
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-222 (1), D-229, D-628: melepas cabang yang masih punya jadwal rutin aktif tetap ditolak untuk Admin tanpa perubahan', function () {
    PracticeSchedule::factory()->create(['doctor_id' => $this->doctorBoth->id, 'branch_id' => $this->branchA->id, 'is_active' => true]);

    $this->actingAs($this->adminA)->putJson("/admin/doctors/{$this->doctorBoth->id}/branches", ['branch_ids' => []])
        ->assertUnprocessable()->assertJsonValidationErrors('branch_ids');

    expect($this->bothA->refresh()->is_active)->toBeTrue();
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-628 butir audit: update_doctor_branches oleh Admin hanya memuat cabang dalam lingkupnya dan hanya tampil di cabang itu', function () {
    $this->actingAs($this->adminA)->putJson("/admin/doctors/{$this->doctorBoth->id}/branches", ['branch_ids' => []])->assertRedirect();

    $log = Activity::query()->where('description', 'update_doctor_branches')->sole();
    expect($log->properties->all())->toEqual([
        'giver_user_id' => $this->adminA->id, 'receiver_user_id' => $this->doctorBoth->user_id,
        'scope' => ['doctor_id' => $this->doctorBoth->id, 'branch_ids' => [$this->branchA->id]],
        'before' => ['branch_ids' => [$this->branchA->id]], 'after' => ['branch_ids' => []],
    ])->and(DB::table('activity_log_branches')->where('activity_log_id', $log->id)->pluck('branch_id')->all())->toBe([$this->branchA->id]);
});

it('D-628: Superadmin tetap mencatat seluruh himpunan cabang dokter di update_doctor_branches', function () {
    $this->actingAs($this->superadmin)->putJson("/admin/doctors/{$this->doctorBoth->id}/branches", ['branch_ids' => [$this->branchA->id]])->assertRedirect();

    $log = Activity::query()->where('description', 'update_doctor_branches')->sole();
    expect($log->properties->all())->toEqual([
        'giver_user_id' => $this->superadmin->id, 'receiver_user_id' => $this->doctorBoth->user_id,
        'scope' => ['doctor_id' => $this->doctorBoth->id],
        'before' => ['branch_ids' => [$this->branchA->id, $this->branchB->id]], 'after' => ['branch_ids' => [$this->branchA->id]],
    ]);
});

// ---------------------------------------------------------------- yang tetap Superadmin

it('D-628: status dokter global tetap hanya Superadmin; Admin cabang 403 walau dokter terlihat', function () {
    $this->actingAs($this->adminA)->patchJson("/admin/doctors/{$this->doctorA->id}/status", ['is_active' => false])->assertForbidden();

    expect($this->doctorA->refresh()->is_active)->toBeTrue();
    $this->assertDatabaseCount('activity_log', 0);
});

// ---------------------------------------------------------------- props halaman

it('D-628: props admin/doctors — can_create untuk Admin dan Superadmin, can_manage_all hanya Superadmin, pilihan cabang Admin hanya yang dipegang dan aktif', function () {
    $this->actingAs($this->adminA)->get('/admin/doctors')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('can_create', true)->where('can_manage_all', false)->where('can_invite', true)
        ->where('branches', [['id' => $this->branchA->id, 'name' => 'Cabang Alpha']]));
    $this->actingAs($this->adminAB)->get('/admin/doctors')->assertInertia(fn (Assert $page) => $page
        ->where('branches', [['id' => $this->branchA->id, 'name' => 'Cabang Alpha'], ['id' => $this->branchB->id, 'name' => 'Cabang Beta']]));
    $this->actingAs($this->superadmin)->get('/admin/doctors')->assertInertia(fn (Assert $page) => $page
        ->where('can_create', true)->where('can_manage_all', true)->where('can_invite', false)->has('branches', 2));
});

it('D-628: jumlah query daftar dokter Admin tetap saat dokter bertambah (tanpa N+1)', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->adminA)->get('/admin/doctors')->assertOk();
        $total = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $total;
    };
    $count();
    $few = $count();
    foreach (range(1, 6) as $unused) {
        DoctorBranch::factory()->create(['doctor_id' => Doctor::factory()->create()->id, 'branch_id' => $this->branchA->id]);
    }

    expect($count())->toBe($few);
});
