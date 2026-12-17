<?php

use App\Enums\AppointmentStatus;
use App\Enums\SessionDelayReason;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalRecord;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;

require_once __DIR__.'/AssistantCalendarHelpers.php';

// Jam test dibekukan ke tengah hari tetap (P3-5, lihat `calFreezeClock`): sesi tidak pernah melewati tengah malam.
beforeEach(fn () => calFreezeClock());

/**
 * F2-BR: alur ujung-ke-ujung kalender dashboard asisten (D-306..D-312; domains/08-assistant-calendar/backend.md §1, domains/08-assistant-calendar/ui.md §2 dan §3, domains/08-assistant-calendar/ui-calendar-grid.md §3.1–§3.7, domains/08-assistant-calendar/ui-panels.md §3.9–§3.13,
 * design/06-accessibility.md §Kalender asisten). Kontrak data (props, JSON detail/riwayat, Policy, query) sudah dibuktikan Feature `tests/Feature/Calendar`
 * dan komponen oleh Vitest: di sini hanya yang butuh browser nyata (tampilan terhitung, keyboard/fokus, tumpukan panel,
 * perilaku Inertia di P-LAPORAN §4). Jam test dibekukan ke 12.00 WIB hari ini untuk test dan server browser (`calFreezeClock`,
 * P3-5; dulu waktu nyata dan gagal sekitar 23.20–23.50): sesi dibuat berjalan di hari lokal cabang WIB (mulai ≤ 30 menit lalu).
 *
 * F2-BR2 (v2, D-313..D-324): test v1 yang bertentangan dengan keputusan v2 diganti di sini dengan harapan setara atau lebih
 * ketat (domains/08-assistant-calendar/tests.md §2); harapan v2 baru ada di `AssistantCalendarV2Test.php`. Helper bersama: `AssistantCalendarHelpers.php`.
 */
it('D-307, domains/08-assistant-calendar/ui.md §1, domains/08-assistant-calendar/ui-calendar-grid.md §3.1 [v2 D-313, D-318, D-319]: asisten murni membuka /dashboard dan melihat kalender (toolbar dengan tanggal-judul, kolom dokter, pita sesi berlabel kecil, kotak; h1 hanya untuk pembaca layar)', function () {
    [, $doctor, , $session, $appointments] = calFixture(['Siti Aminah' => AppointmentStatus::Registered, 'Budi Santoso' => AppointmentStatus::Waiting]);
    $range = $session->starts_at->setTimezone('Asia/Jakarta')->format('H.i').'–'.$session->ends_at->setTimezone('Asia/Jakarta')->format('H.i');

    // v1 "@calendar-filter-date" (pemilih berbingkai) diganti tanggal sebagai judul yang juga pemicu pemilih [D-319 (4), domains/08-assistant-calendar/ui.md §2.2].
    $page = calPage()
        ->assertTitleContains('Dashboard')
        ->assertPresent(CAL_FRAME)
        ->assertPresent('@calendar-date-title')
        ->assertAttributeContains('@calendar-date-title', 'aria-label', ', ubah tanggal')
        ->assertPresent('@calendar-view')
        ->assertPresent('@calendar-filter-doctor')
        ->assertSeeIn('@calendar-count', '2 janji temu')
        ->assertPresent("@calendar-column-header-doctor-{$doctor->id}")
        ->assertSeeIn("@calendar-column-header-doctor-{$doctor->id}", 'drg. Rina Wijaya')
        ->assertPresent("@calendar-session-{$session->id}")
        // v1 header blok ("Cabang Utama", "Terisi 2/5") diganti label kecil "{jam}–{jam} · 2/5"; cabang dan terisi pindah ke
        // `aria-label`/`title` pita [D-318 (1), domains/08-assistant-calendar/ui-calendar-grid.md §3.1, domains/08-assistant-calendar/ui.md §4].
        ->assertSeeIn("@calendar-session-label-{$session->id}", "{$range} · 2/5")
        ->assertAttributeContains("@calendar-session-{$session->id}", 'aria-label', 'Cabang Utama')
        ->assertAttributeContains("@calendar-session-{$session->id}", 'aria-label', 'terisi 2 dari 5')
        ->assertAttributeContains("@calendar-session-{$session->id}", 'title', 'Cabang Utama')
        ->assertSeeIn(calCard($appointments['Siti Aminah']), 'Siti Aminah')
        ->assertSeeIn(calCard($appointments['Siti Aminah']), 'Terdaftar')
        ->assertSeeIn(calCard($appointments['Budi Santoso']), 'Budi Santoso')
        // Tanpa banner BOOK-17 [D-315].
        ->assertMissing('@dashboard-pending-alert');

    expect($page->script('() => location.pathname'))->toBe('/staff/dashboard')
        ->and($page->script('() => document.querySelector(\'[role="region"][aria-label="Kalender sesi"]\') !== null'))->toBeTrue()
        ->and($page->script('() => document.querySelectorAll("main h1").length'))->toBe(1)
        ->and($page->script('() => document.querySelector("main h1").textContent'))->toBe('Dashboard')
        // `sr-only` [D-319 (5)]: tetap di DOM, tidak tampak (kotak 1×1px terpotong).
        ->and($page->script('() => { const r = document.querySelector("main h1").getBoundingClientRect(); const s = getComputedStyle(document.querySelector("main h1")); return r.width <= 1 && r.height <= 1 && s.position === "absolute"; }'))->toBeTrue('h1 hanya untuk pembaca layar');
});

it('D-307: dokter dan admin tetap melihat dashboard lama, bukan kalender', function (string $role) {
    $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    $user = $role === 'doctor'
        ? User::factory()->doctor()->withCurrentConsent()->create()
        : User::factory()->adminOf($branch)->withCurrentConsent()->create();
    if ($role === 'doctor') {
        DoctorBranch::factory()->create(['doctor_id' => $user->doctor->id, 'branch_id' => $branch->id]);
    }
    test()->actingAs($user);

    $page = calPage()->assertMissing(CAL_FRAME)->assertMissing('@calendar-view');

    expect($page->script('() => document.querySelector("main h1").textContent'))->toBe('Dashboard');
})->with(['doctor', 'admin']);

