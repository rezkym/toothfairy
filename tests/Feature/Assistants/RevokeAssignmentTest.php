<?php

use App\Actions\Assistants\AcceptAssistantInvite;
use App\Actions\Assistants\RevokeAssignment;
use App\Enums\AssignmentStatus;
use App\Enums\DelegationStatus;
use App\Enums\InviteStatus;
use App\Models\Branch;
use App\Models\Consent;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorAssistantInvite;
use App\Models\DoctorBranch;
use App\Models\MedicalEditDelegation;
use App\Models\PracticeSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-08 12:00:00', 'UTC'));
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->branch = Branch::factory()->create();
    $this->practice = DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $this->assignment = DoctorAssistantAssignment::query()->sole();
    $this->url = '/staff/assistant-assignments/'.$this->assignment->id;
});

it('ACCESS-06, D-86: dokter mencabut assignment dengan audit whitelist toast dan riwayat tetap', function (AssignmentStatus $status) {
    $invite = DoctorAssistantInvite::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'status' => InviteStatus::Accepted, 'used_count' => 1,
    ]);
    $configuredAt = $status === AssignmentStatus::Active ? now()->subDay() : null;
    $this->assignment->update([
        'status' => $status, 'configured_at' => $configuredAt, 'doctor_assistant_invite_id' => $invite->id,
    ]);
    $createdAt = $this->assignment->created_at->toISOString();
    $inviteBefore = $invite->refresh()->getRawOriginal();
    $this->actingAs($this->owner)->delete($this->url, [
        'doctor_id' => 999, 'branch_id' => 999, 'assistant_user_id' => $this->owner->id,
        'status' => 'active', 'configured_at' => null, 'revoked_at' => '2000-01-01',
    ])->assertRedirect(route('staff.assistants.index'))->assertSessionHasNoErrors();

    expect($this->assignment->refresh()->status)->toBe(AssignmentStatus::Revoked)
        ->and($this->assignment->revoked_at->equalTo(now()))->toBeTrue()
        ->and($this->assignment->configured_at?->toISOString())->toBe($configuredAt?->toISOString())
        ->and($this->assignment->created_at->toISOString())->toBe($createdAt)
        ->and($this->assignment->doctor_assistant_invite_id)->toBe($invite->id)
        ->and($invite->refresh()->getRawOriginal())->toBe($inviteBefore);
    $this->assertDatabaseCount('doctor_assistant_assignments', 1);
    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('access')->and($audit->description)->toBe('revoke_assignment')
        ->and($audit->causer_type)->toBe(User::class)->and($audit->causer_id)->toBe($this->owner->id)
        ->and($audit->subject_type)->toBe(DoctorAssistantAssignment::class)->and($audit->subject_id)->toBe($this->assignment->id)
        ->and($audit->created_at->equalTo(now()))->toBeTrue()
        ->and($audit->properties->all())->toEqual([
            'giver_user_id' => $this->owner->id, 'receiver_user_id' => $this->assistant->id,
            'scope' => ['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'assignment_id' => $this->assignment->id],
            'before' => ['status' => $status->value, 'configured_at' => $configuredAt?->toISOString(), 'revoked_at' => null],
            'after' => ['status' => 'revoked', 'configured_at' => $configuredAt?->toISOString(), 'revoked_at' => now()->toISOString()],
        ]);
    $this->get(route('staff.assistants.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('staff/assistants/index')->has('assistants.data', 1)
        ->where('assistants.data.0.id', $this->assignment->id)->where('assistants.data.0.name', $this->assistant->name)
        ->where('assistants.data.0.status', 'revoked')->where('assistants.data.0.status_label', 'Dicabut')
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Penugasan asisten berhasil dicabut.']));
})->with([AssignmentStatus::Active, AssignmentStatus::PendingConfiguration]);

it('ACCESS-06, security §4.4, D-82/85/86: request berikutnya dan helper objek sama langsung kehilangan akses tanpa reset cache', function () {
    PracticeSchedule::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]); // PK-24, D-648: toleransi perlu batas
    $this->doctor->load('branches');
    expect($this->assistant->canOperatePractice($this->doctor, $this->branch))->toBeTrue()
        ->and(Gate::forUser($this->assistant)->inspect('updateLateTolerance', $this->doctor)->allowed())->toBeTrue();
    $this->actingAs($this->assistant)->patch('/staff/doctors/'.$this->doctor->id.'/late-tolerance', ['late_after_minutes' => 15])
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->delete($this->url)->assertRedirect()->assertSessionHasNoErrors();

    DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $this->assistant->id, 'status' => AssignmentStatus::Active, 'configured_at' => now()]);
    expect($this->assistant->canOperatePractice($this->doctor, $this->branch))->toBeFalse()
        ->and(Gate::forUser($this->assistant)->inspect('updateLateTolerance', $this->doctor)->status())->toBe(404);
    $this->actingAs($this->assistant)->patch('/staff/doctors/'.$this->doctor->id.'/late-tolerance', ['late_after_minutes' => 30])
        ->assertNotFound();
    expect($this->doctor->refresh()->late_after_minutes)->toBe(15)
        ->and($this->assistant->hasRole('assistant'))->toBeTrue()->and($this->assistant->can('schedules.manage'))->toBeTrue();
    $this->assertDatabaseCount('activity_log', 2);
});

