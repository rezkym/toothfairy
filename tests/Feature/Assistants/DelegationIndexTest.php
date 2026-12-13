<?php

use App\Enums\AssignmentStatus;
use App\Enums\DelegationRequestStatus;
use App\Enums\DelegationStatus;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalEditDelegationRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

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
        ->component('staff/delegations/index', false)->has('delegations.data', 0)->has('assistants', 1)->has('fields', 8));
});

it('D-170, D-173: role selain dokter dan asisten dilarang', function (?string $role) {
    // Asisten tanpa assignment dialihkan gerbang onboarding global, jadi pakai asisten yang punya assignment aktif.
    $user = $role === 'assistant' ? $this->assistant : User::factory()->withCurrentConsent()->create();
    if ($role !== null) {
        $user->assignRole($role);
    }
    $this->actingAs($user)->get('/staff/delegations')->assertForbidden();
})->with([null, 'patient', 'admin', 'superadmin']);

it('D-170, D-173: admin dan superadmin tetap dilarang walau diberi permission assistants.manage', function (string $role) {
    $user = $role === 'assistant' ? $this->assistant : User::factory()->withCurrentConsent()->create();
    $user->assignRole($role);
    $user->givePermissionTo('assistants.manage');
    $this->actingAs($user)->get('/staff/delegations')->assertForbidden();
})->with(['admin', 'superadmin']);

it('D-170: tamu diarahkan ke login', function () {
    $this->get('/staff/delegations')->assertRedirect('/login');
});

