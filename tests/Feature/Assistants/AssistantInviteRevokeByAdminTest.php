<?php

use App\Enums\InviteStatus;
use App\Models\Branch;
use App\Models\DoctorAssistantInvite;
use App\Models\DoctorBranch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Spatie\Activitylog\Models\Activity;

/*
| MT-T10.5-01 (jalur M11, D-249; D-241 butir 1, D-242 butir 5, D-83, ACCESS-03, TC-36): pembatalan undangan asisten oleh dokter
| pemilik, Admin yang memegang cabang undangan, dan Superadmin; membuat undangan tetap hanya dokter pemilik; aturan undangan
| (tertunda, belum kedaluwarsa, belum habis) dan audit tetap, dengan pelaku sebagai causer.
*/
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-08 12:00:00', 'UTC'));
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor;
    $this->branch = Branch::factory()->create();
    $this->otherBranch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->otherBranch->id]);
    $this->invite = DoctorAssistantInvite::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'created_by_user_id' => $this->owner->id,
    ]);
    $this->actor = function (string $key): User {
        return match ($key) {
            'owner' => $this->owner,
            'admin-cabang' => User::factory()->adminOf($this->branch)->withCurrentConsent()->create(),
            'superadmin' => tap(User::factory()->withCurrentConsent()->create(), fn (User $user) => $user->assignRole('superadmin')),
        };
    };
});

it('D-241 butir 1, D-242 butir 5: dokter pemilik, Admin pemegang cabang undangan, dan Superadmin mencabut undangan; status Revoked tanpa hapus', function (string $who) {
    $actor = ($this->actor)($who);

    $this->actingAs($actor)->from('/halaman-asal')->delete(route('staff.assistant-invites.destroy', $this->invite))->assertRedirect()->assertSessionHasNoErrors();

    expect($this->invite->refresh()->status)->toBe(InviteStatus::Revoked)->and($this->invite->used_count)->toBe(0)
        ->and(DoctorAssistantInvite::query()->count())->toBe(1);
})->with(['owner', 'admin-cabang', 'superadmin']);

it('D-241 butir 1: pengalihan sesudah batal — dokter ke staff/assistants; Admin dan Superadmin kembali ke halaman asal', function () {
    $other = DoctorAssistantInvite::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);

    $this->actingAs($this->owner)->from('/halaman-asal')->delete(route('staff.assistant-invites.destroy', $this->invite))->assertRedirect('/staff/assistants');
    $this->actingAs(($this->actor)('admin-cabang'))->from('/admin/doctors')->delete(route('staff.assistant-invites.destroy', $other))->assertRedirect('/admin/doctors');
});

it('D-83: audit mencatat PELAKU (Admin/Superadmin sebagai causer), pembuat undangan sebagai giver, scope.branch_id ada', function (string $who) {
    $actor = ($this->actor)($who);

    $this->actingAs($actor)->delete(route('staff.assistant-invites.destroy', $this->invite))->assertRedirect();

    $log = Activity::query()->sole();
    expect($log->log_name)->toBe('access')->and($log->description)->toBe('revoke_assistant_invite')
        ->and($log->causer_id)->toBe($actor->id)->and($log->subject_id)->toBe($this->invite->id)
        ->and($log->properties->get('giver_user_id'))->toBe($this->owner->id)
        ->and($log->properties->get('scope'))->toEqual(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'invite_id' => $this->invite->id, 'assignment_id' => null])
        ->and($log->properties->get('after'))->toBe(['status' => 'revoked']);
})->with(['owner', 'admin-cabang', 'superadmin']);

it('D-242 butir 5, TC-36: Admin cabang LAIN dan dokter lain mendapat 404; Admin tanpa cabang, asisten, pasien 403 — tanpa perubahan atau audit', function (string $who) {
    $actor = match ($who) {
        'admin-cabang-lain' => User::factory()->adminOf($this->otherBranch)->withCurrentConsent()->create(),
        'dokter-lain' => User::factory()->doctor()->withCurrentConsent()->create(),
        'admin-tanpa-cabang' => tap(User::factory()->withCurrentConsent()->create(), fn (User $user) => $user->assignRole('admin')),
        'asisten' => tap(User::factory()->withCurrentConsent()->create(), fn (User $user) => $user->assignRole('assistant')),
        'pasien' => tap(User::factory()->withCurrentConsent()->create(), fn (User $user) => $user->assignRole('patient')),
        'pemegang-izin-pasien' => tap(User::factory()->withCurrentConsent()->create(), fn (User $user) => $user->assignRole('patient')->givePermissionTo('assistants.manage')),
    };
    $before = $this->invite->refresh()->getRawOriginal();

    $response = $this->actingAs($actor)->delete(route('staff.assistant-invites.destroy', $this->invite));

    in_array($who, ['admin-cabang-lain', 'dokter-lain'], true) ? $response->assertNotFound() : $response->assertForbidden();
    expect($this->invite->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['admin-cabang-lain', 'dokter-lain', 'admin-tanpa-cabang', 'asisten', 'pasien', 'pemegang-izin-pasien']);

it('D-83: aturan undangan tetap bagi semua pelaku — hanya tertunda, belum kedaluwarsa, belum habis', function (string $who, string $kind) {
    match ($kind) {
        'accepted' => $this->invite->update(['status' => InviteStatus::Accepted]),
        'revoked' => $this->invite->update(['status' => InviteStatus::Revoked]),
        'waktu' => $this->invite->update(['expires_at' => now()]),
        'habis' => $this->invite->update(['used_count' => $this->invite->max_uses]),
    };
    $before = $this->invite->refresh()->getRawOriginal();

    $this->actingAs(($this->actor)($who))->from('/halaman-asal')->delete(route('staff.assistant-invites.destroy', $this->invite))
        ->assertRedirect('/halaman-asal')->assertSessionHasErrors(['invite' => 'Undangan ini tidak dapat dicabut.']);

    expect($this->invite->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    'admin accepted' => ['admin-cabang', 'accepted'], 'admin revoked' => ['admin-cabang', 'revoked'], 'superadmin waktu' => ['superadmin', 'waktu'], 'superadmin habis' => ['superadmin', 'habis'],
]);

it('D-83, D-241 butir 1: MEMBUAT undangan tetap hanya dokter pemilik (Admin cabang dan Superadmin 403)', function (string $who) {
    $this->actingAs(($this->actor)($who))->postJson(route('staff.assistant-invites.store'), ['branch_id' => $this->branch->id])->assertForbidden();

    $this->assertDatabaseCount('activity_log', 0);
    expect(DoctorAssistantInvite::query()->count())->toBe(1);
})->with(['admin-cabang', 'superadmin']);