it('ACCESS-04/06/07, D-86: assignment cabang dokter atau asisten lain tetap beroperasi', function () {
    $otherBranch = Branch::factory()->create();
    $otherDoctor = Doctor::factory()->create();
    foreach ([[$this->doctor, $otherBranch], [$otherDoctor, $this->branch]] as [$doctor, $branch]) {
        DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
        DoctorAssistantAssignment::factory()->create([
            'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'assistant_user_id' => $this->assistant->id,
            'status' => AssignmentStatus::Active, 'configured_at' => now(),
        ]);
    }
    $otherAssistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $untouched = DoctorAssistantAssignment::query()->whereKeyNot($this->assignment->id)->get()
        ->mapWithKeys(fn (DoctorAssistantAssignment $assignment): array => [$assignment->id => $assignment->getRawOriginal()]);
    $this->actingAs($this->owner)->delete($this->url)->assertRedirect()->assertSessionHasNoErrors();

    expect($this->assistant->canOperatePractice($this->doctor, $this->branch))->toBeFalse()
        ->and($this->assistant->canOperatePractice($this->doctor, $otherBranch))->toBeTrue()
        ->and($this->assistant->canOperatePractice($otherDoctor, $this->branch))->toBeTrue()
        ->and($otherAssistant->canOperatePractice($this->doctor, $this->branch))->toBeTrue();
    foreach ($untouched as $id => $before) {
        expect(DoctorAssistantAssignment::query()->findOrFail($id)->getRawOriginal())->toBe($before);
    }
    foreach ([$this->doctor, $otherDoctor] as $doctor) {
        PracticeSchedule::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $doctor->is($this->doctor) ? $otherBranch->id : $this->branch->id]); // PK-24, D-648: toleransi perlu batas
        $this->actingAs($this->assistant)->patch('/staff/doctors/'.$doctor->id.'/late-tolerance', ['late_after_minutes' => 20])
            ->assertRedirect()->assertSessionHasNoErrors();
    }
});