it('D-170, DL-32: hanya delegasi milik dokter itu, terbaru dulu, dengan whitelist Resource tanpa kolom teknis', function () {
    $first = ($this->delegate)(['allowed_fields' => ['diagnosis', 'complaint'], 'can_manage_visibility' => true]);
    $second = ($this->delegate)(['allowed_fields' => ['odontogram']]);
    MedicalEditDelegation::factory()->create(); // dokter lain
    $this->actingAs($this->owner)->get('/staff/delegations')->assertInertia(fn (Assert $page) => $page
        ->component('staff/delegations/index', false)->has('delegations.data', 2)->where('delegations.data', [[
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
        ->where('delegations.data.0.id', $revoked->id)->where('delegations.data.0.status', 'revoked')->where('delegations.data.0.status_label', 'Dicabut')
        ->where('delegations.data.1.id', $expired->id)->where('delegations.data.1.status', 'expired')->where('delegations.data.1.status_label', 'Kedaluwarsa')
        ->where('delegations.data.2.id', $boundary->id)->where('delegations.data.2.status', 'active')->where('delegations.data.2.status_label', 'Aktif'));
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

it('ACCESS-10, D-173: asisten menerima hanya delegasi dan seluruh status permintaannya dengan whitelist persis', function () {
    $delegation = ($this->delegate)(['allowed_fields' => ['diagnosis'], 'status' => DelegationStatus::Revoked, 'revoked_at' => now()]);
    MedicalEditDelegation::factory()->create();
    $requests = [];
    foreach (DelegationRequestStatus::cases() as $status) {
        $requests[] = MedicalEditDelegationRequest::factory()->create([
            'doctor_id' => $this->doctor->id, 'assistant_user_id' => $this->assistant->id, 'branch_id' => $this->branch->id,
            'status' => $status, 'requested_fields' => ['diagnosis', 'complaint'], 'can_manage_visibility' => true,
            'review_note' => $status === DelegationRequestStatus::Rejected ? 'Catatan penolakan fiktif' : null,
        ]);
    }
    MedicalEditDelegationRequest::factory()->create(['doctor_id' => $this->doctor->id]);
    $expected = array_map(fn (MedicalEditDelegationRequest $item): array => [
        'id' => $item->id, 'doctor_id' => $this->doctor->id, 'doctor_name' => $this->doctor->display_name,
        'assistant_name' => $this->assistant->name, 'branch_id' => $this->branch->id,
        'branch_name' => $this->branch->name, 'branch_timezone' => $this->branch->timezone,
        'requested_fields' => [['value' => 'complaint', 'label' => 'Keluhan'], ['value' => 'diagnosis', 'label' => 'Diagnosis']],
        'requested_valid_until' => $item->requested_valid_until->toISOString(), 'can_manage_visibility' => true,
        'reason' => 'Alasan permintaan fiktif', 'status' => $item->status->value,
        'status_label' => match ($item->status) {
            DelegationRequestStatus::Pending => 'Menunggu', DelegationRequestStatus::Approved => 'Disetujui', DelegationRequestStatus::Rejected => 'Ditolak',
        }, 'review_note' => $item->review_note,
    ], array_reverse($requests));
    $this->assistant->givePermissionTo('assistants.manage');
    $this->actingAs($this->assistant)->get('/staff/delegations')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('staff/delegations/index', false)->where('delegations.data', [])->where('assistants', [])->where('requests.data', [])
        ->where('myDelegations.data', [[
            'id' => $delegation->id, 'assistant_name' => $this->assistant->name, 'branch_id' => $this->branch->id,
            'branch_name' => $this->branch->name, 'branch_timezone' => $this->branch->timezone,
            'allowed_fields' => [['value' => 'diagnosis', 'label' => 'Diagnosis']], 'can_manage_visibility' => false,
            'valid_until' => $delegation->valid_until->toISOString(), 'status' => 'revoked', 'status_label' => 'Dicabut',
            'doctor_id' => $this->doctor->id, 'doctor_name' => $this->doctor->display_name,
        ]])->where('myRequests.data', $expected)->where('doctorOptions', [[
            'doctor_id' => $this->doctor->id, 'doctor_name' => $this->doctor->display_name,
            'branch_id' => $this->branch->id, 'branch_name' => $this->branch->name, 'branch_timezone' => $this->branch->timezone,
        ]])->has('fields', 8)->where('prefill', null)->where('pendingDelegationRequestsCount', 0));
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-32, D-173: dokter hanya menerima pending sendiri termasuk yang basi, dengan key audiens asisten kosong', function () {
    $pending = MedicalEditDelegationRequest::factory()->create([
        'doctor_id' => $this->doctor->id, 'assistant_user_id' => $this->assistant->id, 'branch_id' => $this->branch->id,
        'requested_valid_until' => now()->subDay(), 'requested_fields' => [], 'can_manage_visibility' => true,
    ]);
    $latest = MedicalEditDelegationRequest::factory()->create(['doctor_id' => $this->doctor->id]);
    foreach ([DelegationRequestStatus::Approved, DelegationRequestStatus::Rejected] as $status) {
        MedicalEditDelegationRequest::factory()->create(['doctor_id' => $this->doctor->id, 'status' => $status]);
    }
    MedicalEditDelegationRequest::factory()->create();
    DoctorAssistantAssignment::query()->where('assistant_user_id', $this->assistant->id)->update(['status' => AssignmentStatus::Revoked]);
    $this->actingAs($this->owner)->get('/staff/delegations?request_doctor_id=1&request_branch_id=1')->assertInertia(fn (Assert $page) => $page
        ->has('requests.data', 2)->where('requests.data.0.id', $latest->id)->where('requests.data.1.id', $pending->id)
        ->where('requests.data.1.requested_fields', [])->where('requests.data.1.status_label', 'Menunggu')
        ->where('requests.data.1.reason', 'Alasan permintaan fiktif')->where('requests.data.1.can_manage_visibility', true)
        ->where('requests.data.1.review_note', null)->where('myDelegations.data', [])->where('myRequests.data', [])->where('doctorOptions', [])
        ->where('prefill', null)->where('pendingDelegationRequestsCount', 2));
});

it('D-173: opsi dokter dibatasi assignment aktif dan praktik aktif, riwayat tetap ada saat praktik nonaktif', function () {
    $delegation = ($this->delegate)();
    $other = User::factory()->doctor()->create()->doctor()->sole();
    $other->update(['display_name' => 'Aaa Dokter']);
    DoctorBranch::factory()->create(['doctor_id' => $other->id, 'branch_id' => $this->branch->id]);
    DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $other->id, 'assistant_user_id' => $this->assistant->id, 'branch_id' => $this->branch->id,
        'status' => AssignmentStatus::Active, 'configured_at' => now(),
    ]);
    $inactive = Branch::factory()->create(['is_active' => false]);
    DoctorBranch::factory()->create(['doctor_id' => $other->id, 'branch_id' => $inactive->id]);
    DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $other->id, 'assistant_user_id' => $this->assistant->id, 'branch_id' => $inactive->id, 'status' => AssignmentStatus::Active,
    ]);
    DoctorBranch::query()->where('doctor_id', $this->doctor->id)->update(['is_active' => false]);
    $this->actingAs($this->assistant)->get('/staff/delegations')->assertInertia(fn (Assert $page) => $page
        ->has('doctorOptions', 1)->where('doctorOptions.0.doctor_id', $other->id)->where('myDelegations.data.0.id', $delegation->id));
    // D-511, D-582: dokter nonaktif bukan opsi baru, riwayat delegasi tetap tampil; aktif lagi menjadi opsi kembali.
    $other->update(['is_active' => false]);
    $this->get('/staff/delegations')->assertInertia(fn (Assert $page) => $page->where('doctorOptions', [])->has('myDelegations.data', 1));
    $other->update(['is_active' => true]);
    $this->get('/staff/delegations')->assertInertia(fn (Assert $page) => $page->has('doctorOptions', 1)->where('doctorOptions.0.doctor_id', $other->id));
    DoctorAssistantAssignment::query()->where('doctor_id', $other->id)->update(['status' => AssignmentStatus::Revoked]);
    $this->get('/staff/delegations')->assertInertia(fn (Assert $page) => $page->where('doctorOptions', [])->has('myDelegations.data', 1));
});