it('NFR-01, domains/08-assistant-calendar/ui.md §2.2 dan §2.4, domains/08-assistant-calendar/ui-calendar-grid.md §3.4, domains/08-assistant-calendar/ui.md §6.2 [v2 D-314, D-319 (4) (7), D-324 (9); D-360]: 390/768/1440 tanpa scroll horizontal halaman; di 390 tampilan Hari satu dokter selebar bingkai tanpa "Semua dokter"; kotak 32px desktop dan ≥44px ponsel; toolbar satu baris hanya ≥1280', function () {
    [$assistant, $doctor, $branch, $session] = calFixture(['Siti Aminah' => AppointmentStatus::Registered, 'Budi Santoso' => AppointmentStatus::Waiting]);
    calSecondDoctor($assistant, $branch, $session);

    // Satu baris toolbar = rentang vertikal tanggal-judul, Hari/Minggu, dan Dokter saling beririsan.
    $oneRow = '() => { const rects = ["calendar-date-title", "calendar-view", "calendar-filter-doctor"].map((id) => document.querySelector(`[data-test="${id}"]`).getBoundingClientRect()); return Math.max(...rects.map((r) => r.top)) < Math.min(...rects.map((r) => r.bottom)); }';

    // Pola K1 (06-testing-pola-browser.md §Pola K1: satu kunjungan, tiga lebar): halaman dibuka sekali, tiap lebar `resize` + `refresh`. Sebelumnya `calPage()` per lebar
    // (kunjungan + refresh = 6 navigasi) sempat habis waktu 5 dtk saat F2 paralel berbeban tinggi (T2-LAPORAN).
    $page = visit('/dashboard');
    foreach ([390 => 844, 768 => 1024, 1440 => 900] as $width => $height) {
        $page->resize($width, $height)->refresh()->assertNoJavaScriptErrors()->assertPresent(CAL_FRAME)
            ->assertScript('() => window.innerWidth', $width);

        expect($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue("lebar {$width}: halaman tanpa scroll horizontal")
            ->and($page->script('() => document.body.scrollWidth <= window.innerWidth'))->toBeTrue("lebar {$width}: body tanpa scroll horizontal");

        $frame = $page->script('() => { const f = document.querySelector(\'[data-test="calendar-frame"]\'); return { scroll: f.scrollWidth, client: f.clientWidth, inside: f.getBoundingClientRect().right <= window.innerWidth }; }');
        expect($frame['inside'])->toBeTrue("lebar {$width}: bingkai kalender di dalam layar")
            ->and($page->script($oneRow))->toBe($width >= 1280, "lebar {$width}: toolbar satu baris hanya ≥1280px, dua baris di bawahnya");

        $heights = $page->script('() => [...document.querySelectorAll(\'[data-test^="calendar-card-"]\')].map((card) => card.getBoundingClientRect().height)');
        expect($heights)->not->toBeEmpty("lebar {$width}: ada kotak");
        foreach ($heights as $boxHeight) {
            $width < 768
                ? expect($boxHeight)->toBeGreaterThanOrEqual(44, "lebar {$width}: target sentuh kotak ≥44px di ponsel")
                : expect($boxHeight)->toEqualWithDelta(32, 0.5, "lebar {$width}: kotak 32px di desktop");
        }

        if ($width === 390) {
            // v1 "kalender bergeser di bingkainya" diganti satu dokter per layar, kolom selebar bingkai [D-319 (7)].
            expect($page->script('() => document.querySelectorAll(\'[data-test^="calendar-column-header-"]\').length'))->toBe(1, 'lebar 390: satu kolom dokter')
                ->and($page->script("() => document.querySelector('[data-test=\"calendar-column-header-doctor-{$doctor->id}\"]') !== null"))->toBeTrue('lebar 390: dokter pertama')
                ->and($frame['scroll'])->toBeLessThanOrEqual($frame['client'], 'lebar 390: kolom selebar bingkai, tanpa geser mendatar');

            // Pemilih dokter ponsel tanpa "Semua dokter" [D-324 (9)].
            $page->click('@calendar-filter-doctor')->assertPresent('[role="option"]');
            $options = $page->script('() => [...document.querySelectorAll(\'[role="option"]\')].map((option) => option.textContent.trim())');
            expect($options)->toContain('drg. Rina Wijaya')->toContain('drg. Budi Hartono')
                ->and(collect($options)->filter(fn ($text) => str_contains($text, 'Semua'))->all())->toBe([], 'lebar 390: tanpa pilihan "Semua dokter"');
            $page->keys('[role="listbox"]', ['Escape'])->assertMissing('[role="option"]');
        }
    }
});

it('design/06-accessibility.md §Kalender asisten, domains/08-assistant-calendar/ui-calendar-grid.md §3.4, domains/08-assistant-calendar/ui.md §3.8: Tab ke kartu, panah antar-kartu, Enter membuka detail; Esc menutup panel teratas saja dan fokus kembali ke kartu', function () {
    [, , , , $appointments] = calFixture(['Siti Aminah' => AppointmentStatus::InService, 'Budi Santoso' => AppointmentStatus::Waiting]);
    $first = $appointments['Siti Aminah'];
    $second = $appointments['Budi Santoso'];
    // Wizard aktif hanya bila kunjungan + catatan ada.
    MedicalRecord::factory()->create(['visit_id' => Visit::factory()->create(['appointment_id' => $first->id])->id, 'complaint' => 'Sakit gigi']);

    $page = calPage();

    // Tab dari awal halaman sampai fokus mendarat di kartu aktif (roving tabindex: tepat satu kartu di urutan Tab).
    expect($page->script('() => document.querySelectorAll(\'[data-test^="calendar-card-"]:not([tabindex="-1"])\').length'))->toBe(1);
    $landed = false;
    for ($i = 0; $i < 40 && ! $landed; $i++) {
        $page->keys('html > body', ['Tab']);
        $landed = str_starts_with((string) $page->script(CAL_ACTIVE), 'calendar-card-');
    }
    expect($landed)->toBeTrue('Tab mencapai kartu kalender');
    $page->assertScript(CAL_ACTIVE, "calendar-card-{$first->id}");

    // Panah bawah/atas pindah antar-kartu dalam kolom; fokus terlihat (cincin) di kartu tujuan.
    $page->keys(calCard($first), ['ArrowDown'])->assertScript(CAL_ACTIVE, "calendar-card-{$second->id}")
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys(calCard($second), ['ArrowUp'])->assertScript(CAL_ACTIVE, "calendar-card-{$first->id}");

    // Enter membuka panel detail; fokus awal ke judul panel; kartu bertanda terbuka.
    $page->keys(calCard($first), ['Enter'])
        ->assertPresent(CAL_DETAIL)
        ->assertScript(calHas(CAL_DETAIL, 'Siti Aminah'), true)
        ->assertAttribute(calCard($first), 'aria-expanded', 'true')
        ->assertScript('() => document.activeElement?.tagName', 'H2');

    // Tumpukan dua panel: Esc menutup hanya panel teratas (wizard), detail tetap terbuka.
    $page->click('button:has-text("Edit catatan pemeriksaan")')->assertPresent(CAL_WIZARD)->assertSeeIn(CAL_WIZARD, 'Catatan Pemeriksaan');
    // Esc baru dikirim setelah wizard menjadi lapisan Radix teratas (pendengar Esc terpasang), bukan sekadar fokus di judulnya:
    // fokus `h2` mendahului pemasangan pendengar satu render (BR2 putaran 3, R2c S1). Fokus awal tetap di judul wizard.
    $page->assertScript('() => document.activeElement?.closest(\'[data-test="calendar-panel-wizard"]\') !== null && document.activeElement?.tagName === "H2"', true)
        ->assertScript(calPanelReady(CAL_WIZARD), true);
    $page->keys(CAL_WIZARD.' h2', ['Escape'])->assertMissing(CAL_WIZARD)->assertPresent(CAL_DETAIL);
    $page->assertScript('() => document.activeElement?.textContent?.includes("Edit catatan pemeriksaan") ?? false', true);

    // Esc lagi menutup detail; fokus kembali ke kartu pemicu.
    $page->assertScript(calPanelReady(CAL_DETAIL), true)->keys(CAL_DETAIL.' h2', ['Escape'])->assertMissing(CAL_DETAIL)
        ->assertScript(CAL_ACTIVE, "calendar-card-{$first->id}")
        ->assertAttribute(calCard($first), 'aria-expanded', 'false');
});

it('domains/08-assistant-calendar/ui-panels.md §3.10–§3.11, domains/08-assistant-calendar/ui.md §3.8, D-312 U2/U3: klik kartu → detail (skeleton lalu isi) → wizard langkah 1 → Lanjut → langkah 2 → riwayat bertumpuk → ">" → Batal/Esc + dialog buang isian', function () {
    [, , , , $appointments] = calFixture(['Siti Aminah' => AppointmentStatus::InService]);
    $appointment = $appointments['Siti Aminah'];
    // Wizard aktif: kunjungan + catatan ada; tanpa delegasi asisten hanya mengirim permintaan (request_change).
    $visit = Visit::factory()->create(['appointment_id' => $appointment->id]);
    MedicalRecord::factory()->create(['visit_id' => $visit->id, 'complaint' => 'Sakit gigi', 'findings' => 'Karies']);

    $page = calPage();
    // Skeleton hanya sesaat: dicatat oleh pengamat DOM sebelum klik, lalu dibuktikan pernah muncul.
    $page->script('() => { window.__skeletonSeen = false; new MutationObserver(() => { if (document.querySelector(\'[data-test="appointment-detail-loading"]\')) { window.__skeletonSeen = true; } }).observe(document.body, { childList: true, subtree: true }); return true; }');

    $page->click(calCard($appointment))
        ->assertPresent(CAL_DETAIL)
        ->assertSeeIn(CAL_DETAIL, 'Detail Pendaftaran')
        ->assertSeeIn(CAL_DETAIL, $appointment->reference_number)
        ->assertScript(calHas(CAL_DETAIL, 'Siti Aminah'), true)
        ->assertMissing('@appointment-detail-loading')
        ->assertScript('() => window.__skeletonSeen', true);

    $page->click('button:has-text("Edit catatan pemeriksaan")');
    // Catatan sudah berisi → tombol hijau "Edit…"; langkah 1 terbuka dengan stepper.
    $page->assertPresent(CAL_WIZARD)
        ->assertSeeIn(CAL_WIZARD.' [aria-label="Langkah catatan pemeriksaan"]', 'LANGKAH 1')
        ->assertScript('() => document.querySelector(\'[data-test="calendar-panel-wizard"] [aria-label="Langkah catatan pemeriksaan"] li[aria-current="step"]\')?.textContent.includes("Langkah 1") ?? false', true)
        ->assertScript('() => document.querySelectorAll(\'[data-test="calendar-panel-wizard"] [aria-label="Langkah catatan pemeriksaan"] li[aria-current="step"]\').length', 1)
        ->assertPresent('#wizard-complaint');
    $page->click(CAL_WIZARD.' button:has-text("Lanjut")')
        ->assertScript('() => document.querySelector(\'[data-test="calendar-panel-wizard"] [aria-label="Langkah catatan pemeriksaan"] li[aria-current="step"]\')?.textContent.includes("Langkah 2") ?? false', true)
        ->assertPresent('#wizard-diagnosis');

    // Panel ketiga: riwayat kunjungan menumpuk di atas wizard; wizard menjadi inert.
    $page->click(CAL_WIZARD.' button:has-text("Lihat riwayat kunjungan")')
        ->assertPresent(CAL_HISTORY)
        ->assertSeeIn(CAL_HISTORY, 'Riwayat Kunjungan')
        ->assertScript('() => document.querySelector(\'[data-test="calendar-panel-wizard"]\').inert', true);
    expect($page->script('() => document.querySelectorAll(\'[data-test^="calendar-panel-"]:not([data-test="calendar-panel-overlay"])\').length'))->toBe(3);

    // ">" (Tutup panel) menutup hanya riwayat; wizard tetap di langkah 2.
    $page->click(CAL_HISTORY.' button[aria-label="Tutup panel"]')->assertMissing(CAL_HISTORY)->assertPresent(CAL_WIZARD)
        ->assertPresent('#wizard-diagnosis')
        ->assertScript('() => document.querySelector(\'[data-test="calendar-panel-wizard"]\').inert', false);

    // Isian tidak berubah: Batal menutup wizard tanpa dialog. Lalu buka lagi, ubah isian → Batal memunculkan dialog buang.
    $page->click(CAL_WIZARD.' button:has-text("Batal")')->assertMissing(CAL_WIZARD)->assertMissing('@discard-changes-dialog');
    $page->click('button:has-text("Edit catatan pemeriksaan")')->assertPresent(CAL_WIZARD)
        ->type('#wizard-complaint', ' kambuh')
        ->click(CAL_WIZARD.' button:has-text("Batal")')
        ->assertPresent('@discard-changes-dialog')
        ->assertSeeIn('@discard-changes-dialog', 'Buang isian yang belum disimpan?');
    // "Kembali" menutup dialog saja; wizard dan isiannya utuh. Esc pada wizard berisi menampilkan dialog lagi; "Buang" menutup wizard.
    $page->click('[data-test="discard-changes-dialog"] button:has-text("Kembali")')->assertMissing('@discard-changes-dialog')->assertPresent(CAL_WIZARD);
    expect($page->script('() => document.getElementById("wizard-complaint").value'))->toContain('kambuh');
    $page->assertScript(calPanelReady(CAL_WIZARD), true)->keys('#wizard-complaint', ['Escape'])->assertPresent('@discard-changes-dialog');
    $page->click('[data-test="discard-changes-dialog"] button:has-text("Buang")')->assertMissing(CAL_WIZARD)->assertMissing('@discard-changes-dialog')->assertPresent(CAL_DETAIL);
    expect(MedicalRecord::query()->where('visit_id', $visit->id)->value('complaint'))->toBe('Sakit gigi');
});

it('domains/08-assistant-calendar/backend.md §1 (rantai simpan wizard), D-308, D-312 U2: simpan wizard direct sebagian → PATCH lalu permintaan perubahan; DB berubah; tombol menjadi "Edit catatan pemeriksaan ✓"', function () {
    [$assistant, $doctor, , , $appointments] = calFixture(['Siti Aminah' => AppointmentStatus::InService]);
    $appointment = $appointments['Siti Aminah'];
    // Delegasi hanya keluhan + hasil pemeriksaan (langsung); diagnosis dkk. lewat permintaan perubahan.
    [$visit, $record] = calExamFixture($assistant, $doctor, $appointment, ['complaint', 'findings']);
    $versionBefore = $record->version;

    $page = calPage()->click(calCard($appointment))->assertPresent(CAL_DETAIL)
        ->assertSeeIn(CAL_DETAIL, 'Edit catatan pemeriksaan');

    $page->click('button:has-text("Edit catatan pemeriksaan")')->assertPresent(CAL_WIZARD)
        ->assertSeeIn(CAL_WIZARD, 'langsung disimpan')
        ->assertPresent('#wizard-complaint')
        ->type('#wizard-complaint', 'Sakit gigi geraham kanan');
    $page->click(CAL_WIZARD.' button:has-text("Lanjut")')->assertPresent('#wizard-diagnosis')
        ->assertScript(calHas(CAL_WIZARD, 'Dikirim ke dokter sebagai permintaan.'), true)
        ->type('#wizard-diagnosis', 'Pulpitis irreversibel');
    $page->assertSeeIn(CAL_WIZARD, 'Menunggu dokter');
    $page->click(CAL_WIZARD.' button:has-text("Lanjut")')->click(CAL_WIZARD.' button:has-text("Lanjut")')
        ->assertPresent('#wizard-reason')
        ->type('#wizard-reason', 'Hasil pemeriksaan ulang')
        ->click(CAL_WIZARD.' button:has-text("Simpan")');

    // Wizard menutup; detail memuat ulang dengan ringkasan simpan dan tombol hijau tetap "Edit … ✓".
    $page->assertMissing(CAL_WIZARD)->assertPresent(CAL_DETAIL)
        ->assertSeeIn('@save-summary', 'Tersimpan:')
        ->assertSeeIn('@save-summary', 'Menunggu persetujuan dokter:')
        ->assertSeeIn(CAL_DETAIL.' button:has-text("Edit catatan pemeriksaan")', 'Edit catatan pemeriksaan');
    expect($page->script('() => document.querySelector(\'[data-test="calendar-panel-detail"] button.bg-success-solid\')?.textContent ?? null'))->toContain('Edit catatan pemeriksaan');

    $record->refresh();
    expect($record->complaint)->toBe('Sakit gigi geraham kanan')
        ->and($record->diagnosis)->toBe('Pulpitis') // di luar delegasi: tidak ditimpa langsung, hanya diusulkan
        ->and($record->version)->toBeGreaterThan($versionBefore);
    $request = MedicalChangeRequest::query()->where('medical_record_id', $record->id)->sole();
    expect($request->requested_by_user_id)->toBe($assistant->id)
        ->and($request->proposed_values)->toMatchArray(['diagnosis' => 'Pulpitis irreversibel'])
        ->and($request->reason)->toBe('Hasil pemeriksaan ulang');
});

it('domains/08-assistant-calendar/ui-panels.md §3.10, domains/08-assistant-calendar/backend.md §1: aksi status dari dropdown (check-in) mengubah status kartu tanpa pindah halaman', function () {
    [, , , , $appointments] = calFixture(['Siti Aminah' => AppointmentStatus::Registered]);
    $appointment = $appointments['Siti Aminah'];

    $page = calPage();
    $page->script('() => { window.__calendarMark = "tetap"; return true; }');
    $page->click(calCard($appointment))->assertPresent(CAL_DETAIL)
        ->assertScript(calHas(CAL_DETAIL, 'Terdaftar'), true)
        ->click(CAL_DETAIL.' button[aria-label="Status: Terdaftar"]')
        ->assertSeeIn('[role="menu"]', 'Check-in')
        ->click('[role="menuitem"]:has-text("Check-in")');

    // Kartu di kalender dan badge di panel berganti; tanpa navigasi (penanda window tetap, path sama, panel tetap terbuka).
    $page->assertSeeIn(calCard($appointment), 'Menunggu')
        ->assertPresent(CAL_DETAIL)
        ->assertScript('() => window.__calendarMark ?? null', 'tetap')
        ->assertScript('() => location.pathname', '/staff/dashboard');
    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Waiting);
});

