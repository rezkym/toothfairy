<?php

use App\Actions\Schedules\UpdateDoctorLateTolerance;
use App\Enums\AssignmentStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->url = '/staff/doctors/'.$this->doctor->id.'/late-tolerance';
    // PK-24, D-648: toleransi hanya dapat diisi bila dokter punya jadwal aktif atau sesi; jadwal 08.00–12.00 membuat batas 240 menit.
    PracticeSchedule::factory()->create(['doctor_id' => $this->doctor->id, 'start_time' => '08:00:00', 'end_time' => '12:00:00']);
});

it('TC-14, SCHED-14 (dulu Q42): asisten A mengisi 15 dan B mengganti 30 untuk semua cabang dengan audit aktor lama baru', function () {
    $this->travelTo(now()->startOfSecond());
    $branches = Branch::factory()->count(2)->create();
    foreach ($branches as $branch) {
        DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id]);
    }
    $assistantA = User::factory()->assistantOf($this->doctor, $branches[0])->withCurrentConsent()->create();
    $assistantB = User::factory()->assistantOf($this->doctor, $branches[1])->withCurrentConsent()->create();
    foreach ([[$assistantA, 15], [$assistantB, 30]] as [$actor, $minutes]) {
        $this->actingAs($actor)->from('/dashboard')->patch($this->url, ['late_after_minutes' => $minutes])
            ->assertRedirect('/dashboard')->assertSessionHasNoErrors();
        expect($this->doctor->refresh()->late_after_minutes)->toBe($minutes);
        $this->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
            'type' => 'success', 'message' => 'Toleransi keterlambatan berhasil diperbarui.',
        ]));
        $this->travel(1)->minute();
    }
    $this->assertDatabaseCount('doctors', 1);
    $this->assertDatabaseCount('doctor_assistant_assignments', 2);
    $audits = Activity::query()->orderBy('id')->get();
    expect($audits)->toHaveCount(2);
    foreach ([[$assistantA, null, 15], [$assistantB, 15, 30]] as $index => [$actor, $before, $after]) {
        $audit = $audits[$index];
        expect($audit->log_name)->toBe('doctor-settings')->and($audit->description)->toBe('update_late_tolerance')
            ->and($audit->causer_type)->toBe(User::class)->and($audit->causer_id)->toBe($actor->id)
            ->and($audit->subject_type)->toBe(Doctor::class)->and($audit->subject_id)->toBe($this->doctor->id)
            ->and($audit->created_at->equalTo(now()->subMinutes(2 - $index)))->toBeTrue()
            ->and($audit->properties->all())->toEqual([
                'doctor_id' => $this->doctor->id,
                'before' => ['late_after_minutes' => $before], 'after' => ['late_after_minutes' => $after],
            ]);
    }
    expect($this->doctor->refresh()->late_after_minutes)->toBe(30);
});

it('TC-14, D-85, D-648: dokter tanpa asisten dan cabang dapat mengisi nilai positif sampai batas jadwalnya', function (int|string $minutes) {
    $this->actingAs($this->owner)->from('/dashboard')->patch($this->url, ['late_after_minutes' => $minutes])
        ->assertRedirect('/dashboard')->assertSessionHasNoErrors();
    expect($this->doctor->refresh()->late_after_minutes)->toBe((int) $minutes);
    $this->assertDatabaseCount('doctor_assistant_assignments', 0);
    $this->assertDatabaseCount('doctor_branches', 0);
    expect(Activity::query()->sole()->causer_id)->toBe($this->owner->id);
})->with([1, 240, '30']);