it('ACCESS-06/10, D-86: delegasi Active scope sama termasuk kedaluwarsa dicabut dan masing-masing diaudit', function () {
    $delegations = collect([now()->addDay(), now(), now()->subDay()])->map(fn ($expiry) => MedicalEditDelegation::factory()->create([
        'doctor_id' => $this->doctor->id, 'assistant_user_id' => $this->assistant->id, 'branch_id' => $this->branch->id,
        'valid_until' => $expiry, 'can_manage_visibility' => true,
    ]));
    $untouched = collect([
        MedicalEditDelegation::factory()->create([
            'doctor_id' => $this->doctor->id, 'assistant_user_id' => $this->assistant->id, 'branch_id' => $this->branch->id,
            'status' => DelegationStatus::Revoked, 'revoked_at' => now()->subDay(),
        ]),
        MedicalEditDelegation::factory()->create(['assistant_user_id' => $this->assistant->id, 'branch_id' => $this->branch->id]),
        MedicalEditDelegation::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]),
        MedicalEditDelegation::factory()->create(['doctor_id' => $this->doctor->id, 'assistant_user_id' => $this->assistant->id]),
    ])->mapWithKeys(fn (MedicalEditDelegation $delegation): array => [$delegation->id => $delegation->refresh()->getRawOriginal()]);
    $before = $delegations->mapWithKeys(fn (MedicalEditDelegation $delegation): array => [$delegation->id => $delegation->refresh()->getRawOriginal()]);
    $this->actingAs($this->owner)->delete($this->url)->assertRedirect()->assertSessionHasNoErrors();

    foreach ($delegations as $delegation) {
        $delegation->refresh();
        expect($delegation->status)->toBe(DelegationStatus::Revoked)
            ->and($delegation->revoked_at->equalTo(now()))->toBeTrue();
        foreach (['allowed_fields', 'can_manage_visibility', 'valid_until', 'created_at'] as $column) {
            expect($delegation->getRawOriginal($column))->toBe($before[$delegation->id][$column]);
        }
        $audit = Activity::query()->where('subject_type', MedicalEditDelegation::class)->where('subject_id', $delegation->id)->sole();
        expect($audit->log_name)->toBe('medical-edit-rights')->and($audit->description)->toBe('revoke_medical_edit_delegation')
            ->and($audit->causer_type)->toBe(User::class)->and($audit->causer_id)->toBe($this->owner->id)
            ->and($audit->created_at->equalTo(now()))->toBeTrue()->and($audit->properties->all())->toEqual([
                'giver_user_id' => $this->owner->id, 'receiver_user_id' => $this->assistant->id,
                'scope' => ['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
                    'assignment_id' => $this->assignment->id, 'delegation_id' => $delegation->id],
                'before' => ['status' => 'active', 'revoked_at' => null],
                'after' => ['status' => 'revoked', 'revoked_at' => now()->toISOString()],
            ]);
    }
    foreach ($untouched as $id => $original) {
        expect(MedicalEditDelegation::query()->findOrFail($id)->getRawOriginal())->toBe($original);
    }
    $this->assertDatabaseCount('medical_edit_delegations', 7);
    $this->assertDatabaseCount('activity_log', 4);
});

it('D-86: dokter pemilik tetap boleh mencabut ketika dokter cabang atau praktik nonaktif atau tidak ada', function (string $inactive) {
    match ($inactive) {
        'doctor' => $this->doctor->update(['is_active' => false]),
        'branch' => $this->branch->update(['is_active' => false]),
        'practice' => $this->practice->update(['is_active' => false]),
        'missing practice' => $this->practice->delete(),
    };
    $this->actingAs($this->owner)->delete($this->url)->assertRedirect()->assertSessionHasNoErrors();
    expect($this->assignment->refresh()->status)->toBe(AssignmentStatus::Revoked);
})->with(['doctor', 'branch', 'practice', 'missing practice']);