it('D-640, D-639, domains/08-assistant-calendar/ui-panels.md §3.10, design/06-accessibility.md §Fokus keyboard: Pulihkan ke antrean saat sesi penuh membuka dialog "Sesi sudah penuh" (fokus awal Kembali, Esc tanpa perubahan); "Tetap pulihkan" memulihkan melewati kuota tanpa pindah halaman', function () {
    [, , , , $appointments] = calFixture(['Siti Aminah' => AppointmentStatus::NoShow, 'Budi Santoso' => AppointmentStatus::Waiting, 'Ani Lestari' => AppointmentStatus::Registered], capacity: 2);
    $appointment = $appointments['Siti Aminah'];
    $dialog = '[data-test="status-confirm-dialog"]';
    $message = 'Kuota sesi ini sudah penuh. Konfirmasi untuk tetap memulihkan Siti Aminah ke antrean.';

    $page = calPage();
    $page->script('() => { window.__calendarMark = "tetap"; return true; }');
    $page->click(calCard($appointment))->assertPresent(CAL_DETAIL)
        ->click(CAL_DETAIL.' button[aria-label="Status: Tidak Hadir"]')
        ->keys('[role="menuitem"]:has-text("Pulihkan ke antrean")', ['Enter'])
        ->assertPresent($dialog)
        ->assertSeeIn($dialog, 'Sesi sudah penuh')
        ->assertSeeIn($dialog, $message)
        ->assertScript('() => document.activeElement.textContent.trim()', 'Kembali')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->assertScript('() => document.querySelectorAll(\'[role="alert"]\').length', 0);
    expect($appointment->fresh()->status)->toBe(AppointmentStatus::NoShow);

    $page->keys($dialog, ['Escape'])->assertMissing($dialog);
    expect($appointment->fresh()->status)->toBe(AppointmentStatus::NoShow);

    $page->click(CAL_DETAIL.' button[aria-label="Status: Tidak Hadir"]')
        ->click('[role="menuitem"]:has-text("Pulihkan ke antrean")')
        ->assertSeeIn($dialog, 'Sesi sudah penuh')
        ->click($dialog.' button:has-text("Tetap pulihkan")')
        ->assertMissing($dialog)
        ->assertSeeIn(calCard($appointment), 'Menunggu')
        ->assertScript('() => window.__calendarMark ?? null', 'tetap');
    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Waiting);
});

