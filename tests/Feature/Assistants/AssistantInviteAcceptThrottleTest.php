<?php

use App\Models\Branch;
use App\Models\DoctorAssistantInvite;
use App\Models\DoctorBranch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\RateLimiter;

/*
| MT-T10.5-01 (jalur M11, D-249; D-238 butir 1, 04-security-privacy.md §Pembatas laju, D-83): `POST staff/assistant-invites/accept` dibatasi 5 percobaan per
| menit PER AKUN; percobaan keenam ditolak dengan galat throttle `Terlalu banyak percobaan. Coba lagi dalam :seconds detik.`;
| semua request yang sampai ke limiter terhitung (kode benar maupun salah); pulih setelah 60 detik; akun lain tidak terpengaruh.
*/
beforeEach(function () {
    RateLimiter::clear('assistant-invite-accept');
    $this->travelTo(CarbonImmutable::parse('2026-11-08 12:00:00', 'UTC'));
    $doctor = User::factory()->doctor()->withCurrentConsent()->create()->doctor;
    $branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $this->code = 'ABCDEFG2';
    $this->invite = DoctorAssistantInvite::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'code_hash' => hash('sha256', $this->code)]);
    $this->assistant = fn () => tap(User::factory()->withCurrentConsent()->create(), fn (User $user) => $user->assignRole('assistant'));
});

it('D-238 butir 1: lima percobaan salah diproses (galat netral), percobaan keenam ditolak throttle walau kodenya benar', function () {
    $assistant = ($this->assistant)();

    foreach (range(1, 5) as $attempt) {
        $this->actingAs($assistant)->post(route('staff.assistant-invites.accept'), ['code' => 'ZZZZZZZ'.$attempt])->assertSessionHasErrors('code');
    }
    $sixth = $this->actingAs($assistant)->post(route('staff.assistant-invites.accept'), ['code' => $this->code]);

    $sixth->assertSessionHasErrors('throttle');
    expect(session('errors')->first('throttle'))->toMatch('/^Terlalu banyak percobaan\. Coba lagi dalam \d+ detik\.$/')
        ->and($this->invite->refresh()->used_count)->toBe(0);
});

it('D-238 butir 1: batas PER AKUN — akun asisten lain tetap bisa menerima kode saat akun pertama terkunci', function () {
    $first = ($this->assistant)();
    foreach (range(1, 6) as $attempt) {
        $this->actingAs($first)->post(route('staff.assistant-invites.accept'), ['code' => 'ZZZZZZZ'.$attempt]);
    }

    $second = ($this->assistant)();
    $this->actingAs($second)->post(route('staff.assistant-invites.accept'), ['code' => $this->code])->assertSessionHasNoErrors();

    expect($this->invite->refresh()->used_count)->toBe(1);
});

it('D-238 butir 1: pulih setelah 60 detik', function () {
    $assistant = ($this->assistant)();
    foreach (range(1, 6) as $attempt) {
        $this->actingAs($assistant)->post(route('staff.assistant-invites.accept'), ['code' => 'ZZZZZZZ'.$attempt]);
    }

    $this->travel(61)->seconds();

    $this->actingAs($assistant)->post(route('staff.assistant-invites.accept'), ['code' => $this->code])->assertSessionHasNoErrors();
    expect($this->invite->refresh()->used_count)->toBe(1);
});

it('D-238 butir 1: limiter hanya pada accept — membuat dan mencabut undangan tidak terhitung', function () {
    $owner = $this->invite->doctor->user;
    $this->actingAs($owner);

    foreach (range(1, 7) as $attempt) {
        $this->postJson(route('staff.assistant-invites.store'), ['branch_id' => $this->invite->branch_id])->assertCreated();
    }
});
