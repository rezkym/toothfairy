<?php

use App\Enums\InviteStatus;
use App\Models\Branch;
use App\Models\DoctorAssistantInvite;
use App\Models\DoctorBranch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/*
| MT-T10.5-02 bagian 1 (jalur M11, D-249; D-237 butir 4, D-241 butir 1): penanda `can_revoke` pada props `invites` halaman
| `staff/assistants/index` mengikuti aturan server (tertunda, belum kedaluwarsa, belum habis), sehingga frontend tidak menyalin aturan.
*/
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-18 12:00:00', 'UTC'));
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->owner->doctor->id, 'branch_id' => $this->branch->id]);
    $this->make = fn (array $attributes = []) => DoctorAssistantInvite::factory()->create([
        'doctor_id' => $this->owner->doctor->id, 'branch_id' => $this->branch->id, 'created_by_user_id' => $this->owner->id, ...$attributes,
    ]);
});

it('can_revoke true hanya untuk undangan tertunda yang belum kedaluwarsa dan belum habis', function () {
    $pending = ($this->make)();
    $revoked = ($this->make)(['status' => InviteStatus::Revoked]);
    $accepted = ($this->make)(['status' => InviteStatus::Accepted]);
    $expired = ($this->make)(['expires_at' => now()]);
    $used = ($this->make)(['used_count' => 1, 'max_uses' => 1]);

    $this->actingAs($this->owner)->get('/staff/assistants')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('invites.data', fn ($invites) => collect($invites)->pluck('can_revoke', 'id')->all() === [
            $used->id => false, $expired->id => false, $accepted->id => false, $revoked->id => false, $pending->id => true, // D-255: terbaru dulu
        ]));
});

it('props undangan tetap tanpa kode atau hash; hanya satu kunci baru can_revoke', function () {
    $invite = ($this->make)();

    $response = $this->actingAs($this->owner)->get('/staff/assistants')->assertOk();
    $response->assertInertia(fn (Assert $page) => $page->where('invites.data.0', function ($row) {
        $keys = collect($row)->keys()->all();
        sort($keys);

        return $keys === ['branch_id', 'branch_name', 'branch_timezone', 'can_revoke', 'expires_at', 'id', 'masked_code', 'status', 'status_label'];
    }));
    expect($response->getContent())->not->toContain($invite->code_hash);
});