it('D-494, D-636, domains/08-assistant-calendar/ui-panels.md §3.10: dropdown Status tidak menawarkan Check-in dan Tandai Tidak Hadir untuk pendaftaran di luar hari sesi', function () {
    [$assistant, $doctor, $branch] = calFixture();
    $startsAt = CarbonImmutable::parse(CarbonImmutable::now('Asia/Jakarta')->addDay()->toDateString().' 08:00:00', 'Asia/Jakarta')->utc();
    $tomorrow = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'capacity' => 5, 'starts_at' => $startsAt, 'ends_at' => $startsAt->addHours(4),
    ]);
    $appointment = calAppointment($tomorrow, 'Siti Aminah', AppointmentStatus::Registered, 1);

    $page = calPage();
    $page->click('button[aria-label="Hari berikutnya"]')->assertPresent(calCard($appointment))
        ->click(calCard($appointment))->assertPresent(CAL_DETAIL)
        ->click(CAL_DETAIL.' button[aria-label="Status: Terdaftar"]')
        ->assertPresent('[role="menu"]')
        ->assertDontSeeIn('[role="menu"]', 'Check-in')
        ->assertDontSeeIn('[role="menu"]', 'Tandai Tidak Hadir');
    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Registered);
});

it('N2, domains/08-assistant-calendar/ui-calendar-grid.md §3.3, domains/08-assistant-calendar/ui.md §3.8, domains/08-assistant-calendar/ui-panels.md §3.13, D-309, D-312 U5 [v2 D-318 (6)]: "Daftarkan" di pita tampak saat hover/fokus → panel walk-in → daftar pasien → ringkasan sukses → "Selesai" → kotak baru tersorot "Baru"', function () {
    [, , , $session] = calFixture(['Budi Santoso' => AppointmentStatus::Registered]);
    $patient = Patient::factory()->create(['name' => 'Siti Aminah', 'phone' => '6281234567890']);
    $range = $session->starts_at->setTimezone('Asia/Jakarta')->format('H.i').'–'.$session->ends_at->setTimezone('Asia/Jakarta')->format('H.i');
    $opacity = '() => getComputedStyle(document.querySelector(\'[data-test="calendar-free-space"]\')).opacity';

    // v1 "Daftarkan pasien (sisa 4)" selalu tampak diganti "Daftarkan" yang tampak saat hover pita atau fokus, dengan nama
    // lengkap di `aria-label` [D-318 (6), domains/08-assistant-calendar/ui-calendar-grid.md §3.3, domains/08-assistant-calendar/ui.md §4]. Kuota tetap disebut di nama aksesibel.
    $page = calPage()->assertPresent('@calendar-free-space')
        ->assertAttribute('@calendar-free-space', 'aria-label', "Daftarkan pasien walk-in di sesi {$range} WIB, sisa kuota 4")
        ->assertScript($opacity, '0');
    $page->hover("@calendar-session-{$session->id}")->assertScript($opacity, '1')
        ->assertSeeIn('@calendar-free-space', 'Daftarkan');
    $page->click('@calendar-free-space')
        ->assertPresent(CAL_WALK_IN)
        ->assertSeeIn(CAL_WALK_IN.' h2', 'Daftarkan pasien')
        ->assertSeeIn('@walk-in-session', 'drg. Rina Wijaya')
        ->assertSeeIn('@walk-in-session', 'Cabang Utama')
        ->assertSeeIn('@walk-in-session', 'Sisa kuota 4');

    // Tombol daftar nonaktif beralasan sampai pasien dipilih dan identitas dicek (pola halaman walk-in).
    $page->assertSeeIn('#walk-in-reason', 'Pilih pasien dulu');
    $page->type('#walk-in-search', 'Siti')->click('@walk-in-search-submit')
        ->click("@walk-in-result-{$patient->id}")
        ->assertSeeIn('@walk-in-selected-patient', 'Siti Aminah')
        ->assertSeeIn('#walk-in-reason', 'Centang "Identitas pasien sudah dicek" dulu');
    $page->click('#booking-identity-verified')->assertMissing('#walk-in-reason')
        ->click(CAL_WALK_IN.' footer button:has-text("Daftarkan pasien")');

    // Ringkasan sukses di panel yang sama; fokus pindah ke judul sukses; kuota di kalender sudah berkurang oleh reload.
    $page->assertPresent('@walk-in-success')
        ->assertSeeIn('@walk-in-success', 'Pasien terdaftar')
        ->assertSeeIn('@walk-in-success', 'Siti Aminah')
        ->assertSeeIn('@walk-in-success', 'Nomor antrean 2')
        ->assertScript('() => document.activeElement?.tagName', 'H3');
    $appointment = Appointment::query()->where('patient_id', $patient->id)->sole();
    expect($appointment->status)->toBe(AppointmentStatus::Registered)->and($appointment->queue_number)->toBe(2);

    // "Selesai" menutup panel; kartu baru ada dan tersorot "Baru"; kartu lama tidak.
    $page->click('[data-test="walk-in-success"] ~ footer button:has-text("Selesai")')->assertMissing(CAL_WALK_IN)
        ->assertPresent(calCard($appointment))
        ->assertSeeIn(calCard($appointment), 'Baru')
        ->assertSeeIn("@calendar-session-label-{$session->id}", '· 2/5')
        ->assertAttributeContains("@calendar-session-{$session->id}", 'aria-label', 'terisi 2 dari 5');
    // N2 (pengecualian §16.3): fokus ada di KARTU BARU, bukan di tombol walk-in.
    $page->assertScript(CAL_ACTIVE, "calendar-card-{$appointment->id}");
    expect($page->script('() => [...document.querySelectorAll(\'[data-test^="calendar-card-"]\')].filter((card) => card.textContent.includes("Baru")).length'))->toBe(1);
});

