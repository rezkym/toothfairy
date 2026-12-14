<?php

use App\Enums\AssignmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Consent;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\ScheduleException;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Visit;
use Inertia\Testing\AssertableInertia as Assert;

it('TC-11, D-90: daftar dan ubah jadwal dibatasi pasangan dokter cabang tanpa kebocoran silang', function () {
    SystemSetting::factory()->create(['key' => 'default_session_capacity', 'value' => 5]);
    $schedules = [];
    foreach ([$this->firstDoctor, $this->secondDoctor] as $doctor) {
        foreach ([$this->firstBranch, $this->secondBranch] as $branch) {
            DoctorBranch::query()->firstOrCreate(['doctor_id' => $doctor->id, 'branch_id' => $branch->id], ['is_active' => true]);
            $schedules[] = PracticeSchedule::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
            ScheduleException::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
        }
    }
    $assistant = User::factory()->assistantOf($this->firstDoctor, $this->firstBranch)->withCurrentConsent()->create();
    DoctorAssistantAssignment::factory()->create([
        'assistant_user_id' => $assistant->id, 'doctor_id' => $this->secondDoctor->id, 'branch_id' => $this->secondBranch->id,
        'status' => AssignmentStatus::Active,
    ]);
    $this->actingAs($assistant)->get(route('staff.schedules.index'))->assertInertia(fn (Assert $page) => $page
        ->component('staff/schedules/index')->has('practiceSchedules.data', 2)->has('scheduleExceptions.data', 2)
        ->where('practiceSchedules.data.0.id', $schedules[0]->id)->where('practiceSchedules.data.1.id', $schedules[3]->id)
        ->has('doctors', 2)->has('doctors.0.branches', 1)->has('doctors.1.branches', 1));
    foreach ([$schedules[1], $schedules[2]] as $outside) {
        $this->patch(route('staff.schedules.update', $outside), ['is_active' => false])->assertNotFound();
        expect($outside->refresh()->is_active)->toBeTrue();
    }
    $owner = $this->firstDoctor->user()->sole();
    Consent::factory()->create(['user_id' => $owner->id, 'consent_text_id' => Consent::query()->where('user_id', $assistant->id)->sole()->consent_text_id]);
    $this->actingAs($owner)->get(route('staff.schedules.index'))->assertInertia(fn (Assert $page) => $page
        ->component('staff/schedules/index')->has('practiceSchedules.data', 2)->has('doctors', 1));
    $this->patch(route('staff.schedules.update', $schedules[3]), ['is_active' => false])->assertNotFound();
    $this->assertDatabaseCount('activity_log', 0);
});

beforeEach(function () {
    $this->firstDoctor = Doctor::factory()->create();
    $this->secondDoctor = Doctor::factory()->create();
    $this->firstBranch = Branch::factory()->create();
    $this->secondBranch = Branch::factory()->create();

    DoctorBranch::factory()->create([
        'doctor_id' => $this->firstDoctor->id,
        'branch_id' => $this->firstBranch->id,
    ]);
    DoctorBranch::factory()->create([
        'doctor_id' => $this->secondDoctor->id,
        'branch_id' => $this->secondBranch->id,
    ]);
});

it('TC-11, ACCESS-07/11: dokter hanya mengoperasikan praktik sendiri dengan atau tanpa asisten', function (bool $hasAssistant) {
    if ($hasAssistant) {
        User::factory()->assistantOf($this->firstDoctor, $this->firstBranch)->create();
    }

    $firstUser = $this->firstDoctor->user()->firstOrFail();
    $secondUser = $this->secondDoctor->user()->firstOrFail();

    expect($firstUser->canOperatePractice($this->firstDoctor, $this->firstBranch))->toBeTrue()
        ->and($firstUser->canOperatePractice($this->firstDoctor, $this->secondBranch))->toBeFalse()
        ->and($firstUser->canOperatePractice($this->secondDoctor, $this->firstBranch))->toBeFalse()
        ->and($firstUser->canOperatePractice($this->secondDoctor, $this->secondBranch))->toBeFalse()
        ->and($secondUser->canOperatePractice($this->secondDoctor, $this->secondBranch))->toBeTrue()
        ->and($secondUser->canOperatePractice($this->secondDoctor, $this->firstBranch))->toBeFalse()
        ->and($secondUser->canOperatePractice($this->firstDoctor, $this->firstBranch))->toBeFalse()
        ->and($secondUser->canOperatePractice($this->firstDoctor, $this->secondBranch))->toBeFalse();
})->with(['tanpa asisten' => false, 'dengan asisten' => true]);

