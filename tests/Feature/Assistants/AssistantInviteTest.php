<?php

use App\Actions\Assistants\AcceptAssistantInvite;
use App\Actions\Assistants\CreateAssistantInvite;
use App\Actions\Assistants\RevokeAssistantInvite;
use App\Enums\AssignmentStatus;
use App\Enums\InviteStatus;
use App\Models\Branch;
use App\Models\Consent;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorAssistantInvite;
use App\Models\DoctorBranch;
use App\Models\SystemSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-08 12:00:00', 'UTC'));
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor;
    $this->branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->assistant = User::factory()->withCurrentConsent()->create();
    $this->assistant->assignRole('assistant');
    $this->code = 'ABCDEFG2';
    $this->invite = DoctorAssistantInvite::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'code_hash' => hash('sha256', $this->code),
    ]);
});

it('TC-12, D-23, DL-37, D-83: kode dibuat sekali lewat JSON tanpa rahasia di DB sesi log atau props', function (?int $days) {
    Log::spy();
    $attributes = ['branch_id' => $this->branch->id, 'status' => 'accepted', 'max_uses' => 99,
        'used_count' => 99, 'code' => 'ZZZZZZZZ', 'code_hash' => hash('sha256', 'ZZZZZZZZ'),
        'doctor_id' => 999, 'created_by_user_id' => $this->assistant->id];
    if ($days !== null) {
        $attributes['valid_days'] = $days;
    }
    $response = $this->actingAs($this->owner)->postJson('/staff/assistant-invites', $attributes)
        ->assertCreated()->assertExactJsonStructure(['code', 'toast' => ['type', 'message']])
        ->assertJsonPath('toast', ['type' => 'success', 'message' => 'Undangan asisten berhasil dibuat.']);
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $code = $response->json('code');
    expect($code)->toMatch('/^[ABCDEFGHJKLMNPQRSTUVWXYZ23456789]{8}$/');
    $invite = DoctorAssistantInvite::query()->latest('id')->firstOrFail();
    expect($invite->code_hash)->toBe(hash('sha256', $code))->and($invite->doctor_id)->toBe($this->doctor->id)
        ->and($invite->branch_id)->toBe($this->branch->id)->and($invite->created_by_user_id)->toBe($this->owner->id)
        ->and($invite->expires_at->equalTo(now()->addDays($days ?? 7)))->toBeTrue()
        ->and($invite->max_uses)->toBe(1)->and($invite->used_count)->toBe(0)->and($invite->status)->toBe(InviteStatus::Pending);
    foreach (['doctor_assistant_invites', 'activity_log', 'sessions'] as $table) {
        expect(DB::table($table)->get()->toJson())->not->toContain($code);
    }
    expect(json_encode(session()->all(), JSON_THROW_ON_ERROR))->not->toContain($code);
    foreach (['log', 'debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'] as $level) {
        Log::shouldNotHaveReceived($level);
    }
    $page = $this->get('/staff/assistants')->assertOk();
    expect($page->getContent())->not->toContain($code)->not->toContain($invite->code_hash);
    $this->get('/staff/assistants')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('staff/assistants/index')->has('invites.data', 2)->where('invites.data.1.masked_code', '********'));
    $audit = Activity::query()->sole();
    expect($audit->description)->toBe('create_assistant_invite')->and($audit->log_name)->toBe('access')
        ->and($audit->causer_id)->toBe($this->owner->id)->and($audit->subject_id)->toBe($invite->id)
        ->and($audit->subject_type)->toBe(DoctorAssistantInvite::class)->and($audit->properties->all())->toEqual([
            'giver_user_id' => $this->owner->id, 'receiver_user_id' => null,
            'scope' => ['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'invite_id' => $invite->id, 'assignment_id' => null],
            'before' => ['status' => null], 'after' => ['status' => 'pending'],
        ]);
})->with([null, 1, 30]);