it('D-309, domains/08-assistant-calendar/backend.md §5 [v2 D-318, keputusan user R2a T4]: kuota penuh — alasan server tampak hanya saat hover/fokus pita dan selalu ada di title/aria-label pita; tidak bisa membuka walk-in', function () {
    [, , , $session] = calFixture(['Siti Aminah' => AppointmentStatus::Registered, 'Budi Santoso' => AppointmentStatus::Waiting], 2);
    $opacity = '() => getComputedStyle(document.querySelector(\'[data-test="calendar-free-space"]\')).opacity';

    // v1 header blok "Penuh" + alasan selalu tampak diganti: "penuh" dan alasan di `aria-label`/`title` pita, teks alasan
    // tampak saat hover di tempat "Daftarkan" (D-318 mengganti sebagian D-309; domains/08-assistant-calendar/ui-calendar-grid.md §3.3, domains/08-assistant-calendar/ui.md §4).
    $page = calPage()
        ->assertAttributeContains("@calendar-session-{$session->id}", 'aria-label', ', penuh')
        ->assertAttributeContains("@calendar-session-{$session->id}", 'aria-label', 'Kuota penuh.')
        ->assertAttributeContains("@calendar-session-{$session->id}", 'title', 'Kuota penuh.')
        ->assertAttribute('@calendar-free-space', 'aria-disabled', 'true')
        ->assertScript($opacity, '0');
    $page->hover("@calendar-session-{$session->id}")->assertScript($opacity, '1')
        ->assertSeeIn('@calendar-free-space', 'Kuota penuh.');

    expect($page->script('() => document.querySelector(\'[data-test="calendar-free-space"]\').tagName'))->not->toBe('BUTTON')
        ->and($page->script('() => document.querySelectorAll(\'[data-test="calendar-session-'.$session->id.'"] button[aria-label^="Daftarkan pasien walk-in"]\').length'))->toBe(0);
    $page->click('@calendar-free-space')->assertMissing(CAL_WALK_IN);
});

