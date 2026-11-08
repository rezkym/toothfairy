<?php

use App\Enums\AssignmentStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\User;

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

it('ACCESS-07: role tanpa kepemilikan dokter atau assignment tidak mendapat scope praktik', function (?string $role) {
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

it('03 §4, D-82: superadmin mendapat scope operasional termasuk praktik nonaktif untuk pemulihan', function (bool $isActive) {
    $superadmin = User::factory()->create();
    $superadmin->assignRole('superadmin');
    DoctorBranch::query()->update(['is_active' => $isActive]);
    Branch::query()->update(['is_active' => $isActive]);

    expect($superadmin->canOperatePractice($this->firstDoctor, $this->firstBranch))->toBeTrue()
        ->and($superadmin->canOperatePractice($this->secondDoctor, $this->secondBranch))->toBeTrue()
        ->and($superadmin->canOperatePractice($this->firstDoctor, $this->secondBranch))->toBeTrue()
        ->and($superadmin->canOperatePractice($this->secondDoctor, $this->firstBranch))->toBeTrue();
})->with(['aktif' => true, 'nonaktif' => false]);
