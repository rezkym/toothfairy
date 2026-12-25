<?php

use App\Enums\AssignmentStatus;
use App\Enums\InviteStatus;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorAssistantInvite;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\PairedSaves;

/**
 * D-1065. Bila satu simpanan memegang praktik atau penugasan dan lawannya memegang dokter,
 * keduanya bisa saling menunggu dan MySQL membatalkan salah satunya. Penanda mempertemukan
 * kedua proses tepat sesudah kunci diambil.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 00:30:00', 'UTC'));
    expect(app()->environment())->toBe('testing')->and(DB::connection()->getDriverName())->toBe('mysql')
        ->and(DB::connection()->getDatabaseName())->toBe('toothfairy_poli_gigi_testing');
    $owner = User::factory()->create(['name' => 'Sari']);
    $this->doctor = Doctor::factory()->create(['user_id' => $owner->id, 'display_name' => 'drg. Sari']);
    $admin = User::factory()->primarySuperadmin()->create(['name' => 'Superadmin']);
    $rani = User::factory()->create(['name' => 'Rani']);
    $tono = User::factory()->create(['name' => 'Tono']);
    $tono->assignRole('assistant');
    $branch = fn (string $name): Branch => Branch::factory()->withOpeningHours('07:00', '21:00')
        ->create(['name' => $name, 'timezone' => 'Asia/Jakarta', 'is_active' => true]);
    $padang = $branch('Padang');
    $bukittinggi = $branch('Bukittinggi');
    $solok = $branch('Solok');
    $doctor = ['doctor_id' => $this->doctor->id];
    $practice = $doctor + ['branch_id' => $padang->id];
    $this->padang = DoctorBranch::factory()->create($practice);
    $this->bukittinggi = DoctorBranch::factory()->create($doctor + ['branch_id' => $bukittinggi->id]);
    $this->solok = $doctor + ['branch_id' => $solok->id, 'is_active' => true];
    $this->assignment = DoctorAssistantAssignment::factory()->create($practice + ['assistant_user_id' => $rani->id]);
    $this->invite = DoctorAssistantInvite::factory()->create($practice + ['code_hash' => hash('sha256', 'ABCDEFG2')]);
    $this->tonoPractice = $practice + ['assistant_user_id' => $tono->id];

    $this->update = ['update-branches', $admin->id, $doctor + ['branch_ids' => [$padang->id, $bukittinggi->id, $solok->id]]];
    $this->replace = ['update-branches', $admin->id, $doctor + ['branch_ids' => [$padang->id, $solok->id]]];
    $this->disablePadang = ['practice-status', $admin->id, $practice];
    $this->disableBukittinggi = ['practice-status', $admin->id, $doctor + ['branch_id' => $bukittinggi->id]];
    $this->accept = ['accept-invite', $tono->id, ['code' => 'ABCDEFG2']];
    $this->create = ['create-invite', $owner->id, ['branch_id' => $padang->id, 'valid_days' => 7]];
    $this->revoke = ['revoke-assignment', $owner->id, ['assignment_id' => $this->assignment->id]];
    $this->onboarding = ['onboarding', $rani->id, ['assignment_id' => $this->assignment->id, 'attributes' => [
        'late_after_minutes' => 15, 'late_tolerance_confirmed' => true, 'schedules_confirmed' => true,
        'practice_schedules' => [[
            'day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '11:00',
            'session_duration_minutes' => 60, 'default_capacity' => 5,
        ]],
    ]]];
});

function runPracticeSaves(array $holder, array $rival): array
{
    $query = $holder[0] === 'revoke-assignment'
        ? '/from `doctor_assistant_assignments` .*for update$/'
        : '/from `doctor_branches` .*for update$/';
    $results = (new PairedSaves)->run($holder, $rival, $query, '/from `doctors` .*for update$/');
    expect($results['holder']['accepted'])->toBeTrue();

    return $results['rival'];
}

function assertPracticeAdded(array $solok, string $action): void
{
    expect(DoctorBranch::query()->where($solok)->exists())->toBeTrue()
        ->and(Activity::query()->where('description', $action)->count())->toBe(1)
        ->and(Activity::query()->where('description', 'update_doctor_branches')->count())->toBe(1);
}

it('D-1065 pengaturan awal Rani dan penambahan cabang berhasil bersama', function () {
    expect(runPracticeSaves($this->onboarding, $this->update)['accepted'])->toBeTrue()
        ->and($this->assignment->refresh()->status)->toBe(AssignmentStatus::Active);
    assertPracticeAdded($this->solok, 'complete_assignment_onboarding');
})->repeat(3);

it('D-1065 Tono menerima undangan saat cabang ditambahkan', function () {
    expect(runPracticeSaves($this->accept, $this->update)['accepted'])->toBeTrue()
        ->and(DoctorAssistantAssignment::query()->where($this->tonoPractice)->sole()->status)->toBe(AssignmentStatus::PendingConfiguration)
        ->and($this->invite->refresh()->status)->toBe(InviteStatus::Accepted)
        ->and($this->invite->used_count)->toBe(1);
    assertPracticeAdded($this->solok, 'accept_assistant_invite');
})->repeat(3);

it('D-1065 Sari membuat satu undangan saat cabang ditambahkan', function () {
    expect(runPracticeSaves($this->create, $this->update)['accepted'])->toBeTrue()
        ->and(DoctorAssistantInvite::query()->whereKeyNot($this->invite->id)->count())->toBe(1);
    assertPracticeAdded($this->solok, 'create_assistant_invite');
})->repeat(3);

it('D-1065 penonaktifan Bukittinggi dan perubahan cabang berhasil bersama', function () {
    expect(runPracticeSaves($this->disableBukittinggi, $this->replace)['accepted'])->toBeTrue()
        ->and($this->padang->refresh()->is_active)->toBeTrue()
        ->and($this->bukittinggi->refresh()->is_active)->toBeFalse();
    assertPracticeAdded($this->solok, 'update_doctor_branch_status');
})->repeat(3);

it('D-1065 pencabutan penugasan mencegah pengaturan awal Rani', function () {
    $result = runPracticeSaves($this->revoke, $this->onboarding);
    expect($result['accepted'])->toBeFalse()->and($result['errors'])->toHaveKey('assignment')
        ->and($this->assignment->refresh()->status)->toBe(AssignmentStatus::Revoked)
        ->and($this->doctor->refresh()->late_after_minutes)->toBeNull()
        ->and(PracticeSchedule::count())->toBe(0)->and(AppointmentSession::count())->toBe(0);
})->repeat(3);

// Ketiga penjaga sudah hijau pada kode lama. Membalik hanya satu jalur membuatnya saling menunggu.
it('D-1065 penjaga penerimaan undangan Tono bersama pengaturan awal Rani', function () {
    expect(runPracticeSaves($this->accept, $this->onboarding)['accepted'])->toBeTrue();
})->repeat(3);

it('D-1065 penjaga pembuatan undangan bersama pengaturan awal Rani', function () {
    expect(runPracticeSaves($this->create, $this->onboarding)['accepted'])->toBeTrue();
})->repeat(3);

it('D-1065 penjaga penonaktifan Padang menolak pengaturan awal Rani', function () {
    $result = runPracticeSaves($this->disablePadang, $this->onboarding);
    expect($result['accepted'])->toBeFalse()->and($result['errors'])->toBe(['authorization' => 404])
        ->and($this->padang->refresh()->is_active)->toBeFalse()
        ->and($this->assignment->refresh()->status)->toBe(AssignmentStatus::PendingConfiguration)
        ->and(PracticeSchedule::count())->toBe(0)->and(AppointmentSession::count())->toBe(0);
})->repeat(3);