it('P-LAPORAN §4, domains/08-assistant-calendar/ui.md §5 (memuat ulang): reload berkala tidak memutus panel yang terbuka dan kartu di belakangnya diperbarui', function () {
    [, , , $session, $appointments] = calFixture(['Siti Aminah' => AppointmentStatus::Registered]);
    $appointment = $appointments['Siti Aminah'];

    $page = calPage()->assertSeeIn('@calendar-count', '1 janji temu');
    $page->script('() => { window.__pollingMark = "tetap"; return true; }');
    $page->click(calCard($appointment))->assertPresent(CAL_DETAIL)->assertScript(calHas(CAL_DETAIL, 'Siti Aminah'), true);

    // Pendaftaran baru muncul di server saat panel terbuka. Interval polling kalender 10 dtk (POLLING_INTERVAL_SLOW_MS)
    // lebih lama dari batas assertion 5 dtk, jadi satu `wait(11)` menunggu satu siklus penuh (06-testing-pola-browser.md §Penantian: tanpa jeda tetap: alasan ditulis).
    $other = calAppointment($session, 'Budi Santoso', AppointmentStatus::Waiting, 2);
    $page->wait(11);

    $page->assertSeeIn('@calendar-count', '2 janji temu')
        ->assertPresent(calCard($other))
        ->assertPresent(CAL_DETAIL)
        ->assertScript(calHas(CAL_DETAIL, 'Siti Aminah'), true)
        ->assertAttribute(calCard($appointment), 'aria-expanded', 'true')
        ->assertScript('() => document.activeElement?.tagName', 'H2')
        ->assertScript('() => window.__pollingMark ?? null', 'tetap')
        ->assertScript('() => location.pathname', '/staff/dashboard');
    expect($page->script('() => document.querySelector(\'[data-test="calendar-panel-detail"]\').inert'))->toBeFalse();
});