it('D-173: prefill hanya dari pasangan opsi aktif dan parameter yang sah', function () {
    $valid = ['request_doctor_id' => $this->doctor->id, 'request_branch_id' => $this->branch->id, 'request_can_manage_visibility' => '1'];
    $this->actingAs($this->assistant)->get('/staff/delegations?'.http_build_query($valid))->assertInertia(fn (Assert $page) => $page
        ->where('prefill', ['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'can_manage_visibility' => true]));
    unset($valid['request_can_manage_visibility']);
    $this->get('/staff/delegations?'.http_build_query($valid))->assertInertia(fn (Assert $page) => $page->where('prefill.can_manage_visibility', false));
    foreach ([[], ['request_doctor_id' => $this->doctor->id], [...$valid, 'request_doctor_id' => 'abc'],
        [...$valid, 'request_doctor_id' => ['1']], [...$valid, 'request_branch_id' => 999999],
        [...$valid, 'request_can_manage_visibility' => 'true'], [...$valid, 'request_branch_id' => '-1'],
        [...$valid, 'request_doctor_id' => '999999999999999999999999999999']] as $query) {
        $this->get('/staff/delegations?'.http_build_query($query))->assertOk()->assertInertia(fn (Assert $page) => $page->where('prefill', null));
    }
    DoctorBranch::query()->update(['is_active' => false]);
    $this->get('/staff/delegations?'.http_build_query($valid))->assertInertia(fn (Assert $page) => $page->where('prefill', null));
});

it('D-92, D-173: permission request-change dan gerbang global tetap berlaku bagi asisten', function () {
    Role::findByName('assistant')->revokePermissionTo('medical-records.request-change');
    $this->assistant->givePermissionTo('assistants.manage');
    $this->actingAs($this->assistant)->get('/staff/delegations')->assertForbidden();
    Role::findByName('assistant')->givePermissionTo('medical-records.request-change');
    DoctorAssistantAssignment::query()->update(['status' => AssignmentStatus::PendingConfiguration]);
    $this->get('/staff/delegations')->assertRedirect(route('staff.onboarding.show', DoctorAssistantAssignment::query()->sole()));
    DoctorAssistantAssignment::query()->update(['status' => AssignmentStatus::Revoked]);
    $this->get('/staff/delegations')->assertRedirect(route('staff.onboarding.index'));
});

it('D-32, D-173: shared count hanya pending dokter sendiri lintas halaman, selain dokter nol', function () {
    $pending = MedicalEditDelegationRequest::factory()->create(['doctor_id' => $this->doctor->id]);
    MedicalEditDelegationRequest::factory()->create(['doctor_id' => $this->doctor->id, 'status' => DelegationRequestStatus::Approved]);
    MedicalEditDelegationRequest::factory()->create();
    $this->get('/login')->assertInertia(fn (Assert $page) => $page->where('pendingDelegationRequestsCount', 0));
    $this->actingAs($this->owner)->get('/settings/profile')->assertInertia(fn (Assert $page) => $page->where('pendingDelegationRequestsCount', 1));
    $this->post('/staff/delegation-requests/'.$pending->id.'/reject', ['review_note' => 'Tidak diperlukan'])->assertRedirect();
    $this->get('/settings/profile')->assertInertia(fn (Assert $page) => $page->where('pendingDelegationRequestsCount', 0));
    foreach ([$this->assistant, User::factory()->withCurrentConsent()->create()->assignRole('superadmin'),
        User::factory()->withCurrentConsent()->create()->assignRole('patient'),
        User::factory()->withCurrentConsent()->create()->assignRole('doctor')] as $actor) {
        $actor->givePermissionTo('assistants.manage');
        $this->actingAs($actor)->get('/settings/profile')->assertInertia(fn (Assert $page) => $page->where('pendingDelegationRequestsCount', 0));
    }
    MedicalEditDelegationRequest::factory()->create(['doctor_id' => $this->doctor->id]);
    Role::findByName('doctor')->revokePermissionTo('assistants.manage');
    $this->actingAs($this->owner)->get('/settings/profile')->assertInertia(fn (Assert $page) => $page->where('pendingDelegationRequestsCount', 0));
});

it('D-173: query permintaan delegasi dan opsi asisten tidak bertambah sesuai banyaknya baris', function (string $audience) {
    $count = function () use ($audience): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($audience === 'doctor' ? $this->owner : $this->assistant)->get('/staff/delegations')->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };
    $make = function (): void {
        $other = User::factory()->doctor()->create()->doctor()->sole();
        $branch = Branch::factory()->create();
        DoctorBranch::factory()->create(['doctor_id' => $other->id, 'branch_id' => $branch->id]);
        DoctorAssistantAssignment::factory()->create([
            'doctor_id' => $other->id, 'assistant_user_id' => $this->assistant->id, 'branch_id' => $branch->id, 'status' => AssignmentStatus::Active,
        ]);
        MedicalEditDelegation::factory()->create(['doctor_id' => $other->id, 'assistant_user_id' => $this->assistant->id, 'branch_id' => $branch->id]);
        MedicalEditDelegationRequest::factory()->create(['doctor_id' => $this->doctor->id]);
        MedicalEditDelegationRequest::factory()->create(['doctor_id' => $other->id, 'assistant_user_id' => $this->assistant->id, 'branch_id' => $branch->id]);
    };
    $make();
    $count();
    $one = $count();
    foreach (range(1, 4) as $index) {
        $make();
    }
    expect($count())->toBe($one);
})->with(['doctor', 'assistant']);
