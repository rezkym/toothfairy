<?php

use App\Enums\InviteStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantInvite;
use App\Models\DoctorBranch;
use App\Models\User;

/**
 * MT-T10.5-02 bagian 2 (jalur M11, D-249; D-241 butir 1, D-242 butir 5, design/04-components/05-overlays-feedback.md §2 dan §8): menu baris "Undangan asisten" di
 * `admin/doctors` untuk Admin cabang dan Superadmin; sheet daftar undangan tertunda (JSON), "Batalkan" dengan dialog konfirmasi.
 */
const FAR_FUTURE_INVITE = '2036-11-15 12:00:00';

/** Sheet terbuka (`data-state="open"`) dan semua animasinya selesai — syarat sebelum diukur (D-111 butir 6: ganti `->wait()` tetap). */
const INVITES_SHEET_SETTLED = '() => { const dialog = document.querySelector(\'[role="dialog"]\'); return dialog !== null && dialog.getAttribute("data-state") === "open" && dialog.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running"); }';

/** @return array{0: Branch, 1: Branch, 2: Doctor, 3: DoctorAssistantInvite, 4: DoctorAssistantInvite} */
function inviteListFixture(string $actor = 'admin'): array
{
    $a = Branch::factory()->create(['name' => 'Cabang Alpha']);
    $b = Branch::factory()->create(['name' => 'Cabang Beta']);
    $doctor = Doctor::factory()->create(['display_name' => 'drg. Lintas']);
    foreach ([$a, $b] as $branch) {
        DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    }
    $inviteA = DoctorAssistantInvite::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $a->id, 'expires_at' => FAR_FUTURE_INVITE]);
    $inviteB = DoctorAssistantInvite::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $b->id, 'expires_at' => FAR_FUTURE_INVITE]);
    DoctorAssistantInvite::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $a->id, 'status' => InviteStatus::Revoked, 'expires_at' => FAR_FUTURE_INVITE]);
    $user = User::factory()->withCurrentConsent()->create();
    if ($actor === 'admin') {
        $user = User::factory()->withCurrentConsent()->adminOf($a)->create();
    } else {
        $user->assignRole('superadmin');
        $user->givePermissionTo('branches.manage');
    }
    test()->actingAs($user);

    return [$a, $b, $doctor, $inviteA, $inviteB];
}

it('D-241 butir 1: Batalkan lewat dialog — toast, daftar diperbarui tanpa undangan itu, undangan lain tetap', function () {
    [, , $doctor, $inviteA] = inviteListFixture('superadmin');

    $page = visit('/admin/doctors')->resize(1440, 900)->refresh()
        ->click("@doctor-{$doctor->id}-menu")->click('Undangan asisten')
        ->click("@revoke-invite-{$inviteA->id}")
        ->assertSeeIn('[role="dialog"] h2', 'Batalkan undangan?')
        ->press('@confirm-revoke-invite-button')
        ->assertSee('Undangan asisten berhasil dicabut.')
        ->assertMissing("@revoke-invite-{$inviteA->id}")
        ->assertCount('[role="dialog"] [data-test^="doctor-invite-"]', 1)
        ->assertSeeIn('[role="dialog"]', 'Cabang Beta')
        ->assertNoJavaScriptErrors();

    expect($inviteA->refresh()->status)->toBe(InviteStatus::Revoked);
});

it('NFR-01, design/03-layout-navigation.md §6, design/06-accessibility.md §Keterbacaan, reflow, dan target sentuh, design/06-accessibility.md §Fokus keyboard: sheet dan dialog Batalkan tanpa scroll horizontal di 390/768/1440; fokus kembali ke menu', function () {
    [, , $doctor] = inviteListFixture('superadmin');
    $page = visit('/admin/doctors');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $page->click("@doctor-{$doctor->id}-menu")->click('Undangan asisten')->assertSeeIn('[role="dialog"]', 'Cabang Alpha')->assertScript(INVITES_SHEET_SETTLED);
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}")
            ->and($page->script('() => { const r = document.querySelector(\'[role="dialog"]\').getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth; }'))->toBeTrue("lebar {$width}");
        $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]')
            ->assertScript('document.activeElement.dataset.test', "doctor-{$doctor->id}-menu");
    }
});