it('N2, domains/08-assistant-calendar/ui-calendar-grid.md §3.1–§3.2, domains/08-assistant-calendar/ui-panels.md §3.9 dan §3.13, domains/08-assistant-calendar/ui.md §3.8 [v2 D-313, D-314, msg_1cfa6db3f688]: sesi 30 menit — pita tanpa region gulir, 1 kotak + tombol teks "+N lainnya" [D-366] membuka panel daftar sesi; walk-in dari panel itu menambah pasien dan tombol menjadi "+N+1 lainnya"', function () {
    [, , , $session, $appointments] = calFixture([
        'Budi Santoso' => AppointmentStatus::Registered, 'Dewi Lestari' => AppointmentStatus::Waiting, 'Rahmat Hidayat' => AppointmentStatus::Registered,
    ], 6, 30);
    $patient = Patient::factory()->create(['name' => 'Siti Aminah', 'phone' => '6281234567890']);
    $range = $session->starts_at->setTimezone('Asia/Jakarta')->format('H.i').'–'.$session->ends_at->setTimezone('Asia/Jakarta')->format('H.i');
    $chip = "@calendar-session-chip-{$session->id}";

    // v1 "kartu terlihat di area tampak blok yang bergulir" diganti: tidak ada gulir di dalam pita [D-313]. Aturan muat terbaru
    // (keputusan orchestrator `msg_1cfa6db3f688`, perbaikan K2 setelah V5/R2): chip "+N" boleh sebaris di kanan kotak terakhir,
    // jadi pita 30 menit menampilkan 1 kotak pertama (urut sort_order) + "+N"; label tidak muat (label + 1 kotak > 40px).
    $page = calPage()->assertSeeIn($chip, '+2 lainnya')
        ->assertAttribute($chip, 'aria-label', "Lihat 2 pasien lain di sesi {$range} WIB");
    expect($page->script(calBandScroll($session->id)))->toBe([])
        ->and($page->script(calBoxOrder($session->id)))->toBe([$appointments['Budi Santoso']->id]);

    // Chip → panel daftar pasien sesi (urut sort_order), lalu "Daftarkan pasien" → walk-in di atasnya.
    $page->click($chip)->assertPresent(CAL_SESSION_LIST)
        ->assertSeeIn(CAL_SESSION_LIST.' h2', "Pasien sesi {$range}")
        ->assertScript('() => [...document.querySelectorAll(\'[data-test="calendar-panel-session-list"] ol > li\')].map((row) => row.textContent.includes("Budi Santoso") ? 1 : row.textContent.includes("Dewi Lestari") ? 2 : row.textContent.includes("Rahmat Hidayat") ? 3 : 0).join(",")', '1,2,3');
    $page->click(CAL_SESSION_LIST.' button:has-text("Daftarkan pasien")')->assertPresent(CAL_WALK_IN);
    $page->type('#walk-in-search', 'Siti')->click('@walk-in-search-submit')
        ->click("@walk-in-result-{$patient->id}")->assertSeeIn('@walk-in-selected-patient', 'Siti Aminah')
        ->click('#booking-identity-verified')
        ->click(CAL_WALK_IN.' footer button:has-text("Daftarkan pasien")')
        ->assertPresent('@walk-in-success');
    $appointment = Appointment::query()->where('patient_id', $patient->id)->sole();

    // "Selesai" menutup walk-in saja; panel daftar sesi di bawahnya memuat pasien baru dari props terbaru; chip ikut bertambah.
    $page->click('[data-test="walk-in-success"] ~ footer button:has-text("Selesai")')->assertMissing(CAL_WALK_IN)
        ->assertPresent(CAL_SESSION_LIST)
        ->assertSeeIn(CAL_SESSION_LIST.' ol', 'Siti Aminah')
        ->assertSeeIn($chip, '+3 lainnya');
    expect($page->script(calBandScroll($session->id)))->toBe([])
        ->and($appointment->queue_number)->toBe(4)
        ->and(count($appointments))->toBe(3)
        ->and($session->fresh()->capacity)->toBe(6);
});