it('TC-11, ACCESS-07: asisten hanya mengoperasikan pasangan dokter dan cabang assignment aktifnya', function () {
    DoctorBranch::factory()->create([
        'doctor_id' => $this->firstDoctor->id,
        'branch_id' => $this->secondBranch->id,
    ]);
    DoctorBranch::factory()->create([
        'doctor_id' => $this->secondDoctor->id,
        'branch_id' => $this->firstBranch->id,
    ]);
    $firstAssistant = User::factory()->assistantOf($this->firstDoctor, $this->firstBranch)->create();
    $secondAssistant = User::factory()->assistantOf($this->secondDoctor, $this->secondBranch)->create();

    expect($firstAssistant->canOperatePractice($this->firstDoctor, $this->firstBranch))->toBeTrue()
        ->and($firstAssistant->canOperatePractice($this->firstDoctor, $this->secondBranch))->toBeFalse()
        ->and($firstAssistant->canOperatePractice($this->secondDoctor, $this->firstBranch))->toBeFalse()
        ->and($firstAssistant->canOperatePractice($this->secondDoctor, $this->secondBranch))->toBeFalse()
        ->and($secondAssistant->canOperatePractice($this->secondDoctor, $this->secondBranch))->toBeTrue()
        ->and($secondAssistant->canOperatePractice($this->secondDoctor, $this->firstBranch))->toBeFalse()
        ->and($secondAssistant->canOperatePractice($this->firstDoctor, $this->firstBranch))->toBeFalse()
        ->and($secondAssistant->canOperatePractice($this->firstDoctor, $this->secondBranch))->toBeFalse();
});

it('ACCESS-04/07: asisten dapat mengoperasikan beberapa praktik yang ditugaskan kepadanya', function () {
    $assistant = User::factory()->assistantOf($this->firstDoctor, $this->firstBranch)->create();
    DoctorAssistantAssignment::factory()->create([
        'assistant_user_id' => $assistant->id,
        'doctor_id' => $this->secondDoctor->id,
        'branch_id' => $this->secondBranch->id,
        'status' => AssignmentStatus::Active,
        'configured_at' => now(),
    ]);

    expect($assistant->canOperatePractice($this->firstDoctor, $this->firstBranch))->toBeTrue()
        ->and($assistant->canOperatePractice($this->secondDoctor, $this->secondBranch))->toBeTrue()
        ->and($assistant->canOperatePractice($this->firstDoctor, $this->secondBranch))->toBeFalse()
        ->and($assistant->canOperatePractice($this->secondDoctor, $this->firstBranch))->toBeFalse();
});

it('D-82: dokter dan asisten ditolak ketika relasi praktik dinonaktifkan tanpa izin lama tersimpan', function (bool $isAssistant) {
    $user = $isAssistant
        ? User::factory()->assistantOf($this->firstDoctor, $this->firstBranch)->create()
        : $this->firstDoctor->user()->firstOrFail();
    $this->firstDoctor->load('branches');

    expect($user->canOperatePractice($this->firstDoctor, $this->firstBranch))->toBeTrue();

    DoctorBranch::query()
        ->where('doctor_id', $this->firstDoctor->id)
        ->where('branch_id', $this->firstBranch->id)
        ->update(['is_active' => false]);

    expect($user->canOperatePractice($this->firstDoctor, $this->firstBranch))->toBeFalse();
})->with(['dokter' => false, 'asisten' => true]);

