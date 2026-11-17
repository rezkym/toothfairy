<?php

use App\Enums\AssignmentStatus;
use App\Enums\InviteStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorAssistantInvite;
use App\Models\DoctorBranch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/*
| MT-T10.5-01 (jalur M11, D-249; D-241 butir 1, D-242 butir 5, DL-32, TC-36): daftar undangan TERTUNDA per dokter untuk Admin
| (hanya undangan di cabangnya) dan Superadmin (semua) — `GET admin/doctors/{doctor}/assistant-invites` (JSON, controller
| terpisah, tanpa kode undangan atau data rahasia).
*/
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-08 12:00:00', 'UTC'));
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor;
    $this->branchA = Branch::factory()->create(['name' => 'Cabang A']);
    $this->branchB = Branch::factory()->create(['name' => 'Cabang B']);
    foreach ([$this->branchA, $this->branchB] as $branch) {
        DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id]);
    }
    $this->makeInvite = fn (Branch $branch, array $attributes = []) => DoctorAssistantInvite::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $branch->id, 'created_by_user_id' => $this->owner->id, ...$attributes,
    ]);
    $this->url = fn (?Doctor $doctor = null): string => route('admin.doctors.assistant-invites.index', $doctor ?? $this->doctor);
    $this->superadmin = tap(User::factory()->withCurrentConsent()->create(), fn (User $user) => $user->assignRole('superadmin'));
});

it('D-241 butir 1: Superadmin melihat seluruh undangan tertunda dokter itu (semua cabang), urut ID, whitelist tanpa kode atau rahasia', function () {
    $a = ($this->makeInvite)($this->branchA);
    $b = ($this->makeInvite)($this->branchB);

    $response = $this->actingAs($this->superadmin)->getJson(($this->url)())->assertOk();

    expect($response->json('invites.*.id'))->toBe([$a->id, $b->id])
        ->and(array_keys($response->json('invites.0')))->toBe(['id', 'branch_id', 'branch_name', 'branch_timezone', 'status', 'status_label', 'expires_at', 'can_revoke'])
        ->and($response->json('invites.0.branch_name'))->toBe('Cabang A')->and($response->json('invites.0.status'))->toBe('pending')
        ->and($response->json('invites.0.can_revoke'))->toBeTrue()
        ->and($response->getContent())->not->toContain('code_hash')->not->toContain('created_by')->not->toContain($a->code_hash)->not->toContain('masked_code');
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('D-242 butir 5: Admin hanya melihat undangan di CABANGNYA untuk dokter itu', function () {
    $a = ($this->makeInvite)($this->branchA);
    ($this->makeInvite)($this->branchB);
    $admin = User::factory()->adminOf($this->branchA)->withCurrentConsent()->create();

    $response = $this->actingAs($admin)->getJson(($this->url)())->assertOk();

    expect($response->json('invites.*.id'))->toBe([$a->id]);
});

it('D-83: hanya undangan tertunda dan belum kedaluwarsa tampil — dicabut, diterima, kedaluwarsa, dan habis tidak', function () {
    $pending = ($this->makeInvite)($this->branchA);
    ($this->makeInvite)($this->branchA, ['status' => InviteStatus::Revoked]);
    ($this->makeInvite)($this->branchA, ['status' => InviteStatus::Accepted]);
    ($this->makeInvite)($this->branchA, ['expires_at' => now()]);
    ($this->makeInvite)($this->branchA, ['used_count' => 1, 'max_uses' => 1]);

    $this->actingAs($this->superadmin)->getJson(($this->url)())->assertOk()->assertJsonPath('invites.*.id', [$pending->id]);
});

it('D-242 butir 5, TC-36: Admin cabang tanpa praktik dokter itu 404; Admin tanpa cabang, dokter (termasuk pemilik), asisten, pasien 403; tamu 401; ID hilang 404', function () {
    ($this->makeInvite)($this->branchA);
    $outsider = User::factory()->adminOf(Branch::factory()->create())->withCurrentConsent()->create();
    $this->actingAs($outsider)->getJson(($this->url)())->assertNotFound();

    foreach ([
        tap(User::factory()->withCurrentConsent()->create(), fn (User $user) => $user->assignRole('admin')),
        $this->owner,
        User::factory()->doctor()->withCurrentConsent()->create(),
        tap(User::factory()->withCurrentConsent()->create(), function (User $user) {
            $user->assignRole('assistant');
            DoctorAssistantAssignment::factory()->create([
                'doctor_id' => $this->doctor->id, 'branch_id' => $this->branchA->id, 'assistant_user_id' => $user->id,
                'status' => AssignmentStatus::Active, 'configured_at' => now(),
            ]);
        }),
        tap(User::factory()->withCurrentConsent()->create(), fn (User $user) => $user->assignRole('patient')),
    ] as $actor) {
        $this->actingAs($actor)->getJson(($this->url)())->assertForbidden();
    }

    $this->actingAs($this->superadmin)->getJson(route('admin.doctors.assistant-invites.index', Doctor::query()->max('id') + 1000))->assertNotFound();
    auth()->forgetGuards();
    $this->getJson(($this->url)())->assertUnauthorized();
});

it('DL-32: jumlah query tetap sama untuk satu dan banyak undangan (tanpa N+1)', function () {
    ($this->makeInvite)($this->branchA);
    $this->actingAs($this->superadmin)->getJson(($this->url)())->assertOk();
    DB::enableQueryLog();
    $this->actingAs($this->superadmin)->getJson(($this->url)())->assertOk();
    $single = count(DB::getQueryLog());
    foreach (range(1, 5) as $i) {
        ($this->makeInvite)($i % 2 === 0 ? $this->branchA : $this->branchB);
    }
    DB::flushQueryLog();
    $this->actingAs($this->superadmin)->getJson(($this->url)())->assertOk();
    $many = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($many)->toBe($single);
});

it('D-241 butir 1: pemegang branches.manage non-Admin non-Superadmin ditolak 403 (otorisasi di server, bukan hanya tampilan)', function () {
    ($this->makeInvite)($this->branchA);
    $holder = User::factory()->withCurrentConsent()->create();
    $holder->assignRole('patient');
    $holder->givePermissionTo('branches.manage');

    $this->actingAs($holder)->getJson(($this->url)())->assertForbidden();
});