it('PK-38, D-698, domains/08-assistant-calendar/ui-panels.md (panel Perlu ditangani), design/04-components/03-tables-lists.md, K1: panel "Perlu ditangani" memberi nama pasien 14 px dan jarak 8 px antara teks dan tombol di 390/768/1440', function () {
    [, $doctor, $branch] = calFixture();
    $passed = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'capacity' => 10,
        'starts_at' => now()->subDays(2)->startOfMinute(), 'ends_at' => now()->subDays(2)->addHour()->startOfMinute(),
    ]);
    calAppointment($passed, 'Maria Magdalena Christina Wulandari Kusumaningrum Pratiwi', AppointmentStatus::Waiting, 1);
    calAppointment($passed, 'Budi Santoso', AppointmentStatus::Late, 2);

    $page = null;
    $problems = [];
    foreach ([390 => 844, 768 => 1024, 1440 => 900] as $width => $height) {
        $page = calPage($width, $height, '/dashboard', $page)->click('@calendar-attention-button')->assertPresent('@calendar-panel-needs-attention');

        $rows = $page->script(<<<'JS'
            () => [...document.querySelectorAll('[data-test="calendar-panel-needs-attention"] li')]
                .filter((li) => li.textContent.includes('Tandai Tidak Hadir'))
                .map((li) => {
                    const text = li.children[0].getBoundingClientRect();
                    const actions = li.children[1].getBoundingClientRect();
                    return {
                        name: li.children[0].querySelector('span').textContent,
                        nameSize: getComputedStyle(li.children[0].querySelector('span')).fontSize,
                        gap: Math.round(actions.top - text.bottom),
                        buttonHeights: [...li.children[1].querySelectorAll('a, button')].map((el) => Math.round(el.getBoundingClientRect().height)),
                    };
                })
            JS);

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}: scroll horizontal")
            ->and($rows)->toHaveCount(2, "lebar {$width}: baris pasien tersisa");
        foreach ($rows as $row) {
            if ($row['nameSize'] !== '14px') {
                $problems[] = "lebar {$width}: ukuran nama {$row['name']} {$row['nameSize']}, seharusnya 14px (text-sm)";
            }
            if ($row['gap'] !== 8) {
                $problems[] = "lebar {$width}: jarak teks ke tombol {$row['name']} {$row['gap']}px, seharusnya 8px (gap-2)";
            }
            foreach ($row['buttonHeights'] as $buttonHeight) {
                if ($buttonHeight < ($width === 390 ? 44 : 40)) {
                    $problems[] = "lebar {$width}: tinggi tombol {$row['name']} {$buttonHeight}px";
                }
            }
        }
    }

    // Semua pelanggaran dikumpulkan lebih dulu agar satu kegagalan menampilkan semuanya (nama dan jarak di tiga lebar).
    expect($problems)->toBe([]);
});

/** Pasang tanda jadwal mundur langsung di database seperti dari halaman antrean (domains/05-queue/backend.md §5); jam dibekukan, jadi `now()` tetap hari sesi. */
function calMarkDelay(AppointmentSession $session, int $minutes = 40): void
{
    $session->forceFill([
        'delay_minutes' => $minutes, 'delay_reason' => SessionDelayReason::DoctorLate, 'delay_note' => null,
        'delay_set_by_user_id' => User::factory()->create(['name' => 'Rina Pemasang'])->id, 'delay_set_at' => now(),
    ])->save();
}

it('D-717, domains/08-assistant-calendar/ui-calendar-grid.md §3.1 dan ui-panels.md §3.10, spec.md §4.14, NFR-01 K1 (D-111): jadwal mundur tampil di pita sesi dan panel detail — ikon + teks, nama aksesibel memuat menitnya, tanpa gulir mendatar di 390/768/1440; hilang bersama tanda', function () {
    [, , , $session, $appointments] = calFixture(['Siti Aminah' => AppointmentStatus::Registered, 'Budi Santoso' => AppointmentStatus::Waiting]);
    calMarkDelay($session);
    $mark = "@calendar-session-delay-{$session->id}";
    $band = "@calendar-session-{$session->id}";

    $page = null;
    foreach ([390, 768, 1440] as $width) {
        $page = calPage($width, 900, '/dashboard', $page)->assertPresent($mark)
            ->assertAttributeContains($band, 'aria-label', ', jadwal mundur sekitar 40 menit')
            ->assertAttributeContains($band, 'title', ', jadwal mundur sekitar 40 menit');

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}: tanpa gulir mendatar")
            ->and($page->script("() => document.querySelector('[data-test=\"calendar-session-delay-{$session->id}\"]').querySelector('svg') !== null"))->toBeTrue("lebar {$width}: ikon penanda")
            ->and($page->script("() => { const el = document.querySelector('[data-test=\"calendar-session-delay-{$session->id}\"]'); return el.scrollWidth > el.clientWidth + 1; }"))->toBeFalse("lebar {$width}: penanda tidak terpotong");
    }

    // Lebar desktop: bentuk penuh pada kolom Hari yang lega; panel detail memuat baris yang sama.
    $page = calPage(1440, 900, '/dashboard', $page)->assertSeeIn($mark, 'Mundur 40 menit');
    $page->click(calCard($appointments['Siti Aminah']))->assertPresent(CAL_DETAIL)
        ->assertSeeIn('@appointment-detail-session-delay', 'Jadwal mundur sekitar 40 menit');

    // Tanda dihapus: pita kembali seperti sesi tanpa tanda dan panel detail tidak memuat barisnya.
    $session->forceFill(array_fill_keys(AppointmentSession::DELAY_COLUMNS, null))->save();
    $page = calPage(1440, 900, '/dashboard', $page)->assertMissing($mark);
    $page->assertAttribute($band, 'aria-label', $page->script("() => document.querySelector('[data-test=\"calendar-session-{$session->id}\"]').getAttribute('aria-label')"));
    expect($page->script("() => document.querySelector('[data-test=\"calendar-session-{$session->id}\"]').getAttribute('aria-label').includes('jadwal mundur')"))->toBeFalse();
    $page->click(calCard($appointments['Siti Aminah']))->assertPresent(CAL_DETAIL)->assertMissing('@appointment-detail-session-delay');
});