it('TC-14, D-85: nilai wajib bilangan menit positif dan tidak melampaui penyimpanan', function (array $payload) {
    $before = $this->doctor->refresh()->getRawOriginal();
    $this->actingAs($this->owner)->from('/dashboard')->patch($this->url, $payload)
        ->assertRedirect('/dashboard')->assertSessionHasErrors('late_after_minutes');
    expect($this->doctor->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    'tidak diisi' => [[]], 'null' => [['late_after_minutes' => null]],
    'kosong' => [['late_after_minutes' => '']], 'nol' => [['late_after_minutes' => 0]],
    'negatif' => [['late_after_minutes' => -1]], 'terlalu besar' => [['late_after_minutes' => 65536]],
    'pecahan' => [['late_after_minutes' => 1.5]], 'teks' => [['late_after_minutes' => 'abc']],
    'array' => [['late_after_minutes' => [15]]],
]);

it('D-85: validasi JSON 422 memakai nama atribut bahasa Indonesia', function () {
    $this->actingAs($this->owner)->patchJson($this->url, ['late_after_minutes' => 0])
        ->assertUnprocessable()->assertJsonValidationErrors('late_after_minutes')
        ->assertJsonPath('errors.late_after_minutes.0', 'Toleransi keterlambatan minimal 1.');
    expect($this->doctor->refresh()->late_after_minutes)->toBeNull();
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-85: field sisipan tidak mengubah dokter akun assignment atau properti audit', function () {
    $before = $this->doctor->refresh()->getRawOriginal();
    $this->actingAs($this->owner)->patch($this->url, [
        'late_after_minutes' => 15, 'doctor_id' => 999999, 'user_id' => 999999, 'display_name' => 'Sisipan',
        'speciality' => 'Sisipan', 'is_active' => false, 'branch_id' => 999999, 'roles' => ['superadmin'],
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect($this->doctor->refresh()->getRawOriginal())->toMatchArray(collect($before)->except(['late_after_minutes', 'updated_at'])->all());
    expect($this->doctor->late_after_minutes)->toBe(15)->and($this->owner->fresh()->getRoleNames()->all())->toBe(['doctor']);
    expect(Activity::query()->sole()->properties->all())->toEqual([
        'doctor_id' => $this->doctor->id, 'before' => ['late_after_minutes' => null], 'after' => ['late_after_minutes' => 15],
    ]);
    $this->assertDatabaseCount('doctor_assistant_assignments', 0);
});

it('D-85: menyimpan nilai sama tetap sukses tanpa perubahan timestamp atau audit', function () {
    $this->doctor->update(['late_after_minutes' => 15]);
    $before = $this->doctor->refresh()->getRawOriginal();
    $this->travel(1)->minute();
    $this->actingAs($this->owner)->from('/dashboard')->patch($this->url, ['late_after_minutes' => 15])
        ->assertRedirect('/dashboard')->assertSessionHasNoErrors();
    $this->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Toleransi keterlambatan berhasil diperbarui.',
    ]));
    expect($this->doctor->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
});

it('TC-14, D-82, D-85: asisten di luar scope aktif ditolak tanpa perubahan', function (string $kind) {
    $branch = Branch::factory()->create();
    $practice = DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id]);
    $assistant = User::factory()->assistantOf($this->doctor, $branch)->withCurrentConsent()->create();
    $assignment = DoctorAssistantAssignment::query()->sole();
    match ($kind) {
        'pending' => $assignment->update(['status' => AssignmentStatus::PendingConfiguration]),
        'revoked' => $assignment->update(['status' => AssignmentStatus::Revoked]),
        'cabang nonaktif' => $branch->update(['is_active' => false]),
        'praktik nonaktif' => $practice->update(['is_active' => false]),
        'praktik tidak ada' => $practice->delete(),
        'dokter nonaktif' => $this->doctor->update(['is_active' => false]),
        'asisten lain' => $assignment->update(['assistant_user_id' => User::factory()->create()->id]),
        'bukan asisten lagi' => $assistant->syncRoles('patient'), // D-244 (3): bukan 'admin' (Admin tanpa cabang ditolak gerbang, bukan 404)
    };
    $assistant->givePermissionTo('schedules.manage');
    if (in_array($kind, ['revoked', 'asisten lain'], true)) {
        DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $assistant->id, 'status' => AssignmentStatus::Active, 'configured_at' => now()]);
    }
    $before = $this->doctor->refresh()->getRawOriginal();
    expect(Gate::forUser($assistant)->inspect('updateLateTolerance', $this->doctor)->status())->toBe(404);
    $response = $this->actingAs($assistant)->patch($this->url, ['late_after_minutes' => 30]);
    $kind === 'pending' ? $response->assertForbidden() : $response->assertNotFound();
    expect($this->doctor->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['pending', 'revoked', 'cabang nonaktif', 'praktik nonaktif', 'praktik tidak ada', 'dokter nonaktif', 'asisten lain', 'bukan asisten lagi']);