it('D-86: tanpa role dokter profil pemilik atau permission tidak mendapat bypass', function (string $case) {
    $actor = $this->owner;
    if (in_array($case, ['patient', 'assistant', 'admin', 'superadmin', 'doctor without profile'], true)) {
        $actor = User::factory()->withCurrentConsent()->create();
        $actor->assignRole($case === 'doctor without profile' ? 'doctor' : $case);
        $actor->givePermissionTo('assistants.manage');
    } elseif ($case === 'owner without role') {
        $actor->removeRole('doctor');
        $actor->givePermissionTo('assistants.manage');
    } else {
        Role::findByName('doctor')->revokePermissionTo('assistants.manage');
    }
    $before = $this->assignment->refresh()->getRawOriginal();
    $this->actingAs($actor)->delete($this->url)->assertForbidden();
    expect($this->assignment->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['patient', 'assistant', 'admin', 'superadmin', 'doctor without profile', 'owner without role', 'owner without permission']);

it('D-86: tamu password sementara dan persetujuan tetap melewati gerbang', function (string $gate) {
    if ($gate !== 'guest') {
        $this->owner->update(['must_change_password' => $gate === 'password']);
        if ($gate === 'consent') {
            Consent::query()->where('user_id', $this->owner->id)->delete();
        }
        $this->actingAs($this->owner);
    }
    $before = $this->assignment->refresh()->getRawOriginal();
    $this->delete($this->url)->assertRedirect(match ($gate) {
        'guest' => route('login'), 'password' => route('temporary-password.edit'), 'consent' => route('consent.edit'),
    });
    expect($this->assignment->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['guest', 'password', 'consent']);

it('D-86: pencabutan ulang memberi 422 key assignment tanpa mengubah timestamp atau audit', function () {
    $this->actingAs($this->owner)->delete($this->url)->assertRedirect()->assertSessionHasNoErrors();
    $before = $this->assignment->refresh()->getRawOriginal();
    $this->travel(1)->minute();
    $this->deleteJson($this->url)->assertUnprocessable()->assertJsonValidationErrors([
        'assignment' => 'Penugasan asisten ini sudah dicabut.',
    ]);
    expect($this->assignment->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 1);
});

it('D-86: Action membaca status dan tanggal terbaru tanpa memutasi model pemanggil lama', function () {
    $staleAssignment = $this->assignment;
    DoctorAssistantAssignment::query()->whereKey($staleAssignment->id)->update([
        'status' => AssignmentStatus::PendingConfiguration, 'configured_at' => null,
    ]);
    $revoked = app(RevokeAssignment::class)->handle($staleAssignment, $this->owner);
    expect($revoked->id)->toBe($staleAssignment->id)->and($revoked->status)->toBe(AssignmentStatus::Revoked)
        ->and($staleAssignment->status)->toBe(AssignmentStatus::Active)
        ->and(Activity::query()->sole()->properties['before'])->toEqual([
            'status' => 'pending_configuration', 'configured_at' => null, 'revoked_at' => null,
        ]);
    expect(fn () => app(RevokeAssignment::class)->handle($staleAssignment, $this->owner))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('activity_log', 1);
});

it('D-86: kegagalan audit assignment atau delegasi membatalkan semua perubahan dan audit', function (string $failure) {
    $delegations = MedicalEditDelegation::factory()->count(2)->create([
        'doctor_id' => $this->doctor->id, 'assistant_user_id' => $this->assistant->id, 'branch_id' => $this->branch->id,
    ]);
    $assignmentBefore = $this->assignment->refresh()->getRawOriginal();
    $delegationBefore = $delegations->mapWithKeys(fn (MedicalEditDelegation $delegation): array => [$delegation->id => $delegation->refresh()->getRawOriginal()]);
    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, function (Activity $activity) use ($failure, $delegations): void {
        if (($failure === 'assignment' && $activity->subject_type === DoctorAssistantAssignment::class)
            || ($failure === 'delegation' && $activity->subject_type === MedicalEditDelegation::class && $activity->subject_id === $delegations->last()->id)) {
            throw new RuntimeException('Audit gagal.');
        }
    });
    try {
        expect(fn () => app(RevokeAssignment::class)->handle($this->assignment, $this->owner))->toThrow(RuntimeException::class, 'Audit gagal.');
    } finally {
        Event::forget($event);
    }
    expect($this->assignment->refresh()->getRawOriginal())->toBe($assignmentBefore);
    foreach ($delegationBefore as $id => $before) {
        expect(MedicalEditDelegation::query()->findOrFail($id)->getRawOriginal())->toBe($before);
    }
    $this->assertDatabaseCount('activity_log', 0);
})->with(['assignment', 'delegation']);

it('ACCESS-06, D-83/86: undangan ulang memakai assignment sama dan tidak menghidupkan delegasi lama', function () {
    $delegation = MedicalEditDelegation::factory()->create([
        'doctor_id' => $this->doctor->id, 'assistant_user_id' => $this->assistant->id, 'branch_id' => $this->branch->id,
    ]);
    $this->actingAs($this->owner)->delete($this->url)->assertRedirect()->assertSessionHasNoErrors();
    $delegationBefore = $delegation->refresh()->getRawOriginal();
    $invite = DoctorAssistantInvite::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'code_hash' => hash('sha256', 'ABCDEFG2'),
    ]);
    $accepted = app(AcceptAssistantInvite::class)->handle('ABCDEFG2', $this->assistant);
    expect($accepted->id)->toBe($this->assignment->id)->and($accepted->status)->toBe(AssignmentStatus::PendingConfiguration)
        ->and($accepted->doctor_assistant_invite_id)->toBe($invite->id)
        ->and($delegation->refresh()->getRawOriginal())->toBe($delegationBefore)
        ->and($this->assistant->canOperatePractice($this->doctor, $this->branch))->toBeFalse();
    $this->assertDatabaseCount('doctor_assistant_assignments', 1);
});

it('D-86, Laravel CSRF: request cabut tanpa token ditolak tanpa perubahan', function () {
    $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });
    $before = $this->assignment->refresh()->getRawOriginal();
    $this->actingAs($this->owner)->delete($this->url)->assertStatus(419);
    expect($this->assignment->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
});