it('D-83, security/07: session database tidak menyimpan kode dibuat maupun kode ditolak', function () {
    config(['session.driver' => 'database']);
    $this->app->make('session')->forgetDrivers();
    $response = $this->actingAs($this->owner)->postJson('/staff/assistant-invites', ['branch_id' => $this->branch->id])->assertCreated();
    $code = $response->json('code');
    expect(DB::table('sessions')->count())->toBeGreaterThan(0);
    foreach (DB::table('sessions')->pluck('payload') as $payload) {
        expect(base64_decode($payload, true))->not->toContain($code)->not->toContain('"code"');
    }
    $this->invite->update(['expires_at' => now()]);
    $this->actingAs($this->assistant)->from('/dashboard')->post('/staff/assistant-invites/accept', ['code' => $this->code])
        ->assertRedirect('/dashboard')->assertSessionHasErrors('code');
    foreach (DB::table('sessions')->pluck('payload') as $payload) {
        $decoded = json_decode(base64_decode($payload, true), true, flags: JSON_THROW_ON_ERROR);
        expect($decoded['_old_input'] ?? [])->not->toHaveKey('code');
        expect(base64_decode($payload, true))->not->toContain($this->code)->not->toContain($code);
    }
});

it('D-23, D-83: batas masa berlaku memakai konfigurasi dan input bukan integer ditolak', function (mixed $days) {
    $this->actingAs($this->owner)->postJson('/staff/assistant-invites', ['branch_id' => $this->branch->id, 'valid_days' => $days])
        ->assertUnprocessable()->assertJsonValidationErrors('valid_days');
    $this->assertDatabaseCount('doctor_assistant_invites', 1);
    $this->assertDatabaseCount('activity_log', 0);
})->with([0, 31, null, [[]], 'tujuh', 1.5]);

it('D-23: nilai bawaan rentang dan max uses diambil dari config', function () {
    config(['clinic.invite_valid_days_default' => 5, 'clinic.invite_valid_days_min' => 3, 'clinic.invite_valid_days_max' => 9]);
    $this->actingAs($this->owner)->postJson('/staff/assistant-invites', ['branch_id' => $this->branch->id])->assertCreated();
    expect(DoctorAssistantInvite::query()->latest('id')->firstOrFail()->expires_at->equalTo(now()->addDays(5)))->toBeTrue();
    foreach ([2, 10] as $days) {
        $this->postJson('/staff/assistant-invites', ['branch_id' => $this->branch->id, 'valid_days' => $days])
            ->assertUnprocessable()->assertJsonValidationErrors('valid_days');
    }
});

it('D-83, code-style B5: nama atribut galat cabang dan masa berlaku memakai bahasa Indonesia', function () {
    $this->actingAs($this->owner)->postJson('/staff/assistant-invites', ['valid_days' => 0])
        ->assertUnprocessable()->assertJsonPath('errors.branch_id.0', 'Cabang wajib diisi.')
        ->assertJsonPath('errors.valid_days.0', 'Masa berlaku minimal 1.');
});

