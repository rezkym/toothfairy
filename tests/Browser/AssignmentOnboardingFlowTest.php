<?php

use App\Enums\AssignmentStatus;
use App\Models\Branch;
use App\Models\BranchSessionQuota;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorAssistantInvite;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\User;

/**
 * ACCESS-05, TC-13, domains/02-access-organization/ui.md §2.5 Onboarding; halaman `staff/onboarding/show` (domains/02-access-organization/ui.md §2.5, teks & pola D-94):
 * kerangka onboarding design/03-layout-navigation.md §8 (sidebar hanya "Onboarding" + "Keluar"), langkah bernomor `<ol>`, status ikon + teks,
 * tombol "Selesaikan onboarding", tidak bisa dilewati; kontrak D-92 (domains/02-access-organization/backend.md §1 dan §3), gerbang global D-92,
 * penerimaan kode D-83, sheet jadwal D-91 yang hanya mengubah state lokal (D-94 B).
 */

/** Asisten dengan assignment PendingConfiguration ke drg. Heidi Mariska di Cabang Cempaka (WIB), kuota awal cabang 9. */
function onboardingAssistant(?int $lateAfterMinutes = null): DoctorAssistantAssignment
{
    $doctor = User::factory()->doctor()->withCurrentConsent()->create()->doctor;
    $doctor->update(['display_name' => 'drg. Heidi Mariska', 'late_after_minutes' => $lateAfterMinutes]);
    $branch = Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Cempaka', 'timezone' => 'Asia/Jakarta']);
    BranchSessionQuota::factory()->create(['branch_id' => $branch->id, 'initial_capacity' => 9, 'max_capacity' => 10]);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $assistant = User::factory()->withCurrentConsent()->create(['name' => 'Rina Asisten']);
    $assignment = DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'assistant_user_id' => $assistant->id,
    ]);
    test()->actingAs($assistant);

    return $assignment;
}

function onboardingSchedule(DoctorAssistantAssignment $assignment, array $attributes = []): PracticeSchedule
{
    return PracticeSchedule::factory()->create([
        'doctor_id' => $assignment->doctor_id, 'branch_id' => $assignment->branch_id, ...$attributes,
    ]);
}

