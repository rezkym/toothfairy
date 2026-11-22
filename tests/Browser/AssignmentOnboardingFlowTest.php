<?php

use App\Enums\AssignmentStatus;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorAssistantInvite;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\SystemSetting;
use App\Models\User;

/**
 * ACCESS-05, TC-13, PRD §11.2 Onboarding; halaman `staff/onboarding/show` (design/06 §4, teks & pola D-94):
 * kerangka onboarding design/03 §8 (sidebar hanya "Onboarding" + "Keluar"), langkah bernomor `<ol>`, status ikon + teks,
 * tombol "Selesaikan onboarding", tidak bisa dilewati; kontrak D-92 (03-system-design §2.2), gerbang global D-92,
 * penerimaan kode D-83, sheet jadwal D-91 yang hanya mengubah state lokal (D-94 B).
 */
const ONBOARDING_SIDEBAR = '[data-sidebar="sidebar"]';
const ONBOARDING_NAV = '[data-sidebar="sidebar"] [data-test="nav-onboarding"]';
const ONBOARDING_STEPS = 'main ol[data-test="onboarding-steps"]';
const ONBOARDING_SESSIONS_UNCHANGED = 'Sesi yang sudah punya pendaftar tidak diubah otomatis.';

/** Asisten dengan assignment PendingConfiguration ke drg. Heidi Mariska di Cabang Cempaka (WIB), kuota default 9. */
function onboardingAssistant(?int $lateAfterMinutes = null): DoctorAssistantAssignment
{
    SystemSetting::factory()->create(['key' => 'default_session_capacity', 'value' => 9]);
    $doctor = User::factory()->doctor()->withCurrentConsent()->create()->doctor;
    $doctor->update(['display_name' => 'drg. Heidi Mariska', 'late_after_minutes' => $lateAfterMinutes]);
    $branch = Branch::factory()->create(['name' => 'Cabang Cempaka', 'timezone' => 'Asia/Jakarta']);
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

function onboardingHorizontalScroll(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

/** Jeda 0,3 dtk agar animasi buka sheet selesai sebelum Select dibuka (pola ScheduleManagementFlowTest). */
function onboardingPickOption(mixed $page, string $field, string $label): mixed
{
    return $page->wait(0.3)->click("#{$field}")->click('[role="option"]:has-text("'.$label.'")');
}

it('ACCESS-05, D-94: h1, judul, praktik, pengantar, tiga langkah <ol> berurutan, status, dan tombol utama', function () {
    $assignment = onboardingAssistant(15);

    $page = onboardingPage($assignment)
        ->assertTitleContains('Onboarding')
        ->assertScript('document.querySelector("main h1").textContent', 'Onboarding')
        ->assertSeeIn('[data-test="content-sheet"] header', 'drg. Heidi Mariska · Cabang Cempaka')
        ->assertSeeIn('[data-test="content-sheet"] header', 'Selesaikan semua langkah berikut sebelum mulai bekerja di praktik ini.')
        ->assertSeeIn('[data-test="step-invitation"] h2', 'Masukkan kode undangan')
        ->assertSeeIn('@step-invitation', 'Undangan dari drg. Heidi Mariska di Cabang Cempaka sudah diterima.')
        ->assertSeeIn('@step-invitation-status', 'Selesai')
        ->assertSeeIn('[data-test="step-late-tolerance"] h2', 'Toleransi keterlambatan dokter')
        ->assertSeeIn('@step-late-tolerance-status', 'Belum selesai')
        ->assertSeeIn('[data-test="step-practice-schedules"] h2', 'Jadwal praktik')
        ->assertSeeIn('@step-practice-schedules-status', 'Belum selesai')
        ->assertSeeIn('@complete-onboarding-button', 'Selesaikan onboarding')
        ->assertMissing('#code')
        ->assertDontSee('Lewati');

    expect($page->script("() => [...document.querySelectorAll('".ONBOARDING_STEPS." > li')].map((li) => li.dataset.test)"))
        ->toBe(['step-invitation', 'step-late-tolerance', 'step-practice-schedules'])
        ->and($page->script("() => [...document.querySelectorAll('".ONBOARDING_STEPS." > li [data-test\$=\"-status\"] svg')].length"))
        ->toBe(3)
        ->and($page->script('() => document.querySelector(\'[data-test="complete-onboarding-button"]\').disabled'))->toBeFalse();
});

it('ACCESS-05, D-94: langkah toleransi menampilkan nilai saat ini atau Belum diatur', function (?int $value, string $text, string $input) {
    $assignment = onboardingAssistant($value);

    onboardingPage($assignment)
        ->assertSeeIn('@step-late-tolerance', $text)
        ->assertSeeIn('label[for="late_after_minutes"]', 'Toleransi keterlambatan (menit)')
        ->assertValue('#late_after_minutes', $input)
        ->assertSeeIn('label[for="late_tolerance_confirmed"]', 'Saya sudah meninjau toleransi keterlambatan ini.');
})->with([
    [15, 'Toleransi saat ini: 15 menit', '15'],
    [null, 'Toleransi saat ini: Belum diatur', ''],
]);

it('ACCESS-05, D-91/D-94: langkah jadwal menampilkan baris jadwal pasangan assignment atau teks kosong', function () {
    $assignment = onboardingAssistant();
    $schedule = onboardingSchedule($assignment, ['day_of_week' => 2, 'start_time' => '08:00', 'end_time' => '12:00', 'session_duration_minutes' => 30, 'default_capacity' => 6, 'is_active' => false]);
    $other = PracticeSchedule::factory()->create(['day_of_week' => 5]);

    onboardingPage($assignment)
        ->assertSeeIn("@schedule-{$schedule->id}", 'Selasa')
        ->assertSeeIn("@schedule-{$schedule->id}", '08.00–12.00 WIB')
        ->assertSeeIn("@schedule-{$schedule->id}", '30 menit')
        ->assertSeeIn("@schedule-{$schedule->id}", 'Kuota default 6')
        ->assertSeeIn("[data-test=\"schedule-{$schedule->id}\"] [data-slot=\"badge\"]", 'Nonaktif')
        ->assertAttribute("@edit-schedule-{$schedule->id}", 'aria-label', 'Ubah jadwal Selasa 08.00–12.00 WIB')
        ->assertMissing("@schedule-{$other->id}")
        ->assertSeeIn('@add-schedule-button', 'Tambah jadwal')
        ->assertSeeIn('@step-practice-schedules', 'Perubahan jadwal disimpan saat Anda menekan Selesaikan onboarding.')
        ->assertSeeIn('label[for="schedules_confirmed"]', 'Saya sudah meninjau jadwal praktik ini.')
        ->assertDontSee('Belum ada jadwal praktik.');

    $schedule->delete();
    onboardingPage($assignment)
        ->assertSeeIn('@schedule-empty', 'Belum ada jadwal praktik. Tambah minimal satu jadwal aktif.');
});

// D-262 [lama: sidebar onboarding berisi Onboarding dan Keluar (D-94 A2) — diubah atas izin D-254 c]: Keluar hanya lewat menu avatar.
it('design/03 §8, D-94, D-262: kerangka onboarding hanya berisi menu Onboarding, tanpa Pengaturan akun dan Keluar di sidebar', function () {
    $assignment = onboardingAssistant();

    $page = onboardingPage($assignment)
        ->assertSeeIn(ONBOARDING_NAV, 'Onboarding')
        ->assertAttribute(ONBOARDING_NAV, 'href', '/staff/onboarding')
        ->assertAttribute('[data-sidebar="sidebar"] [data-sidebar="menu-button"][data-active="true"]', 'data-test', 'nav-onboarding')
        ->assertDontSeeIn(ONBOARDING_SIDEBAR, 'Keluar')
        ->assertMissing('[data-sidebar="sidebar"] [data-test="nav-account-settings"]')
        ->assertMissing('[data-sidebar="sidebar"] [data-test="nav-dashboard"]')
        ->assertDontSeeIn(ONBOARDING_SIDEBAR, 'Hari ini')
        ->assertDontSeeIn(ONBOARDING_SIDEBAR, 'Praktik')
        ->assertDontSeeIn(ONBOARDING_SIDEBAR, 'Pengaturan akun');

    expect($page->script("() => [...document.querySelectorAll('[data-sidebar=\"sidebar\"] [data-sidebar=\"menu-button\"]')].map((el) => el.textContent.trim())"))
        ->toBe(['Onboarding']);

    $page->click('@user-menu-trigger')
        ->assertPresent('@logout-button')
        ->assertDontSeeIn('[role="menu"]', 'Pengaturan akun');
});

it('ACCESS-05, MT-T2.5-02 butir 3, D-92: asisten pending yang membuka dashboard diarahkan otomatis ke halaman onboarding', function () {
    $assignment = onboardingAssistant();

    visit('/dashboard')->resize(1440, 900)
        ->assertPathIs("/staff/onboarding/{$assignment->id}")
        ->assertScript('document.querySelector("main h1").textContent', 'Onboarding')
        ->assertNoJavaScriptErrors();

    visit('/settings/profile')->resize(1440, 900)
        ->assertPathIs("/staff/onboarding/{$assignment->id}");
});

it('ACCESS-04/05, D-83/D-94: tanpa assignment langkah kode tampil, langkah lain terkunci, kode diterima lalu diarahkan ke praktik baru', function () {
    $assignment = onboardingAssistant();
    $assignment->update(['status' => AssignmentStatus::Revoked]);
    DoctorAssistantInvite::factory()->create([
        'doctor_id' => $assignment->doctor_id, 'branch_id' => $assignment->branch_id, 'code_hash' => hash('sha256', 'ABCDEFG2'),
    ]);

    $page = visit('/dashboard')->resize(1440, 900)
        ->assertPathIs('/staff/onboarding')
        ->assertScript('document.querySelector("main h1").textContent', 'Onboarding')
        ->assertSeeIn('@step-invitation-status', 'Belum selesai')
        ->assertSeeIn('label[for="code"]', 'Kode undangan')
        ->assertAttribute('#code', 'autocomplete', 'off')
        ->assertSeeIn('@use-code-button', 'Gunakan kode')
        ->assertSeeIn('@step-late-tolerance', 'Masukkan kode undangan lebih dulu.')
        ->assertSeeIn('@step-practice-schedules', 'Masukkan kode undangan lebih dulu.')
        ->assertMissing('#late_after_minutes')
        ->assertMissing('@add-schedule-button')
        ->assertDontSee('drg. Heidi Mariska · Cabang Cempaka')
        ->assertNoJavaScriptErrors();

    expect($page->script('() => document.querySelector(\'[data-test="complete-onboarding-button"]\').disabled'))->toBeTrue();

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

it('ACCESS-05, D-94: centang konfirmasi mengubah status langkah menjadi Selesai', function () {
    $assignment = onboardingAssistant(15);

    onboardingPage($assignment)
        ->click('#late_tolerance_confirmed')
        ->assertSeeIn('@step-late-tolerance-status', 'Selesai')
        ->assertSeeIn('@step-practice-schedules-status', 'Belum selesai')
        ->click('#schedules_confirmed')
        ->assertSeeIn('@step-practice-schedules-status', 'Selesai')
        ->click('#late_tolerance_confirmed')
        ->assertSeeIn('@step-late-tolerance-status', 'Belum selesai');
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

it('D-91/D-94: sheet Tambah jadwal tanpa Dokter/Cabang, deskripsi praktik, kuota default, dan hanya mengubah daftar lokal', function () {
    $assignment = onboardingAssistant(15);

    $page = onboardingPage($assignment)
        ->click('@add-schedule-button')
        ->assertSeeIn('[role="dialog"] h2', 'Tambah jadwal')
        ->assertSeeIn('[role="dialog"]', 'drg. Heidi Mariska · Cabang Cempaka')
        ->assertMissing('#doctor_id')
        ->assertMissing('#branch_id')
        ->assertMissing('#is_active')
        ->assertDontSeeIn('[role="dialog"]', ONBOARDING_SESSIONS_UNCHANGED)
        ->assertValue('#default_capacity', '9')
        ->assertSeeIn('@save-schedule-button', 'Simpan')
        ->assertSeeIn('@cancel-schedule-button', 'Kembali');

    onboardingPickOption($page, 'day_of_week', 'Rabu');
    $page->fill('#start_time', '09:00')
        ->fill('#end_time', '11:30')
        ->fill('#session_duration_minutes', '20')
        ->press('@save-schedule-button')
        ->assertMissing('[role="dialog"]')
        ->assertSeeIn('@schedule-new-0', 'Rabu')
        ->assertSeeIn('@schedule-new-0', '09.00–11.30 WIB')
        ->assertSeeIn('@schedule-new-0', '20 menit')
        ->assertDontSee('Belum ada jadwal praktik.')
        ->assertNoJavaScriptErrors();

    expect(PracticeSchedule::query()->count())->toBe(0);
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

it('D-91/D-94: sheet Ubah jadwal berisi nilai saat ini, alert warning, dan perubahan terkirim saat selesai', function () {
    $assignment = onboardingAssistant(15);
    $schedule = onboardingSchedule($assignment, ['day_of_week' => 2, 'start_time' => '08:00', 'end_time' => '12:00', 'session_duration_minutes' => 30, 'default_capacity' => 6, 'is_active' => false]);
    $untouched = onboardingSchedule($assignment, ['day_of_week' => 4, 'start_time' => '13:00', 'end_time' => '15:00', 'default_capacity' => 4]);
    $untouchedUpdatedAt = $untouched->updated_at;

    onboardingPage($assignment)
        ->click("@edit-schedule-{$schedule->id}")
        ->assertSeeIn('[role="dialog"] h2', 'Ubah jadwal')
        ->assertSeeIn('[role="dialog"]', 'drg. Heidi Mariska · Cabang Cempaka')
        ->assertSeeIn('[role="dialog"] [data-test="sessions-unchanged-alert"]', ONBOARDING_SESSIONS_UNCHANGED)
        ->assertSeeIn('#day_of_week', 'Selasa')
        ->assertValue('#start_time', '08:00')
        ->assertValue('#end_time', '12:00')
        ->assertValue('#session_duration_minutes', '30')
        ->assertValue('#default_capacity', '6')
        ->assertAttribute('#is_active', 'aria-checked', 'false')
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

it('D-93/D-94: galat baris jadwal baru tampil di bawah baris dan di field saat sheet dibuka lagi', function () {
    $assignment = onboardingAssistant(15);

    $page = onboardingPage($assignment)->click('@add-schedule-button');
    onboardingPickOption($page, 'day_of_week', 'Senin');
    $page->fill('#start_time', '10:00')
        ->fill('#end_time', '09:00')
        ->fill('#session_duration_minutes', '30')
        ->press('@save-schedule-button')
        ->assertMissing('[role="dialog"]')
        ->click('#late_tolerance_confirmed')
        ->click('#schedules_confirmed')
        ->press('@complete-onboarding-button')
        ->assertSeeIn('@schedule-new-0-error', 'Jam selesai harus setelah jam mulai.')
        ->assertPathIs("/staff/onboarding/{$assignment->id}")
        ->click('@edit-schedule-new-0')
        ->assertSeeIn('#end_time-error', 'Jam selesai harus setelah jam mulai.')
        ->assertAttribute('#end_time', 'aria-invalid', 'true')
        ->assertNoJavaScriptErrors();

    expect(PracticeSchedule::query()->count())->toBe(0)
        ->and($assignment->refresh()->status)->toBe(AssignmentStatus::PendingConfiguration);
});

it('design/07 §5, 08-testing §5A: keyboard — Spasi mencentang, Enter membuka sheet, Esc mengembalikan fokus, Enter mengirim', function () {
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

it('NFR-01, design/04 §1: tanpa scroll horizontal, satu h1 terlihat, target sentuh sesuai lebar', function () {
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