it('ACCESS-03, D-83: cabang undangan wajib milik praktik aktif dokter', function (string $kind) {
    $branchId = $this->branch->id;
    match ($kind) {
        'asing' => $branchId = Branch::factory()->create()->id,
        'cabang nonaktif' => $this->branch->update(['is_active' => false]),
        'praktik nonaktif' => DoctorBranch::query()->where('doctor_id', $this->doctor->id)->update(['is_active' => false]),
        'kosong' => $branchId = null,
    };
    $this->actingAs($this->owner)->postJson('/staff/assistant-invites', ['branch_id' => $branchId])
        ->assertUnprocessable()->assertJsonValidationErrors('branch_id');
    $this->assertDatabaseCount('doctor_assistant_invites', 1);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['asing', 'cabang nonaktif', 'praktik nonaktif', 'kosong']);

it('ACCESS-03, D-83: dokter nonaktif tidak membuat kode', function () {
    $this->doctor->update(['is_active' => false]);
    $this->actingAs($this->owner)->postJson('/staff/assistant-invites', ['branch_id' => $this->branch->id])->assertForbidden();
});

it('ACCESS-03, B6, D-83: permission tanpa role dan profil dokter tidak membuka kelola undangan', function (?string $role) {
    $user = User::factory()->withCurrentConsent()->create();
    if ($role !== null) {
        $user->assignRole($role);
    }
    $user->givePermissionTo('assistants.manage');
    if ($role === 'assistant') {
        DoctorAssistantAssignment::factory()->create([
            'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
            'assistant_user_id' => $user->id, 'status' => AssignmentStatus::Active, 'configured_at' => now(),
        ]);
    }
    $this->actingAs($user)->get('/staff/assistants')->assertForbidden();
    $this->postJson('/staff/assistant-invites', ['branch_id' => $this->branch->id])->assertForbidden();
    // D-241 butir 1: Superadmin boleh mencabut (lewat role, bukan izin); selain itu pemegang izin tanpa kedudukan tetap 403.
    $this->delete('/staff/assistant-invites/'.$this->invite->id)->{$role === 'superadmin' ? 'assertRedirect' : 'assertForbidden'}();
})->with([null, 'patient', 'assistant', 'admin', 'superadmin', 'doctor']);

it('ACCESS-03, D-83: dokter tanpa permission tidak mengelola undangan', function () {
    Role::findByName('doctor')->revokePermissionTo('assistants.manage');
    $this->actingAs($this->owner)->get('/staff/assistants')->assertForbidden();
    $this->postJson('/staff/assistant-invites', ['branch_id' => $this->branch->id])->assertForbidden();
    $this->delete('/staff/assistant-invites/'.$this->invite->id)->assertForbidden();
});

it('TC-12, ACCESS-04, D-83: menerima kode membuat assignment perlu konfigurasi tanpa akses operasional', function () {
    expect($this->assistant->canOperatePractice($this->doctor, $this->branch))->toBeFalse();
    $this->actingAs($this->assistant)->from('/dashboard')->post('/staff/assistant-invites/accept', ['code' => '  abcdefg2  ', 'status' => 'active'])
        ->assertRedirect('/dashboard')->assertSessionHasNoErrors();
    $assignment = DoctorAssistantAssignment::query()->sole();
    expect($assignment->doctor_id)->toBe($this->doctor->id)->and($assignment->branch_id)->toBe($this->branch->id)
        ->and($assignment->assistant_user_id)->toBe($this->assistant->id)->and($assignment->doctor_assistant_invite_id)->toBe($this->invite->id)
        ->and($assignment->status)->toBe(AssignmentStatus::PendingConfiguration)->and($assignment->configured_at)->toBeNull()
        ->and($assignment->revoked_at)->toBeNull()->and($this->invite->refresh()->status)->toBe(InviteStatus::Accepted)
        ->and($this->invite->used_count)->toBe(1)->and($this->assistant->canOperatePractice($this->doctor, $this->branch))->toBeFalse();
    SystemSetting::factory()->create(['key' => 'default_session_capacity', 'value' => 5]);
    $this->get('/dashboard')->assertRedirect(route('staff.onboarding.show', $assignment));
    $this->get(route('staff.onboarding.show', $assignment))->assertInertia(fn (Assert $page) => $page
        ->component('staff/onboarding/show')->hasFlash('toast', [
            'type' => 'success', 'message' => 'Undangan berhasil diterima. Silakan selesaikan konfigurasi praktik.',
        ]));
    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('access')->and($audit->description)->toBe('accept_assistant_invite')
        ->and($audit->causer_id)->toBe($this->assistant->id)->and($audit->subject_id)->toBe($this->invite->id)
        ->and($audit->properties->get('receiver_user_id'))->toBe($this->assistant->id)
        ->and($audit->properties->get('scope')['assignment_id'])->toBe($assignment->id)
        ->and($audit->properties->get('after')['assignment_status'])->toBe('pending_configuration');
    expect(json_encode(session()->all(), JSON_THROW_ON_ERROR))->not->toContain($this->code)->not->toContain('abcdefg2');
});

it('TC-12, D-23, D-83: kode tidak dapat dipakai lagi oleh asisten yang sama atau berbeda', function (bool $sameAssistant) {
    $this->actingAs($this->assistant)->from('/dashboard')->post('/staff/assistant-invites/accept', ['code' => $this->code])->assertSessionHasNoErrors();
    $receiver = $this->assistant;
    if (! $sameAssistant) {
        $receiver = User::factory()->withCurrentConsent()->create();
        $receiver->assignRole('assistant');
    }
    $this->actingAs($receiver)->postJson('/staff/assistant-invites/accept', ['code' => $this->code])
        ->assertUnprocessable()->assertJsonValidationErrors('code')
        ->assertJsonPath('errors.code.0', 'Kode undangan tidak dapat digunakan. Silakan minta kode baru kepada dokter.');
    $this->assertDatabaseCount('doctor_assistant_assignments', 1);
    $this->assertDatabaseCount('activity_log', 1);
    expect($this->invite->refresh()->used_count)->toBe(1);
})->with([true, false]);

it('D-23, D-83: status waktu dan praktik tidak valid ditolak netral tanpa perubahan', function (string $kind) {
    match ($kind) {
        'tepat kedaluwarsa' => $this->invite->update(['expires_at' => now()]),
        'sudah kedaluwarsa' => $this->invite->update(['expires_at' => now()->subSecond()]),
        'expired' => $this->invite->update(['status' => InviteStatus::Expired]),
        'revoked' => $this->invite->update(['status' => InviteStatus::Revoked]),
        'accepted' => $this->invite->update(['status' => InviteStatus::Accepted]),
        'terpakai' => $this->invite->update(['used_count' => 1]),
        'dokter nonaktif' => $this->doctor->update(['is_active' => false]),
        'cabang nonaktif' => $this->branch->update(['is_active' => false]),
        'praktik nonaktif' => DoctorBranch::query()->where('doctor_id', $this->doctor->id)->update(['is_active' => false]),
    };
    $before = $this->invite->refresh()->getRawOriginal();
    $this->actingAs($this->assistant)->from('/dashboard')->post('/staff/assistant-invites/accept', ['code' => $this->code])
        ->assertRedirect('/dashboard')->assertSessionHasErrors(['code' => 'Kode undangan tidak dapat digunakan. Silakan minta kode baru kepada dokter.']);
    expect($this->invite->refresh()->getRawOriginal())->toBe($before)
        ->and(json_encode(session()->all(), JSON_THROW_ON_ERROR))->not->toContain($this->code);
    $this->assertDatabaseCount('doctor_assistant_assignments', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['tepat kedaluwarsa', 'sudah kedaluwarsa', 'expired', 'revoked', 'accepted', 'terpakai', 'dokter nonaktif', 'cabang nonaktif', 'praktik nonaktif']);

it('D-83: kode salah dan format tidak valid memakai galat netral tanpa old input rahasia', function (mixed $code) {
    $this->actingAs($this->assistant)->from('/dashboard')->post('/staff/assistant-invites/accept', ['code' => $code])
        ->assertRedirect('/dashboard')->assertSessionHasErrors(['code' => 'Kode undangan tidak dapat digunakan. Silakan minta kode baru kepada dokter.']);
    expect(session()->getOldInput())->not->toHaveKey('code');
    $this->assertDatabaseCount('doctor_assistant_assignments', 0);
})->with(['ZZZZZZZZ', 'ABCDEF01', 'ABCDEFI2', 'ABCDEFO2', 'ABC', '', null, [[]], 12345678]);

it('TC-12, D-83: satu detik sebelum kedaluwarsa masih menerima kode', function () {
    $this->invite->update(['expires_at' => now()->addSecond()]);
    $this->actingAs($this->assistant)->post('/staff/assistant-invites/accept', ['code' => $this->code])->assertSessionHasNoErrors();
    expect($this->invite->refresh()->status)->toBe(InviteStatus::Accepted);
});

it('ACCESS-04, schema 3.7, D-83: undangan ulang memakai baris dicabut yang sama dan menghapus konfigurasi lama', function () {
    $assignment = DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'assistant_user_id' => $this->assistant->id,
        'status' => AssignmentStatus::Revoked, 'configured_at' => now()->subDays(2), 'revoked_at' => now()->subDay(),
        'created_at' => now()->subDays(3),
    ]);
    $createdAt = $assignment->created_at->toISOString();
    $this->actingAs($this->assistant)->post('/staff/assistant-invites/accept', ['code' => $this->code])->assertSessionHasNoErrors();
    expect($assignment->refresh()->status)->toBe(AssignmentStatus::PendingConfiguration)
        ->and($assignment->configured_at)->toBeNull()->and($assignment->revoked_at)->toBeNull()
        ->and($assignment->created_at->toISOString())->toBe($createdAt)
        ->and($assignment->doctor_assistant_invite_id)->toBe($this->invite->id);
    $this->assertDatabaseCount('doctor_assistant_assignments', 1);
    $audit = Activity::query()->sole();
    expect($audit->properties->get('before'))->toEqual([
        'status' => 'pending', 'assignment_status' => 'revoked',
        'configured_at' => now()->subDays(2)->toISOString(), 'revoked_at' => now()->subDay()->toISOString(),
    ])->and($audit->properties->get('after'))->toEqual([
        'status' => 'accepted', 'assignment_status' => 'pending_configuration', 'configured_at' => null, 'revoked_at' => null,
    ]);
});

it('ACCESS-04, D-83: assignment aktif atau belum dikonfigurasi tidak direset dan kode tetap tersedia', function (AssignmentStatus $status) {
    $assignment = DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'assistant_user_id' => $this->assistant->id,
        'status' => $status, 'configured_at' => $status === AssignmentStatus::Active ? now()->subDay() : null,
    ]);
    $before = $assignment->refresh()->getRawOriginal();
    $this->actingAs($this->assistant)->postJson('/staff/assistant-invites/accept', ['code' => $this->code])
        ->assertUnprocessable()->assertJsonPath('errors.code.0', 'Anda sudah bergabung dengan praktik ini.');
    expect($assignment->refresh()->getRawOriginal())->toBe($before)->and($this->invite->refresh()->status)->toBe(InviteStatus::Pending)
        ->and($this->invite->used_count)->toBe(0);
    $this->assertDatabaseCount('activity_log', 0);
})->with([AssignmentStatus::Active, AssignmentStatus::PendingConfiguration]);

