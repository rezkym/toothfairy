<?php

use App\Enums\AssignmentStatus;
use App\Enums\DelegationStatus;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\MedicalEditDelegation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-11-12 12:00:00', 'UTC'));
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $this->delegate = fn (array $attributes = []): MedicalEditDelegation => MedicalEditDelegation::factory()->create([
        'doctor_id' => $this->doctor->id, 'assistant_user_id' => $this->assistant->id, 'branch_id' => $this->branch->id,
        'valid_until' => now()->addDay(), ...$attributes,
    ]);
});

it('ACCESS-10, D-170: dokter dengan assistants.manage membuka halaman delegasi dengan kunci props lengkap', function () {
    $this->actingAs($this->owner)->get('/staff/delegations')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('staff/delegations/index', false)->has('delegations', 0)->has('assistants', 1)->has('fields', 8));
});

it('D-170: selain dokter berprofil dilarang', function (?string $role) {
    // Asisten tanpa assignment dialihkan gerbang onboarding global, jadi pakai asisten yang punya assignment aktif.
    $user = $role === 'assistant' ? $this->assistant : User::factory()->withCurrentConsent()->create();
    if ($role !== null) {
        $user->assignRole($role);
    }
    $this->actingAs($user)->get('/staff/delegations')->assertForbidden();
})->with([null, 'patient', 'assistant', 'admin', 'superadmin']);

it('D-170: asisten, admin, dan superadmin tetap dilarang walau diberi permission assistants.manage', function (string $role) {
    $user = $role === 'assistant' ? $this->assistant : User::factory()->withCurrentConsent()->create();
    $user->assignRole($role);
    $user->givePermissionTo('assistants.manage');
    $this->actingAs($user)->get('/staff/delegations')->assertForbidden();
})->with(['assistant', 'admin', 'superadmin']);

it('D-170: tamu diarahkan ke login', function () {
    $this->get('/staff/delegations')->assertRedirect('/login');
});

it('D-170, DL-32: hanya delegasi milik dokter itu, terbaru dulu, dengan whitelist Resource tanpa kolom teknis', function () {
    $first = ($this->delegate)(['allowed_fields' => ['diagnosis', 'complaint'], 'can_manage_visibility' => true]);
    $second = ($this->delegate)(['allowed_fields' => ['odontogram']]);
    MedicalEditDelegation::factory()->create(); // dokter lain
    $this->actingAs($this->owner)->get('/staff/delegations')->assertInertia(fn (Assert $page) => $page
        ->component('staff/delegations/index', false)->has('delegations', 2)->where('delegations', [[
            'id' => $second->id, 'assistant_name' => $this->assistant->name, 'branch_id' => $this->branch->id,
            'branch_name' => $this->branch->name, 'branch_timezone' => $this->branch->timezone,
            'allowed_fields' => [['value' => 'odontogram', 'label' => 'Odontogram']], 'can_manage_visibility' => false,
            'valid_until' => $second->valid_until->toISOString(), 'status' => 'active', 'status_label' => 'Aktif',
        ], [
            'id' => $first->id, 'assistant_name' => $this->assistant->name, 'branch_id' => $this->branch->id,
            'branch_name' => $this->branch->name, 'branch_timezone' => $this->branch->timezone,
            'allowed_fields' => [['value' => 'complaint', 'label' => 'Keluhan'], ['value' => 'diagnosis', 'label' => 'Diagnosis']],
            'can_manage_visibility' => true, 'valid_until' => $first->valid_until->toISOString(), 'status' => 'active', 'status_label' => 'Aktif',
        ]]));
});

it('D-38, D-170: status efektif Aktif, Kedaluwarsa (lewat valid_until), Dicabut; tepat di valid_until masih Aktif; tanpa mengubah DB', function () {
    $boundary = ($this->delegate)(['valid_until' => now()]);
    $expired = ($this->delegate)(['valid_until' => now()->subSecond()]);
    $revoked = ($this->delegate)(['status' => DelegationStatus::Revoked, 'revoked_at' => now(), 'valid_until' => now()->addDay()]);
    $this->actingAs($this->owner)->get('/staff/delegations')->assertInertia(fn (Assert $page) => $page
        ->where('delegations.0.id', $revoked->id)->where('delegations.0.status', 'revoked')->where('delegations.0.status_label', 'Dicabut')
        ->where('delegations.1.id', $expired->id)->where('delegations.1.status', 'expired')->where('delegations.1.status_label', 'Kedaluwarsa')
        ->where('delegations.2.id', $boundary->id)->where('delegations.2.status', 'active')->where('delegations.2.status_label', 'Aktif'));
    expect($expired->refresh()->status)->toBe(DelegationStatus::Active);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-169, D-170, D-171: opsi asisten hanya assignment Active dokter ini dengan praktik dan cabang aktif; field tanpa internal_note', function () {
    $inactiveBranch = Branch::factory()->create(['is_active' => false]);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $inactiveBranch->id]);
    $pivotOff = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $pivotOff->id, 'is_active' => false]);
    $second = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $second->id]);
    $other = User::factory()->assistantOf($this->doctor, $second)->create(['name' => 'Aaa Asisten']);
    foreach ([$inactiveBranch, $pivotOff] as $branch) {
        User::factory()->assistantOf($this->doctor, $branch)->create();
    }
    foreach ([AssignmentStatus::PendingConfiguration, AssignmentStatus::Revoked] as $status) {
        DoctorAssistantAssignment::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'status' => $status]);
    }
    User::factory()->assistantOf(User::factory()->doctor()->create()->doctor()->sole(), $this->branch)->create();
    $this->actingAs($this->owner)->get('/staff/delegations')->assertInertia(fn (Assert $page) => $page
        ->where('assistants', [[
            'assistant_user_id' => $other->id, 'name' => 'Aaa Asisten', 'branch_id' => $second->id, 'branch_name' => $second->name,
            'branch_timezone' => $second->timezone,
        ], [
            'assistant_user_id' => $this->assistant->id, 'name' => $this->assistant->name, 'branch_id' => $this->branch->id, 'branch_name' => $this->branch->name,
            'branch_timezone' => $this->branch->timezone,
        ]])->where('fields', [
            ['value' => 'complaint', 'label' => 'Keluhan'], ['value' => 'findings', 'label' => 'Hasil pemeriksaan'],
            ['value' => 'diagnosis', 'label' => 'Diagnosis'], ['value' => 'treatment', 'label' => 'Tindakan'],
            ['value' => 'medication', 'label' => 'Obat/resep'], ['value' => 'summary', 'label' => 'Ringkasan pemeriksaan'],
            ['value' => 'recommendation', 'label' => 'Rekomendasi perawatan'], ['value' => 'odontogram', 'label' => 'Odontogram'],
        ]));
});

it('D-170: jumlah query tidak bertambah menurut jumlah delegasi (tanpa N+1)', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->owner)->get('/staff/delegations')->assertOk();

        return count(DB::getQueryLog());
    };
    ($this->delegate)();
    $count(); // pemanasan cache role/permission (bukan bagian yang diukur)
    $one = $count();
    foreach (range(1, 4) as $i) {
        MedicalEditDelegation::factory()->create(['doctor_id' => $this->doctor->id, 'valid_until' => now()->addDay()]);
    }
    expect($count())->toBe($one);
});