it('D-85: perubahan assignment dan cabang langsung berlaku pada policy tanpa cache relasi', function () {
    $branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id]);
    $assistant = User::factory()->assistantOf($this->doctor, $branch)->withCurrentConsent()->create();
    $this->doctor->load('branches');
    expect(Gate::forUser($assistant)->inspect('updateLateTolerance', $this->doctor)->allowed())->toBeTrue();
    $assignment = DoctorAssistantAssignment::query()->sole();
    $assignment->update(['status' => AssignmentStatus::Revoked]);
    DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $assistant->id, 'status' => AssignmentStatus::Active, 'configured_at' => now()]);
    expect(Gate::forUser($assistant)->inspect('updateLateTolerance', $this->doctor)->status())->toBe(404);
    $this->actingAs($assistant)->patch($this->url, ['late_after_minutes' => 15])->assertNotFound();
    $assignment->update(['status' => AssignmentStatus::Active]);
    expect(Gate::forUser($assistant)->inspect('updateLateTolerance', $this->doctor)->allowed())->toBeTrue();
    $branch->update(['is_active' => false]);
    expect(Gate::forUser($assistant)->inspect('updateLateTolerance', $this->doctor)->status())->toBe(404);
    expect($this->doctor->refresh()->late_after_minutes)->toBeNull();
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-85: dokter nonaktif tidak dapat mengubah toleransinya sendiri', function () {
    $this->doctor->update(['is_active' => false]);
    $this->actingAs($this->owner)->patch($this->url, ['late_after_minutes' => 15])->assertNotFound();
    expect($this->doctor->refresh()->late_after_minutes)->toBeNull();
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-85: Superadmin berizin dapat memulihkan dokter nonaktif tanpa praktik', function () {
    $superadmin = User::factory()->withCurrentConsent()->create();
    $superadmin->assignRole('superadmin');
    $this->doctor->update(['is_active' => false]);
    $this->actingAs($superadmin)->patch($this->url, ['late_after_minutes' => 30])->assertRedirect()->assertSessionHasNoErrors();
    expect($this->doctor->refresh()->late_after_minutes)->toBe(30)->and($this->doctor->is_active)->toBeFalse()
        ->and(Activity::query()->sole()->causer_id)->toBe($superadmin->id);
});

it('D-85: admin berizin tanpa scope tetap ditolak', function () {
    $admin = User::factory()->withCurrentConsent()->create();
    $admin->assignRole('admin');
    $admin->givePermissionTo('schedules.manage');
    // D-244 (3): Admin tanpa cabang ditolak gerbang (403), bukan lagi 404.
    $this->actingAs($admin)->patch($this->url, ['late_after_minutes' => 15])->assertForbidden();
    expect($this->doctor->refresh()->late_after_minutes)->toBeNull();
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-85: permission wajib untuk dokter asisten dan Superadmin tanpa bypass', function (string $role) {
    $actor = $this->owner;
    if ($role === 'assistant') {
        $branch = Branch::factory()->create();
        DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id]);
        $actor = User::factory()->assistantOf($this->doctor, $branch)->withCurrentConsent()->create();
    } elseif ($role === 'superadmin') {
        $actor = User::factory()->withCurrentConsent()->create();
        $actor->assignRole('superadmin');
    }
    Role::findByName($role)->revokePermissionTo('schedules.manage');
    $this->actingAs($actor)->patch($this->url, ['late_after_minutes' => 15])->assertForbidden();
    expect($this->doctor->refresh()->late_after_minutes)->toBeNull();
    $this->assertDatabaseCount('activity_log', 0);
})->with(['doctor', 'assistant', 'superadmin']);

it('D-85: tamu wajib login dan gerbang password serta consent tetap berlaku', function (string $gate) {
    if ($gate !== 'guest') {
        $actor = User::factory()->doctor()->create(['must_change_password' => $gate === 'password']);
        $this->actingAs($actor);
    }
    $this->patch($this->url, ['late_after_minutes' => 15])->assertRedirect(match ($gate) {
        'guest' => route('login'), 'password' => route('temporary-password.edit'), 'consent' => route('consent.edit'),
    });
    expect($this->doctor->refresh()->late_after_minutes)->toBeNull();
    $this->assertDatabaseCount('activity_log', 0);
})->with(['guest', 'password', 'consent']);

it('TC-14, D-85: Action memakai nilai database terbaru untuk audit meskipun model pemanggil lama', function () {
    $staleDoctor = $this->doctor;
    Doctor::query()->whereKey($staleDoctor->id)->update(['late_after_minutes' => 15]);
    $updated = app(UpdateDoctorLateTolerance::class)->handle($staleDoctor, 30, $this->owner);
    expect($updated->id)->toBe($staleDoctor->id)->and($updated->late_after_minutes)->toBe(30)
        ->and($this->doctor->refresh()->late_after_minutes)->toBe(30)
        ->and(Activity::query()->sole()->properties->all())->toEqual([
            'doctor_id' => $staleDoctor->id, 'before' => ['late_after_minutes' => 15], 'after' => ['late_after_minutes' => 30],
        ]);
});

it('D-85: kegagalan audit membatalkan perubahan toleransi di transaksi yang sama', function () {
    $this->doctor->update(['late_after_minutes' => 15]);
    $before = $this->doctor->refresh()->getRawOriginal();
    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, fn () => throw new RuntimeException('Audit gagal.'));
    try {
        expect(fn () => app(UpdateDoctorLateTolerance::class)->handle($this->doctor, 30, $this->owner))
            ->toThrow(RuntimeException::class, 'Audit gagal.');
    } finally {
        Event::forget($event);
    }
    expect($this->doctor->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
});