it('ACCESS-04, D-83: banyak dokter cabang dan asisten tetap memiliki assignment masing-masing', function () {
    $this->actingAs($this->assistant)->post('/staff/assistant-invites/accept', ['code' => $this->code])->assertSessionHasNoErrors();
    $branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id]);
    $invite = DoctorAssistantInvite::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id, 'code_hash' => hash('sha256', 'BCDEFGH2')]);
    $this->post('/staff/assistant-invites/accept', ['code' => 'BCDEFGH2'])->assertSessionHasNoErrors();
    $other = User::factory()->withCurrentConsent()->create();
    $other->assignRole('assistant');
    $invite = DoctorAssistantInvite::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'code_hash' => hash('sha256', 'CDEFGHJ2')]);
    $this->actingAs($other)->post('/staff/assistant-invites/accept', ['code' => 'CDEFGHJ2'])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('doctor_assistant_assignments', 3);
});

it('D-83: hanya role assistant menerima kode', function (?string $role) {
    $user = User::factory()->withCurrentConsent()->create();
    if ($role !== null) {
        $user->assignRole($role);
    }
    $this->actingAs($user)->post('/staff/assistant-invites/accept', ['code' => $this->code])->assertForbidden();
    expect($this->invite->refresh()->used_count)->toBe(0);
})->with([null, 'patient', 'doctor', 'admin', 'superadmin']);

