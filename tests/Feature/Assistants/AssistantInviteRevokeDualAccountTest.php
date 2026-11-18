<?php

use App\Enums\InviteStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantInvite;
use App\Models\DoctorBranch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Spatie\Activitylog\Models\Activity;

/*
| MT-T11.10-01 (jalur M11, D-251 butir 1; D-242 butir 5, D-244, D-249): akun ganda Admin (cabang A) + dokter X boleh membatalkan
| undangan dokter Y di cabang yang ia pegang sebagai Admin; di luar cabangnya 404; undangan miliknya sebagai dokter tetap boleh.
*/
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-18 12:00:00', 'UTC'));
    $this->branchA = Branch::factory()->create();
    $this->branchB = Branch::factory()->create();
    $this->dual = User::factory()->doctor()->adminOf($this->branchA)->withCurrentConsent()->create();
    $this->doctorY = Doctor::factory()->create();
    foreach ([$this->branchA, $this->branchB] as $branch) {
        DoctorBranch::factory()->create(['doctor_id' => $this->doctorY->id, 'branch_id' => $branch->id]);
        DoctorBranch::factory()->create(['doctor_id' => $this->dual->doctor->id, 'branch_id' => $branch->id]);
    }
    $this->inviteFor = fn (Doctor $doctor, Branch $branch, array $attributes = []) => DoctorAssistantInvite::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, ...$attributes,
    ]);
});

it('D-251 butir 1: akun ganda membatalkan undangan dokter Y di cabang A — status Revoked, audit mencatat pelaku, kembali ke halaman asal', function () {
    $invite = ($this->inviteFor)($this->doctorY, $this->branchA);

    $this->actingAs($this->dual)->from('/admin/doctors')->delete(route('staff.assistant-invites.destroy', $invite))
        ->assertRedirect('/admin/doctors')->assertSessionHasNoErrors();

    expect($invite->refresh()->status)->toBe(InviteStatus::Revoked);
    $log = Activity::query()->sole();
    expect($log->description)->toBe('revoke_assistant_invite')->and($log->causer_id)->toBe($this->dual->id)
        ->and($log->subject_id)->toBe($invite->id)
        ->and($log->properties->get('scope'))->toEqual(['doctor_id' => $this->doctorY->id, 'branch_id' => $this->branchA->id, 'invite_id' => $invite->id, 'assignment_id' => null]);
});

it('D-242 butir 5, D-251: akun ganda terhadap undangan dokter Y di cabang B (bukan cabangnya) mendapat 404 tanpa perubahan atau audit', function () {
    $invite = ($this->inviteFor)($this->doctorY, $this->branchB);
    $before = $invite->refresh()->getRawOriginal();

    $this->actingAs($this->dual)->delete(route('staff.assistant-invites.destroy', $invite))->assertNotFound();

    expect($invite->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-251: undangan miliknya sendiri sebagai dokter X tetap boleh dibatalkan, juga di cabang yang tidak ia pegang; kembali ke staff/assistants', function (string $branchKey) {
    $invite = ($this->inviteFor)($this->dual->doctor, $this->{$branchKey}, ['created_by_user_id' => $this->dual->id]);

    $this->actingAs($this->dual)->from('/halaman-asal')->delete(route('staff.assistant-invites.destroy', $invite))->assertRedirect('/staff/assistants');

    expect($invite->refresh()->status)->toBe(InviteStatus::Revoked);
})->with(['branchA', 'branchB']);

it('D-83: aturan undangan tetap bagi akun ganda — undangan dokter Y yang sudah diterima tidak dapat dicabut', function () {
    $invite = ($this->inviteFor)($this->doctorY, $this->branchA, ['status' => InviteStatus::Accepted]);

    $this->actingAs($this->dual)->from('/admin/doctors')->delete(route('staff.assistant-invites.destroy', $invite))
        ->assertRedirect('/admin/doctors')->assertSessionHasErrors(['invite' => 'Undangan ini tidak dapat dicabut.']);

    expect($invite->refresh()->status)->toBe(InviteStatus::Accepted);
});

it('D-251, D-244 butir 3: role admin tanpa baris cabang yang juga dokter tidak mendapat hak Admin — undangan dokter Y 404 seperti dokter lain', function () {
    $user = User::factory()->doctor()->withCurrentConsent()->create();
    $user->assignRole('admin');
    $invite = ($this->inviteFor)($this->doctorY, $this->branchA);

    // Akun yang juga dokter bukan "Admin tanpa cabang" (D-244 butir 3), jadi tidak ditolak Gate::before; tanpa cabang ia diperlakukan sebagai dokter lain.
    $this->actingAs($user)->delete(route('staff.assistant-invites.destroy', $invite))->assertNotFound();

    expect($invite->refresh()->status)->toBe(InviteStatus::Pending);
});

it('D-251: daftar undangan dokter Y untuk akun ganda hanya cabang A, dengan can_revoke true', function () {
    $a = ($this->inviteFor)($this->doctorY, $this->branchA, ['expires_at' => now()->addDays(3)]);
    ($this->inviteFor)($this->doctorY, $this->branchB, ['expires_at' => now()->addDays(3)]);

    $this->actingAs($this->dual)->getJson(route('admin.doctors.assistant-invites.index', $this->doctorY))->assertOk()
        ->assertJsonCount(1, 'invites')->assertJsonPath('invites.0.id', $a->id)->assertJsonPath('invites.0.can_revoke', true);
});