it('D-82: dokter dan asisten ditolak ketika cabang dinonaktifkan meskipun model argumen masih aktif', function (bool $isAssistant) {
    $user = $isAssistant
        ? User::factory()->assistantOf($this->firstDoctor, $this->firstBranch)->create()
        : $this->firstDoctor->user()->firstOrFail();

    expect($user->canOperatePractice($this->firstDoctor, $this->firstBranch))->toBeTrue();

    Branch::query()->whereKey($this->firstBranch->id)->update(['is_active' => false]);

    expect($user->canOperatePractice($this->firstDoctor, $this->firstBranch))->toBeFalse();
})->with(['dokter' => false, 'asisten' => true]);

it('D-82: assignment aktif tidak membuka praktik tanpa relasi dokter di cabang itu', function () {
    $assistant = User::factory()->assistantOf($this->firstDoctor, $this->secondBranch)->create();

    expect($assistant->canOperatePractice($this->firstDoctor, $this->secondBranch))->toBeFalse();
});

it('ACCESS-05/06, D-82: perubahan assignment menjadi belum dikonfigurasi atau dicabut langsung menutup akses', function (AssignmentStatus $status) {
    $assistant = User::factory()->assistantOf($this->firstDoctor, $this->firstBranch)->create();

    expect($assistant->canOperatePractice($this->firstDoctor, $this->firstBranch))->toBeTrue();

    DoctorAssistantAssignment::query()
        ->where('assistant_user_id', $assistant->id)
        ->where('doctor_id', $this->firstDoctor->id)
        ->where('branch_id', $this->firstBranch->id)
        ->update(['status' => $status]);

    expect($assistant->canOperatePractice($this->firstDoctor, $this->firstBranch))->toBeFalse();
})->with([AssignmentStatus::PendingConfiguration, AssignmentStatus::Revoked]);

// D-244 (4): dataset `admin` di sini = Admin TANPA cabang (tidak ada baris admin_branches) → tetap false; Admin ber-cabang diuji di AdminBranchScopeTest.
it('ACCESS-07: role tanpa kepemilikan dokter atau assignment (termasuk Admin tanpa cabang) tidak mendapat scope praktik', function (?string $role) {
    User::factory()->assistantOf($this->firstDoctor, $this->firstBranch)->create();
    $user = User::factory()->create();

    if ($role !== null) {
        $user->assignRole($role);
    }

    expect($user->canOperatePractice($this->firstDoctor, $this->firstBranch))->toBeFalse()
        ->and($user->canOperatePractice($this->secondDoctor, $this->secondBranch))->toBeFalse();
})->with(['patient', 'assistant', 'admin', null]);

it('ACCESS-07: assignment tidak memberi akses kepada akun yang bukan lagi asisten', function () {
    $assistant = User::factory()->assistantOf($this->firstDoctor, $this->firstBranch)->create();
    $assistant->removeRole('assistant');

    expect($assistant->canOperatePractice($this->firstDoctor, $this->firstBranch))->toBeFalse();
});

it('domains/02-access-organization/backend.md §4.1, D-82: superadmin mendapat scope operasional termasuk praktik nonaktif untuk pemulihan', function (bool $isActive) {
    $superadmin = User::factory()->create();
    $superadmin->assignRole('superadmin');
    DoctorBranch::query()->update(['is_active' => $isActive]);
    Branch::query()->update(['is_active' => $isActive]);

    expect($superadmin->canOperatePractice($this->firstDoctor, $this->firstBranch))->toBeTrue()
        ->and($superadmin->canOperatePractice($this->secondDoctor, $this->secondBranch))->toBeTrue()
        ->and($superadmin->canOperatePractice($this->firstDoctor, $this->secondBranch))->toBeTrue()
        ->and($superadmin->canOperatePractice($this->secondDoctor, $this->firstBranch))->toBeTrue();
})->with(['aktif' => true, 'nonaktif' => false]);