it('D-83: dokter pemilik mencabut kode pending dan mencatat audit tanpa mencabut assignment', function () {
    $this->actingAs($this->owner)->delete('/staff/assistant-invites/'.$this->invite->id)
        ->assertRedirect('/staff/assistants')->assertSessionHasNoErrors();
    expect($this->invite->refresh()->status)->toBe(InviteStatus::Revoked)->and($this->invite->used_count)->toBe(0);
    $this->get('/staff/assistants')->assertInertia(fn (Assert $page) => $page->component('staff/assistants/index')
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Undangan asisten berhasil dicabut.']));
    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('access')->and($audit->description)->toBe('revoke_assistant_invite')
        ->and($audit->causer_id)->toBe($this->owner->id)->and($audit->properties->get('before'))->toBe(['status' => 'pending'])
        ->and($audit->properties->get('after'))->toBe(['status' => 'revoked']);
    $this->assertDatabaseCount('doctor_assistant_assignments', 0);
});

it('D-83: hanya undangan pending belum kedaluwarsa belum terpakai dapat dicabut', function (string $kind) {
    match ($kind) {
        'accepted' => $this->invite->update(['status' => InviteStatus::Accepted]),
        'revoked' => $this->invite->update(['status' => InviteStatus::Revoked]),
        'expired' => $this->invite->update(['status' => InviteStatus::Expired]),
        'waktu' => $this->invite->update(['expires_at' => now()]),
    };
    $before = $this->invite->refresh()->getRawOriginal();
    $this->actingAs($this->owner)->from('/staff/assistants')->delete('/staff/assistant-invites/'.$this->invite->id)
        ->assertRedirect('/staff/assistants')->assertSessionHasErrors(['invite' => 'Undangan ini tidak dapat dicabut.']);
    expect($this->invite->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['accepted', 'revoked', 'expired', 'waktu']);

it('D-83, domains/02-access-organization/ui.md §2.4: props tabel dibatasi dokter pemilik dan whitelist Resource termasuk status expired efektif', function () {
    $assignment = DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'assistant_user_id' => $this->assistant->id,
    ]);
    $this->invite->update(['expires_at' => now()]);
    $foreign = DoctorAssistantInvite::factory()->create();
    DoctorAssistantAssignment::factory()->create();
    $inactiveBranch = Branch::factory()->create(['is_active' => false]);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $inactiveBranch->id]);
    $secondBranch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $secondBranch->id]);
    $this->actingAs($this->owner)->get('/staff/assistants')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('staff/assistants/index')->where('assistants.data', [[
            'id' => $assignment->id, 'name' => $this->assistant->name, 'branch_id' => $this->branch->id,
            'branch_name' => $this->branch->name, 'branch_timezone' => $this->branch->timezone,
            'status' => 'pending_configuration', 'status_label' => 'Perlu Konfigurasi', 'created_at' => $assignment->created_at->toISOString(),
        ]])->where('invites.data', [[
            'id' => $this->invite->id, 'masked_code' => '********', 'branch_id' => $this->branch->id,
            'branch_name' => $this->branch->name, 'branch_timezone' => $this->branch->timezone,
            'status' => 'expired', 'status_label' => 'Kedaluwarsa', 'expires_at' => now()->toISOString(), 'can_revoke' => false,
        ]])->where('branches', [['id' => $this->branch->id, 'name' => $this->branch->name], ['id' => $secondBranch->id, 'name' => $secondBranch->name]])
        ->where('inviteSettings', ['valid_days_default' => 7, 'valid_days_min' => 1, 'valid_days_max' => 30]));
    expect($this->invite->refresh()->status)->toBe(InviteStatus::Pending);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-83: props daftar kosong dan seluruh label status sesuai enum tanpa mengubah status terminal', function () {
    $this->invite->update(['doctor_id' => DoctorAssistantInvite::factory()->create()->doctor_id]);
    $this->actingAs($this->owner)->get('/staff/assistants')->assertInertia(fn (Assert $page) => $page
        ->component('staff/assistants/index')->where('assistants.data', [])->where('invites.data', []));
    foreach (InviteStatus::cases() as $status) {
        DoctorAssistantInvite::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
            'status' => $status, 'expires_at' => $status === InviteStatus::Pending ? now()->addDay() : now()->subDay()]);
    }
    foreach (AssignmentStatus::cases() as $status) {
        DoctorAssistantAssignment::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'status' => $status]);
    }
    $this->get('/staff/assistants')->assertInertia(function (Assert $page) {
        // D-255: urutan awal berubah (asisten nama A-Z, undangan terbaru dulu), jadi label dicocokkan per status, bukan per indeks.
        $labelsByStatus = fn (array $cases) => collect($cases)->mapWithKeys(fn ($status) => [$status->value => $status->label()])->sortKeys()->all();
        $page->component('staff/assistants/index')->has('invites.data', 4)->has('assistants.data', 3)
            ->where('invites.data', fn ($rows) => collect($rows)->pluck('status_label', 'status')->sortKeys()->all() === $labelsByStatus(InviteStatus::cases()))
            ->where('assistants.data', fn ($rows) => collect($rows)->pluck('status_label', 'status')->sortKeys()->all() === $labelsByStatus(AssignmentStatus::cases()));
    });
});