function onboardingPage(DoctorAssistantAssignment $assignment, int $width = 1440): mixed
{
    return visit("/staff/onboarding/{$assignment->id}")->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

const ONBOARDING_SHEET_SETTLED = '() => { const dialog = document.querySelector(\'[role="dialog"]\'); return dialog !== null && dialog.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running"); }';

function onboardingHorizontalScroll(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

/**
 * Pilih opsi Select di dalam sheet. Menunggu animasi buka sheet selesai (bukan jeda tetap) sebelum Select dibuka,
 * pola `FormSheetLongSelectTest` (D-111 b).
 */
function onboardingPickOption(mixed $page, string $field, string $label): mixed
{
    return $page->assertScript(ONBOARDING_SHEET_SETTLED, true)->click("#{$field}")->click('[role="option"]:has-text("'.$label.'")');
}

it('ACCESS-04/05, D-83/D-94: tanpa assignment kode salah memberi galat dan fokus, kode benar diterima lalu diarahkan ke praktik baru', function () {
    $assignment = onboardingAssistant();
    $assignment->update(['status' => AssignmentStatus::Revoked]);
    DoctorAssistantInvite::factory()->create([
        'doctor_id' => $assignment->doctor_id, 'branch_id' => $assignment->branch_id, 'code_hash' => hash('sha256', 'ABCDEFG2'),
    ]);

    // Isi awal (label, langkah terkunci, tombol nonaktif) dibuktikan Vitest `pages/staff/onboarding/show.test.tsx`;
    // pengalihan gerbang dari /dashboard dibuktikan Feature `AssignmentOnboardingTest`.
    $page = visit('/dashboard')->resize(1440, 900)
        ->assertPathIs('/staff/onboarding')
        ->assertSeeIn('@step-invitation-status', 'Belum selesai')
        ->assertNoJavaScriptErrors();

    $page->fill('#code', 'ZZZZZZZZ')
        ->press('@use-code-button')
        ->assertSeeIn('#code-error', 'Kode undangan tidak dapat digunakan. Silakan minta kode baru kepada dokter.')
        ->assertAttribute('#code', 'aria-invalid', 'true')
        ->assertAttribute('#code', 'aria-describedby', 'code-error')
        ->assertScript('document.activeElement.id', 'code');

    $page->fill('#code', 'abcdefg2')
        ->press('@use-code-button')
        ->assertSee('Undangan berhasil diterima. Silakan selesaikan konfigurasi praktik.');

    $new = DoctorAssistantAssignment::query()->where('status', AssignmentStatus::PendingConfiguration)->sole();
    $page->assertPathIs("/staff/onboarding/{$new->id}")
        ->assertSeeIn('@step-invitation-status', 'Selesai')
        ->assertSeeIn('[data-test="content-sheet"] header', 'drg. Heidi Mariska · Cabang Cempaka')
        ->assertNoJavaScriptErrors();
});

it('TC-13, D-94: tidak bisa dilewati — tanpa konfirmasi galat tampil di checkbox dan fokus ke galat pertama', function () {
    $assignment = onboardingAssistant(15);
    onboardingSchedule($assignment);

    onboardingPage($assignment)
        ->press('@complete-onboarding-button')
        ->assertSeeIn('#late_tolerance_confirmed-error', 'Konfirmasi toleransi keterlambatan wajib disetujui.')
        ->assertSeeIn('#schedules_confirmed-error', 'Konfirmasi jadwal praktik wajib disetujui.')
        ->assertAttribute('#late_tolerance_confirmed', 'aria-invalid', 'true')
        ->assertAttribute('#late_tolerance_confirmed', 'aria-describedby', 'late_tolerance_confirmed-error')
        ->assertScript('document.activeElement.id', 'late_tolerance_confirmed')
        ->assertPathIs("/staff/onboarding/{$assignment->id}")
        ->assertNoJavaScriptErrors();

    expect($assignment->refresh()->status)->toBe(AssignmentStatus::PendingConfiguration);
});

it('TC-13, D-92/D-94: toleransi kosong dan tanpa jadwal aktif ditolak dengan pesan kontrak', function () {
    $assignment = onboardingAssistant();

    onboardingPage($assignment)
        ->click('#late_tolerance_confirmed')
        ->click('#schedules_confirmed')
        ->press('@complete-onboarding-button')
        ->assertSeeIn('#late_after_minutes-error', 'Toleransi keterlambatan wajib diisi.')
        ->assertScript('document.activeElement.id', 'late_after_minutes')
        ->fill('#late_after_minutes', '10')
        ->press('@complete-onboarding-button')
        ->assertSeeIn('@practice_schedules-error', 'Tambahkan atau aktifkan minimal satu jadwal praktik untuk dokter di cabang ini.')
        ->assertNoJavaScriptErrors();

    expect($assignment->refresh()->status)->toBe(AssignmentStatus::PendingConfiguration);
});

it('TC-13, ACCESS-05, D-92/D-94: selesai dengan jadwal baru mengaktifkan assignment, toast, dan pindah ke dashboard', function () {
    $assignment = onboardingAssistant();

    $page = onboardingPage($assignment)
        ->fill('#late_after_minutes', '20')
        ->click('#late_tolerance_confirmed')
        ->click('@add-schedule-button');
    onboardingPickOption($page, 'day_of_week', 'Senin');
    $page->fill('#start_time', '08:00')
        ->fill('#end_time', '10:00')
        ->fill('#session_duration_minutes', '30')
        ->press('@save-schedule-button')
        ->assertMissing('[role="dialog"]')
        ->click('#schedules_confirmed')
        ->press('@complete-onboarding-button')
        ->assertSee('Onboarding berhasil diselesaikan.')
        ->assertPathIs('/staff/dashboard')
        ->assertNoJavaScriptErrors();

    $assignment->refresh();
    $schedule = PracticeSchedule::query()->sole();
    expect($assignment->status)->toBe(AssignmentStatus::Active)
        ->and($assignment->configured_at)->not->toBeNull()
        ->and($assignment->doctor->refresh()->late_after_minutes)->toBe(20)
        ->and($schedule->doctor_id)->toBe($assignment->doctor_id)
        ->and($schedule->branch_id)->toBe($assignment->branch_id)
        ->and($schedule->day_of_week)->toBe(1)
        ->and(substr($schedule->start_time, 0, 5))->toBe('08:00')
        ->and(substr($schedule->end_time, 0, 5))->toBe('10:00')
        ->and($schedule->session_duration_minutes)->toBe(30)
        ->and($schedule->default_capacity)->toBe(9)
        ->and($schedule->is_active)->toBeTrue();
});

it('D-91/D-94: sheet Ubah jadwal — kuota dan Aktif diubah, perubahan terkirim saat selesai (isi sheet: Vitest)', function () {
    $assignment = onboardingAssistant(15);
    $schedule = onboardingSchedule($assignment, ['day_of_week' => 2, 'start_time' => '08:00', 'end_time' => '12:00', 'session_duration_minutes' => 30, 'default_capacity' => 6, 'is_active' => false]);
    $untouched = onboardingSchedule($assignment, ['day_of_week' => 4, 'start_time' => '13:00', 'end_time' => '15:00', 'default_capacity' => 4]);
    $untouchedUpdatedAt = $untouched->updated_at;

    onboardingPage($assignment)
        ->click("@edit-schedule-{$schedule->id}")
        ->assertSeeIn('[role="dialog"] h2', 'Ubah jadwal')
        ->fill('#default_capacity', '8')
        ->click('#is_active')
        ->press('@save-schedule-button')
        ->assertMissing('[role="dialog"]')
        ->assertSeeIn("[data-test=\"schedule-{$schedule->id}\"] [data-slot=\"badge\"]", 'Aktif')
        ->assertSeeIn("@schedule-{$schedule->id}", 'Kuota default 8')
        ->click('#late_tolerance_confirmed')
        ->click('#schedules_confirmed')
        ->press('@complete-onboarding-button')
        ->assertSee('Onboarding berhasil diselesaikan.')
        ->assertPathIs('/staff/dashboard');

    $schedule->refresh();
    expect($schedule->default_capacity)->toBe(8)
        ->and($schedule->is_active)->toBeTrue()
        ->and($untouched->refresh()->updated_at->equalTo($untouchedUpdatedAt))->toBeTrue()
        ->and($assignment->refresh()->status)->toBe(AssignmentStatus::Active);
});

it('design/06-accessibility.md §Fokus keyboard, 06-testing-pola-browser.md §Keyboard saja: keyboard — Spasi mencentang, Enter membuka sheet, Esc mengembalikan fokus, Enter mengirim', function () {
    $assignment = onboardingAssistant(15);
    onboardingSchedule($assignment);

    $page = onboardingPage($assignment);
    $page->script('() => document.getElementById("late_tolerance_confirmed").focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('#late_tolerance_confirmed', ['Space'])
        ->assertSeeIn('@step-late-tolerance-status', 'Selesai');

    $page->script('() => document.querySelector(\'[data-test="add-schedule-button"]\').focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@add-schedule-button', ['Enter'])
        ->assertPresent('[role="dialog"]')
        ->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true)
        ->keys('[role="dialog"]', ['Escape'])
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', 'add-schedule-button');

    $page->script('() => document.getElementById("schedules_confirmed").focus()');
    $page->keys('#schedules_confirmed', ['Space'])
        ->assertSeeIn('@step-practice-schedules-status', 'Selesai');

    $page->script('() => document.querySelector(\'[data-test="complete-onboarding-button"]\').focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@complete-onboarding-button', ['Enter'])
        ->assertSee('Onboarding berhasil diselesaikan.')
        ->assertPathIs('/staff/dashboard');

    expect($assignment->refresh()->status)->toBe(AssignmentStatus::Active);
});

it('NFR-01, design/04-components/01-buttons-forms.md §1: tanpa scroll horizontal, satu h1 terlihat, target sentuh sesuai lebar', function () {
    $assignment = onboardingAssistant(15);
    $assignment->branch->update(['name' => 'Cabang Dengan Nama Yang Cukup Panjang Sekali Untuk Menguji Tata Letak']);
    $schedule = onboardingSchedule($assignment, ['day_of_week' => 3, 'start_time' => '08:00', 'end_time' => '12:00']);

    $page = visit("/staff/onboarding/{$assignment->id}");

    foreach ([390, 768, 1440] as $width) {
        // refresh() memuat ulang halaman sehingga dialog yang terbuka di lebar sebelumnya tertutup lagi.
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $heading = $width >= 1024 ? 'main h1' : '[data-test="app-top-bar"] h1';

        $page->assertScript("document.querySelector('{$heading}').textContent", 'Onboarding')
            ->assertSeeIn("@schedule-{$schedule->id}", 'Rabu');
        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script(onboardingHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="complete-onboarding-button"]\').getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="add-schedule-button"]\').getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'label[for="late_tolerance_confirmed"]\').getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual(44, "lebar {$width}");

        $page->click('@add-schedule-button')->assertPresent('[role="dialog"]');
        expect($page->script(onboardingHorizontalScroll()))->toBeFalse("lebar {$width}");
    }
});

it('PK-23, PK-24, D-647, D-648, D-94: durasi di atas jam praktik ditolak di bawah barisnya, toleransi di atas jadwal terpanjang di bawah isiannya, dan tidak ada yang berubah; yang sah mengaktifkan assignment', function () {
    $assignment = onboardingAssistant();

    $page = onboardingPage($assignment)
        ->fill('#late_after_minutes', '121')
        ->click('#late_tolerance_confirmed')
        ->click('@add-schedule-button');
    onboardingPickOption($page, 'day_of_week', 'Senin');
    $page->fill('#start_time', '08:00')
        ->fill('#end_time', '10:00')
        ->fill('#session_duration_minutes', '121')
        ->press('@save-schedule-button')
        ->assertMissing('[role="dialog"]')
        ->click('#schedules_confirmed')
        ->press('@complete-onboarding-button')
        ->assertSeeIn('@schedule-new-0-error', 'Durasi sesi maksimal 120 menit, sepanjang jam praktik jadwal ini.')
        ->assertNoJavaScriptErrors();
    expect(PracticeSchedule::query()->count())->toBe(0)
        ->and($assignment->refresh()->status)->toBe(AssignmentStatus::PendingConfiguration);

    $page->click('@edit-schedule-new-0')
        ->assertScript(ONBOARDING_SHEET_SETTLED, true)
        ->assertSeeIn('#session_duration_minutes-error', 'Durasi sesi maksimal 120 menit, sepanjang jam praktik jadwal ini.')
        ->fill('#session_duration_minutes', '30')
        ->press('@save-schedule-button')
        ->assertMissing('[role="dialog"]')
        ->press('@complete-onboarding-button')
        ->assertSeeIn('#late_after_minutes-error', 'Toleransi keterlambatan maksimal 120 menit, sepanjang jam praktik atau sesi terpanjang dokter ini.')
        ->assertScript('document.activeElement.id', 'late_after_minutes')
        ->assertNoJavaScriptErrors();
    expect(PracticeSchedule::query()->count())->toBe(0)
        ->and($assignment->refresh()->status)->toBe(AssignmentStatus::PendingConfiguration)
        ->and($assignment->doctor->refresh()->late_after_minutes)->toBeNull();

    $page->fill('#late_after_minutes', '120')->press('@complete-onboarding-button')
        ->assertSee('Onboarding berhasil diselesaikan.')
        ->assertPathIs('/staff/dashboard')
        ->assertNoJavaScriptErrors();
    expect($assignment->refresh()->status)->toBe(AssignmentStatus::Active)
        ->and($assignment->doctor->refresh()->late_after_minutes)->toBe(120)
        ->and(PracticeSchedule::query()->sole()->session_duration_minutes)->toBe(30);
});