// D-511, D-582: praktik sah bila pasangan, dokter, dan cabang aktif; dokter nonaktif menutup praktiknya di semua jalur.
it('D-511, domains/02-access-organization/spec-aturan-operasional.md §4.5 butir 3: dokter nonaktif menutup praktik bagi dokter pemilik, asisten, dan Admin pemegang cabang, aktif lagi membukanya', function (string $actor) {
    $user = match ($actor) {
        'dokter pemilik' => $this->firstDoctor->user()->firstOrFail(),
        'asisten' => User::factory()->assistantOf($this->firstDoctor, $this->firstBranch)->create(),
        'Admin pemegang cabang' => User::factory()->adminOf($this->firstBranch)->create(),
    };
    $operableByScope = fn (): bool => DoctorBranch::query()->operableBy($user)
        ->where('doctor_id', $this->firstDoctor->id)->where('branch_id', $this->firstBranch->id)->exists();

    expect($user->canOperatePractice($this->firstDoctor, $this->firstBranch))->toBeTrue()->and($operableByScope())->toBeTrue();

    Doctor::query()->whereKey($this->firstDoctor->id)->update(['is_active' => false]);

    // Model argumen masih aktif: predikat wajib membaca status dokter dari database, sama dengan scope.
    expect($this->firstDoctor->is_active)->toBeTrue()
        ->and($user->canOperatePractice($this->firstDoctor, $this->firstBranch))->toBeFalse()
        ->and($operableByScope())->toBeFalse();

    Doctor::query()->whereKey($this->firstDoctor->id)->update(['is_active' => true]);

    expect($user->canOperatePractice($this->firstDoctor, $this->firstBranch))->toBeTrue()->and($operableByScope())->toBeTrue();
})->with(['dokter pemilik', 'asisten', 'Admin pemegang cabang']);

it('D-511, D-82: Superadmin tetap mengoperasikan praktik dokter nonaktif untuk pemulihan operasional', function () {
    $superadmin = User::factory()->create();
    $superadmin->assignRole('superadmin');
    Doctor::query()->whereKey($this->firstDoctor->id)->update(['is_active' => false]);

    expect($superadmin->canOperatePractice($this->firstDoctor, $this->firstBranch))->toBeTrue();
});

it('D-511, D-582: dokter nonaktif menutup kunjungan dan lampiran dalam scope klinis asisten, dokter pemilik tetap membacanya, aktif lagi membuka kembali', function () {
    $session = AppointmentSession::factory()->create(['doctor_id' => $this->firstDoctor->id, 'branch_id' => $this->firstBranch->id]);
    $visit = Visit::factory()->for(Appointment::factory()->for($session, 'session'))->create();
    $assistant = User::factory()->assistantOf($this->firstDoctor, $this->firstBranch)->create();
    $owner = $this->firstDoctor->user()->firstOrFail();
    $visibleTo = fn (User $user): array => [
        Visit::query()->clinicallyViewableBy($user)->pluck('visits.id')->all(),
        Visit::query()->filesManageableBy($user)->pluck('visits.id')->all(),
    ];

    expect($visibleTo($assistant))->toBe([[$visit->id], [$visit->id]])->and($visibleTo($owner))->toBe([[$visit->id], [$visit->id]]);

    Doctor::query()->whereKey($this->firstDoctor->id)->update(['is_active' => false]);

    expect($visibleTo($assistant))->toBe([[], []])->and($visibleTo($owner))->toBe([[$visit->id], [$visit->id]]);

    Doctor::query()->whereKey($this->firstDoctor->id)->update(['is_active' => true]);

    expect($visibleTo($assistant))->toBe([[$visit->id], [$visit->id]]);
});