it('D-62, D-64, D-83: route wajib login serta gerbang password dan persetujuan', function () {
    $this->get('/staff/assistants')->assertRedirect(route('login'));
    $this->post('/staff/assistant-invites')->assertRedirect(route('login'));
    $this->post('/staff/assistant-invites/accept')->assertRedirect(route('login'));
    $this->delete('/staff/assistant-invites/'.$this->invite->id)->assertRedirect(route('login'));
    foreach (['password', 'consent'] as $gate) {
        if ($gate === 'password') {
            $this->owner->update(['must_change_password' => true]);
            $this->assistant->update(['must_change_password' => true]);
        } else {
            $this->owner->update(['must_change_password' => false]);
            $this->assistant->update(['must_change_password' => false]);
            Consent::query()->delete();
        }
        $target = route($gate === 'password' ? 'temporary-password.edit' : 'consent.edit');
        $this->actingAs($this->owner)->get('/staff/assistants')->assertRedirect($target);
        $this->post('/staff/assistant-invites')->assertRedirect($target);
        $this->delete('/staff/assistant-invites/'.$this->invite->id)->assertRedirect($target);
        $this->actingAs($this->assistant)->post('/staff/assistant-invites/accept')->assertRedirect($target);
    }
});

it('D-83, Laravel CSRF: endpoint JSON tetap menolak token hilang dan menerima cookie XSRF yang valid', function () {
    $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });
    $page = $this->actingAs($this->owner)->get('/staff/assistants')->assertOk();
    $this->postJson('/staff/assistant-invites', ['branch_id' => $this->branch->id])->assertStatus(419);
    $xsrf = $page->getCookie('XSRF-TOKEN', false)->getValue();
    $this->withHeader('X-XSRF-TOKEN', $xsrf)->postJson('/staff/assistant-invites', ['branch_id' => $this->branch->id])->assertCreated();
});

it('D-83, security/07: kegagalan audit membatalkan perubahan undangan dan assignment', function (string $action) {
    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, fn () => throw new RuntimeException('Audit gagal.'));
    try {
        $operation = match ($action) {
            'create' => fn () => app(CreateAssistantInvite::class)->handle(['branch_id' => $this->branch->id, 'valid_days' => 7], $this->owner),
            'accept' => fn () => app(AcceptAssistantInvite::class)->handle($this->code, $this->assistant),
            'revoke' => fn () => app(RevokeAssistantInvite::class)->handle($this->invite, $this->owner),
        };
        expect($operation)->toThrow(RuntimeException::class, 'Audit gagal.');
    } finally {
        Event::forget($event);
    }
    expect($this->invite->refresh()->status)->toBe(InviteStatus::Pending)->and($this->invite->used_count)->toBe(0);
    $this->assertDatabaseCount('doctor_assistant_invites', 1);
    $this->assertDatabaseCount('doctor_assistant_assignments', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['create', 'accept', 'revoke']);
