<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\MedicalRecord;
use App\Models\Visit;

require_once __DIR__.'/AssistantCalendarHelpers.php';

// Jam test dibekukan ke tengah hari tetap (P3-5, lihat `calFreezeClock`): sesi tidak pernah melewati tengah malam.
beforeEach(fn () => calFreezeClock());

/**
 * F2-BR2: Browser test kalender asisten v2 (D-313..D-324; harapan domains/08-assistant-calendar/tests.md §2 (Tampilan),
 * domains/08-assistant-calendar/ui.md §2 dan §3, domains/08-assistant-calendar/ui-calendar-grid.md §3.1–§3.7, domains/08-assistant-calendar/ui-panels.md §3.9–§3.13, domains/08-assistant-calendar/ui.md §4, design/06-accessibility.md §Kalender asisten). Harapan diambil dari dokumen, bukan dari kode; kegagalan karena kode dilaporkan
 * di `BR2-LAPORAN.md`, harapan tidak disesuaikan. Data, Policy, dan aturan muat murni sudah dibuktikan Feature
 * (`tests/Feature/Calendar`) dan Vitest; di sini hanya yang butuh browser nyata: ukuran terhitung, drag pointer/keyboard,
 * dialog, fokus, polling.
 *
 * Drag pointer memakai perintah mouse Playwright langsung (`calPointerDragTo`, helper): `MouseSensor` `@dnd-kit` butuh gerak
 * bertahap ≥ 4px dan pemeriksaan di tengah drag (pita menyala, teks hantu), yang tidak bisa lewat `drag()` Pest.
 */

/** "HH.MM–HH.MM" sesi di zona WIB (tanpa singkatan zona). */
function cal2Range(AppointmentSession $session): string
{
    return $session->starts_at->setTimezone('Asia/Jakarta')->format('H.i').'–'.$session->ends_at->setTimezone('Asia/Jakarta')->format('H.i');
}

/** Ekspresi JS: warna terhitung token CSS `$token` (untuk membandingkan warna elemen dengan token, design/02-design-tokens.md). */
function cal2TokenColor(string $token, string $property = 'backgroundColor'): string
{
    return "(() => { const probe = document.createElement('div'); probe.style.background = 'var({$token})'; probe.style.borderColor = 'var({$token})'; document.body.appendChild(probe); const value = getComputedStyle(probe)['{$property}']; probe.remove(); return value; })()";
}

it('D-314, D-313, domains/08-assistant-calendar/ui.md §2.4–§2.5, domains/08-assistant-calendar/ui-calendar-grid.md §3.1 dan §3.4–§3.5 [domains/08-assistant-calendar/tests.md §2]: di 1440×900 ±8 jam terlihat (80px/jam), tanpa region gulir di pita, kotak dan kotak menunggu 32px', function () {
    [, , , $session] = calFixture(['Siti Aminah' => AppointmentStatus::Registered, 'Budi Santoso' => AppointmentStatus::Waiting]);
    calPending($session, 'Dewi Lestari');

    $page = calPage();
    // Baris jam = induk label jam penuh (label penutup di luar baris); tinggi baris = satu jam.
    $axis = $page->script('() => { const rows = [...document.querySelectorAll(\'[data-test="calendar-axis"] [data-test="calendar-hour-label"]\')].map((label) => label.parentElement).filter((row) => row.dataset.test !== "calendar-axis").map((row) => row.getBoundingClientRect()); return { first: rows[0].top, step: rows[0].height, next: rows[1].top - rows[0].top, scrollY: window.scrollY, inner: window.innerHeight }; }');

    expect($axis['step'])->toEqualWithDelta(80, 0.5, 'satu jam = --calendar-hour-height 80px')
        ->and($axis['next'])->toEqualWithDelta(80, 0.5, 'jarak antar-jam 80px')
        ->and($axis['scrollY'])->toBe(0)
        ->and(($axis['inner'] - $axis['first']) / $axis['step'])->toBeGreaterThanOrEqual(8, '≥ 8 jam muat di 1440×900 tanpa gulir halaman')
        ->and($page->script(calBandScroll($session->id)))->toBe([], 'tanpa gulir di dalam pita')
        ->and($page->script('() => [...document.querySelectorAll(\'[data-test="calendar-session-'.$session->id.'"] [data-test^="calendar-card-"]\')].map((el) => (el.closest(\'[data-test^="calendar-pending-"]\') ?? el).getBoundingClientRect().height)'))
        ->each->toEqualWithDelta(32, 0.5);
});

it('domains/08-assistant-calendar/ui.md §2.4 [domains/08-assistant-calendar/tests.md §2, VERIFIKASI A1 #24]: Week 7 kolom muat di bingkai 1440 tanpa geser mendatar', function () {
    calFixture(['Siti Aminah' => AppointmentStatus::Registered]);

    $week = calPage(url: '/staff/dashboard?view=week');
    expect($week->script('() => document.querySelectorAll(\'[data-test^="calendar-column-header-"]\').length'))->toBe(7)
        ->and($week->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue('halaman tanpa scroll horizontal');
    $frame = $week->script('() => { const f = document.querySelector(\'[data-test="calendar-frame"]\'); return { scroll: f.scrollWidth, client: f.clientWidth }; }');
    expect($frame['scroll'])->toBeLessThanOrEqual($frame['client'], "Week 7 kolom muat di bingkai 1440 (isi {$frame['scroll']}px, bingkai {$frame['client']}px)");
});

it('D-315, D-323, domains/08-assistant-calendar/ui.md §2.2, domains/08-assistant-calendar/ui-calendar-grid.md §3.5, domains/08-assistant-calendar/ui-panels.md §3.10 [domains/08-assistant-calendar/tests.md §2]: kotak menunggu setelah kotak berantrean tanpa nomor, "Pindah jadwal" + jadwal lama di detail, Setujui menjadikannya berantrean, Tolak dengan alasan menghilangkannya; tanpa banner, tombol "N menunggu"', function () {
    [$assistant, , $branch, $session, $appointments] = calFixture(['Budi Santoso' => AppointmentStatus::Registered]);
    $otherDoctor = calSecondDoctor($assistant, $branch, $session);
    $original = calAppointment(calSessionOf($otherDoctor), 'Rahmat Hidayat', AppointmentStatus::Registered, 1);
    $dewi = calPending($session, 'Dewi Lestari', ['created_at' => now()->subMinutes(2)]);
    $rahmat = calPending($session, 'Rahmat Hidayat', [
        'patient_id' => $original->patient_id, 'rescheduled_from_appointment_id' => $original->id, 'created_at' => now()->subMinute(),
    ]);
    $range = cal2Range($session);
    $budi = $appointments['Budi Santoso'];

    $page = calPage()
        ->assertMissing('@dashboard-pending-alert')
        // "N janji temu" tidak menghitung pending (Budi + jadwal asal Rahmat di kolom dokter kedua) [D-315].
        ->assertSeeIn('@calendar-count', '2 janji temu')
        ->assertSeeIn('@calendar-pending-button', '2 menunggu')
        ->assertAttribute('@calendar-pending-button', 'aria-label', '2 pendaftaran menunggu persetujuan, buka Persetujuan')
        ->assertAttributeContains('@calendar-pending-button', 'href', '/staff/approvals')
        ->assertScript(calBoxOrder($session->id), [$budi->id, $dewi->id, $rahmat->id])
        ->assertSeeIn(calCard($dewi), 'Belum disetujui')
        ->assertAttribute(calCard($dewi), 'aria-label', "Dewi Lestari, menunggu persetujuan, sesi {$range} WIB")
        ->assertAttribute(calCard($rahmat), 'aria-label', "Rahmat Hidayat, menunggu persetujuan, sesi {$range} WIB, permintaan pindah jadwal")
        ->assertSeeIn(calCard($rahmat), 'Pindah jadwal')
        ->assertMissing('[data-test="calendar-card-'.$dewi->id.'"] [data-test="card-number"]');
    $look = $page->script('() => { const box = document.querySelector(\'[data-test="calendar-pending-'.$dewi->id.'"]\'); const s = getComputedStyle(box); const name = box.querySelector(\'[data-test="card-name"]\'); return { style: s.borderTopStyle, width: s.borderTopWidth, opacity: s.opacity, nameOpacity: getComputedStyle(name).opacity, height: box.getBoundingClientRect().height }; }');
    expect($look)->toBe(['style' => 'dashed', 'width' => '2px', 'opacity' => '1', 'nameOpacity' => '1', 'height' => 32], 'kotak menunggu: putus-putus 2px, tanpa opacity, 32px [D-315, D-324 (10)]');

    // Detail permintaan pindah jadwal: label "Pindah jadwal", kotak "Jadwal lama" + catatan server, kaki Setujui/Tolak [D-323].
    $page->click(calCard($rahmat))->assertPresent(CAL_DETAIL)
        ->assertSeeIn(CAL_DETAIL, 'Pindah jadwal')
        ->assertSeeIn('#detail-reschedule-from', 'Jadwal lama')
        ->assertSeeIn('@reschedule-from', $original->reference_number)
        ->assertSeeIn('@reschedule-from', 'drg. Budi Hartono · Cabang Utama')
        ->assertSeeIn('@reschedule-from', 'Jadwal lama dibatalkan bila permintaan ini disetujui.')
        ->assertPresent(CAL_DETAIL.' button:has-text("Setujui")')
        ->assertPresent(CAL_DETAIL.' button:has-text("Tolak")')
        ->assertMissing(CAL_DETAIL.' button:has-text("Selesai")')
        ->assertMissing(CAL_DETAIL.' button:has-text("catatan pemeriksaan")');
    // "Tolak" = satu-satunya tombol outline di kaki panel; tulisan merahnya = token --danger-foreground [D-404].
    $page->assertScript(textColorIsDangerForeground(CAL_DETAIL.' footer button[data-variant="outline"]'), true);
    $page->assertScript(calPanelReady(CAL_DETAIL), true)->keys(CAL_DETAIL.' h2', ['Escape'])->assertMissing(CAL_DETAIL);

    // Setujui dari aksi cepat (hover): kotak menjadi kotak berantrean bernomor [D-315 (2), domains/08-assistant-calendar/ui-calendar-grid.md §3.5].
    $actions = '() => getComputedStyle(document.querySelector(\'[data-test="calendar-pending-'.$dewi->id.'"] [data-test="pending-actions"]\')).opacity';
    $page->assertScript($actions, '0');
    $page->hover(calCard($dewi))->assertScript($actions, '1')
        ->click('button[aria-label="Setujui Dewi Lestari"]')
        // D-847: Setujui membuka dialog Kirim WhatsApp lebih dulu; bawaan Kirim.
        ->assertScript(CAL_WHATSAPP_DIALOG_SETTLED)
        ->assertSeeIn('@whatsapp-send-dialog', 'Setujui pendaftaran Dewi Lestari?')
        ->click('@whatsapp-send-confirm')
        ->assertMissing("@calendar-pending-{$dewi->id}")
        ->assertPresent('[data-test="calendar-card-'.$dewi->id.'"] [data-test="card-number"]')
        ->assertSeeIn('@calendar-count', '3 janji temu')
        ->assertSeeIn('@calendar-pending-button', '1 menunggu');
    expect($dewi->fresh()->status)->toBe(AppointmentStatus::Registered)->and($dewi->fresh()->queue_number)->not->toBeNull();

    // Tolak: RejectDialog (alasan wajib) → kotak hilang, tombol menunggu disembunyikan bila 0 [D-315 (2), (3)].
    $page->hover(calCard($rahmat))->click('button[aria-label="Tolak Rahmat Hidayat"]')
        ->assertPresent('@reject-dialog')
        ->assertSeeIn('@reject-dialog', 'Tolak pendaftaran Rahmat Hidayat?')
        ->type('#rejection_reason', 'Jadwal dokter penuh')
        ->click('@confirm-reject-button')
        ->assertMissing('@reject-dialog')
        ->assertMissing(calCard($rahmat))
        ->assertMissing('@calendar-pending-button');
    expect($rahmat->fresh()->status)->toBe(AppointmentStatus::Rejected)
        ->and($rahmat->fresh()->rejection_reason)->toBe('Jadwal dokter penuh')
        ->and($original->fresh()->status)->toBe(AppointmentStatus::Registered);
});

it('D-316 (2) (5), D-317 (i), domains/08-assistant-calendar/ui-calendar-grid.md §3.6–§3.7 [domains/08-assistant-calendar/tests.md §2]: drag pointer urut ulang di pita yang sama → garis sisip → dialog "Ubah urutan" → alasan → urutan berubah, nomor tetap; kotak tersorot "Baru" dan menerima fokus', function () {
    [, , , $session, $appointments] = calFixture([
        'Budi Santoso' => AppointmentStatus::Registered, 'Dewi Lestari' => AppointmentStatus::Registered, 'Rahmat Hidayat' => AppointmentStatus::Waiting,
    ]);
    ['Budi Santoso' => $budi, 'Dewi Lestari' => $dewi, 'Rahmat Hidayat' => $rahmat] = $appointments;

    $page = calPage()->assertScript(calBoxOrder($session->id), [$budi->id, $dewi->id, $rahmat->id]);
    calPointerDragTo($page, '[data-test="calendar-card-'.$rahmat->id.'"]', calPoint($page, '[data-test="calendar-card-'.$budi->id.'"]', 4));

    // Di tengah drag: hantu "Urutan ke-1" + garis sisip; bayangan kotak asal tetap di tempat.
    $page->assertPresent(CAL_GHOST)->assertSeeIn('@calendar-drag-ghost-helper', 'Urutan ke-1')
        ->assertPresent('@calendar-insert-line')
        ->assertMissing(CAL_MOVE_DIALOG);
    calPointerUp($page);

    $page->assertPresent(CAL_MOVE_DIALOG)
        ->assertSeeIn(CAL_MOVE_DIALOG, 'Ubah urutan Rahmat Hidayat?')
        ->assertSeeIn(CAL_MOVE_DIALOG, 'Urutan antrean sesi ini berubah. Nomor antrean tidak berubah.')
        ->assertSeeIn('#move-position', 'Paling depan')
        ->assertSeeIn(CAL_MOVE_DIALOG, 'Alasan perubahan urutan')
        ->assertScript('() => document.activeElement?.textContent?.trim()', 'Kembali')
        ->assertScript('() => document.querySelector(\'[data-test="move-appointment-dialog"] button[type="submit"]\').disabled', true);
    $page->assertScript(CAL_DIALOG_SETTLED, true)->type('#reason', 'Pasien lansia didahulukan')
        ->assertScript('() => document.querySelector(\'[data-test="move-appointment-dialog"] button[type="submit"]\').disabled', false)
        ->click(CAL_MOVE_DIALOG.' button[type="submit"]')
        ->assertMissing(CAL_MOVE_DIALOG)
        ->assertScript(calBoxOrder($session->id), [$rahmat->id, $budi->id, $dewi->id])
        ->assertSeeIn('[data-test="calendar-card-'.$rahmat->id.'"] [data-test="card-number"]', '3')
        ->assertPresent(CAL_TOAST);
    expect(Appointment::query()->whereKey([$budi->id, $dewi->id, $rahmat->id])->orderBy('sort_order')->pluck('id')->all())->toBe([$rahmat->id, $budi->id, $dewi->id])
        ->and($rahmat->fresh()->queue_number)->toBe(3);

    // Sukses: kotak tersorot "Baru" dan menerima fokus (domains/08-assistant-calendar/ui-calendar-grid.md §3.6 "Sukses", design/06-accessibility.md §Kalender asisten, domains/08-assistant-calendar/tests.md §2).
    $page->assertSeeIn(calCard($rahmat), 'Baru')
        ->assertScript(CAL_ACTIVE, "calendar-card-{$rahmat->id}");
});

it('D-316 (2) (4) (5), domains/08-assistant-calendar/ui-calendar-grid.md §3.6–§3.7 [domains/08-assistant-calendar/tests.md §2]: drag pointer ke pita dokter lain → pita menyala → dialog "Pindahkan … ke sesi" → alasan → pendaftaran pengganti di sesi tujuan + toast, tersorot "Baru" dan terfokus', function () {
    [$assistant, , $branch, $session, $appointments] = calFixture(['Budi Santoso' => AppointmentStatus::Registered, 'Dewi Lestari' => AppointmentStatus::Registered]);
    $target = calSessionOf(calSecondDoctor($assistant, $branch, $session));
    $budi = $appointments['Budi Santoso'];
    $range = cal2Range($target);
    $band = '[data-test="calendar-session-'.$target->id.'"]';

    // D-328: sesi tujuan kosong baru dirender setelah drag dimulai, jadi posisinya diukur sesudah langkah pertama.
    $page = calPage()->assertMissing($band);
    cal2PointerDragToHidden($page, '[data-test="calendar-card-'.$budi->id.'"]', $band, 120);

    // Tujuan sah: cincin 2px --primary + latar --primary-soft; teks bantu hantu "Pindah ke {jam}–{jam} (sisa n)".
    $page->assertPresent(CAL_GHOST)
        ->assertSeeIn('@calendar-drag-ghost-helper', "Pindah ke {$range} WIB (sisa 5)")
        ->assertScript("() => getComputedStyle(document.querySelector('{$band}')).backgroundColor === ".cal2TokenColor('--primary-soft'), true)
        ->assertScript("() => getComputedStyle(document.querySelector('{$band}')).boxShadow.includes(".cal2TokenColor('--primary').')', true);
    calPointerUp($page);

    $page->assertPresent(CAL_MOVE_DIALOG)
        ->assertSeeIn(CAL_MOVE_DIALOG, 'Pindahkan Budi Santoso ke sesi')
        ->assertSeeIn(CAL_MOVE_DIALOG, 'Nomor antrean akan berubah')
        ->assertSeeIn(CAL_MOVE_DIALOG, 'Alasan pindah jadwal')
        ->assertScript('() => document.querySelector(\'[data-test="move-appointment-dialog"] button[type="submit"]\').disabled', true)
        ->assertScript(CAL_DIALOG_SETTLED, true)
        ->type('#reason', 'Dokter berhalangan')
        ->click(CAL_MOVE_DIALOG.' button[type="submit"]')
        ->assertMissing(CAL_MOVE_DIALOG)
        ->assertScript(calToast("Budi Santoso dipindah ke sesi {$range} WIB, nomor antrean 1."), true);

    $replacement = Appointment::query()->where('appointment_session_id', $target->id)->where('patient_id', $budi->patient_id)->sole();
    expect($budi->fresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and($replacement->status)->toBe(AppointmentStatus::Registered)
        ->and($replacement->queue_number)->toBe(1);
    $page->assertMissing(calCard($budi))
        ->assertPresent($band.' [data-test="calendar-card-'.$replacement->id.'"]')
        ->assertSeeIn(calCard($replacement), 'Baru')
        ->assertScript(CAL_ACTIVE, "calendar-card-{$replacement->id}");
});

it('D-316 (4), domains/08-assistant-calendar/ui-calendar-grid.md §3.6 [domains/08-assistant-calendar/tests.md §2]: tujuan terlarang (kuota penuh) tidak menyala, hantu menyebut alasan, lepas tanpa dialog dan kotak kembali', function () {
    [$assistant, , $branch, $session, $appointments] = calFixture(['Budi Santoso' => AppointmentStatus::Registered, 'Dewi Lestari' => AppointmentStatus::Registered]);
    $target = calSessionOf(calSecondDoctor($assistant, $branch, $session));
    $target->update(['capacity' => 1]);
    calAppointment($target, 'Andi Wijaya', AppointmentStatus::Registered, 1);
    $budi = $appointments['Budi Santoso'];
    $band = '[data-test="calendar-session-'.$target->id.'"]';

    $page = calPage();
    calPointerDragTo($page, '[data-test="calendar-card-'.$budi->id.'"]', calPoint($page, $band, 120));

    $page->assertPresent(CAL_GHOST)
        ->assertSeeIn('@calendar-drag-ghost-helper', 'Kuota penuh.')
        // D-360/D-368: sesi biasa tanpa permukaan; tujuan terlarang tidak menyala (tetap transparan, bukan --primary-soft).
        ->assertScript("() => getComputedStyle(document.querySelector('{$band}')).backgroundColor", 'rgba(0, 0, 0, 0)')
        ->assertScript("() => getComputedStyle(document.querySelector('[data-test=\"calendar-drag-ghost\"]')).borderTopColor === ".cal2TokenColor('--destructive', 'borderTopColor'), true);
    calPointerUp($page);

    $page->assertMissing(CAL_GHOST)->assertMissing(CAL_MOVE_DIALOG)
        ->assertScript(calBoxOrder($session->id), [$budi->id, $appointments['Dewi Lestari']->id]);
    expect($budi->fresh()->status)->toBe(AppointmentStatus::Registered)
        ->and(Appointment::query()->where('appointment_session_id', $target->id)->count())->toBe(1);
});

it('D-316 (f), domains/08-assistant-calendar/ui-calendar-grid.md §3.6, design/06-accessibility.md §Kalender asisten [domains/08-assistant-calendar/tests.md §2]: keyboard — Spasi mengambil (tidak membuka panel), panah bawah = urutan, Enter melepas ke dialog, Esc dan Tab membatalkan; Enter pada kotak diam membuka panel tanpa drag; fase diumumkan aria-live', function () {
    [, , , $session, $appointments] = calFixture(['Budi Santoso' => AppointmentStatus::Registered, 'Dewi Lestari' => AppointmentStatus::Registered]);
    $budi = $appointments['Budi Santoso'];
    $range = calRangePattern(cal2Range($session));
    $box = calCard($budi);

    $page = calPage();

    // Spasi = ambil; tidak membuka panel detail.
    $page->keys($box, ['Space'])->assertPresent(CAL_GHOST)->assertMissing(CAL_DETAIL)
        ->assertScript(calLive("Diambil\\. Budi Santoso, sesi {$range}, urutan ke-1\\."), true);
    // Panah bawah = urutan di sesi; Enter = lepas → dialog urut ulang dengan posisi setelah Dewi.
    $page->keys($box, ['ArrowDown'])->assertScript(calLive("Urutan ke-2 di sesi {$range}\\."), true)
        ->assertSeeIn('@calendar-drag-ghost-helper', 'Urutan ke-2');
    $page->keys($box, ['Enter'])->assertMissing(CAL_GHOST)->assertPresent(CAL_MOVE_DIALOG)
        ->assertScript(calLive('Dilepas\\. Konfirmasi di dialog\\.'), true)
        ->assertSeeIn(CAL_MOVE_DIALOG, 'Ubah urutan Budi Santoso?')
        ->assertSeeIn('#move-position', 'Setelah nomor 2 · Dewi Lestari');
    // Esc menutup dialog tanpa request; fokus kembali ke kotak (design/06-accessibility.md §Kalender asisten).
    $page->keys(CAL_MOVE_DIALOG, ['Escape'])->assertMissing(CAL_MOVE_DIALOG)->assertScript(CAL_ACTIVE, "calendar-card-{$budi->id}");

    // Esc saat mengambil = batal, diumumkan; fokus tetap di kotak, tanpa dialog.
    $page->keys($box, ['Space'])->assertPresent(CAL_GHOST);
    $page->keys($box, ['ArrowDown'])->keys($box, ['Escape'])->assertMissing(CAL_GHOST)->assertMissing(CAL_MOVE_DIALOG)
        ->assertScript(calLive("Batal\\. Budi Santoso kembali ke sesi {$range}\\."), true)
        ->assertScript(CAL_ACTIVE, "calendar-card-{$budi->id}");

    // Tab saat mengambil = batal; fokus berpindah normal (bukan tetap di kotak), tanpa dialog.
    $page->keys($box, ['Space'])->assertPresent(CAL_GHOST);
    $page->keys($box, ['Tab'])->assertMissing(CAL_GHOST)->assertMissing(CAL_MOVE_DIALOG)
        ->assertScript("() => document.activeElement?.dataset?.test !== 'calendar-card-{$budi->id}' && document.activeElement !== document.body", true);

    // Enter pada kotak diam = buka panel detail, tanpa drag.
    $page->keys($box, ['Enter'])->assertPresent(CAL_DETAIL)->assertMissing(CAL_GHOST)
        ->assertScript(calHas(CAL_DETAIL, 'Budi Santoso'), true);
    expect($budi->fresh()->status)->toBe(AppointmentStatus::Registered)->and($budi->fresh()->sort_order)->toBe(1);
});

it('D-487, D-455, domains/08-assistant-calendar/spec.md §4.9 butir 3 [domains/08-assistant-calendar/tests.md §2]: keyboard — Spasi pada kotak tanpa `can_drag` (Selesai, Sedang Diperiksa, Tidak Hadir, menunggu persetujuan) membuka panel detail tanpa mengangkat kotak dan tanpa menggulir halaman', function () {
    [, , , $session, $appointments] = calFixture([
        'Budi Santoso' => AppointmentStatus::Completed,
        'Dewi Lestari' => AppointmentStatus::InService,
        'Andi Wijaya' => AppointmentStatus::NoShow,
    ]);
    $cards = [...$appointments, 'Siti Aminah' => calPending($session, 'Siti Aminah')];

    // Tinggi 500px: halaman bisa digulir, sehingga "tidak bergulir" bermakna.
    $page = calPage(1440, 500)->assertScript('() => document.documentElement.scrollHeight > window.innerHeight', true);

    // Satu perhentian Tab di kalender (roving tabindex): Tab ke kotak pertama, panah bawah ke kotak berikutnya.
    tabUntilFocused($page, "calendar-card-{$cards['Budi Santoso']->id}");

    foreach ($cards as $name => $appointment) {
        if ($name !== 'Budi Santoso') {
            $page->keys('html > body', ['ArrowDown']);
        }
        $page->assertScript(CAL_ACTIVE, "calendar-card-{$appointment->id}");
        $page->script('() => { window.scrollBeforeSpace = window.scrollY; }');

        $page->keys('html > body', ['Space'])
            ->assertPresent(CAL_DETAIL)
            ->assertScript(calHas(CAL_DETAIL, $name), true)
            ->assertMissing(CAL_GHOST)
            ->assertScript(calLive('Diambil'), false)
            ->assertScript('() => window.scrollY === window.scrollBeforeSpace', true);

        $page->assertScript(calPanelReady(CAL_DETAIL), true)
            ->keys('html > body', ['Escape'])
            ->assertMissing(CAL_DETAIL)
            ->assertScript(CAL_ACTIVE, "calendar-card-{$appointment->id}");
    }
});

it('D-316 (f), domains/08-assistant-calendar/ui-calendar-grid.md §3.6, domains/08-assistant-calendar/ui.md §4, design/06-accessibility.md §Kalender asisten [domains/08-assistant-calendar/tests.md §2]: keyboard — panah kanan memilih pita sesi sah di kolom sebelah (menyala, teks hantu, diumumkan), Enter membuka dialog pindah sesi', function () {
    [$assistant, , $branch, $session, $appointments] = calFixture(['Budi Santoso' => AppointmentStatus::Registered, 'Dewi Lestari' => AppointmentStatus::Registered]);
    $target = calSessionOf(calSecondDoctor($assistant, $branch, $session));
    $targetRange = cal2Range($target);
    $box = calCard($appointments['Budi Santoso']);
    $band = '[data-test="calendar-session-'.$target->id.'"]';

    $page = calPage();
    $page->keys($box, ['Space'])->assertPresent(CAL_GHOST);
    $page->keys($box, ['ArrowRight'])
        ->assertSeeIn('@calendar-drag-ghost-helper', "Pindah ke {$targetRange} WIB (sisa 5)")
        ->assertScript("() => getComputedStyle(document.querySelector('{$band}')).backgroundColor === ".cal2TokenColor('--primary-soft'), true)
        // domains/08-assistant-calendar/ui.md §4 "Drag: pengumuman": gerak ke sesi lain diumumkan saat panah ditekan.
        ->assertScript(calLive('Sesi '.calRangePattern($targetRange).', drg\\. Budi Hartono, sisa 5\\.'), true);
    $page->keys($box, ['Enter'])->assertPresent(CAL_MOVE_DIALOG)
        ->assertSeeIn(CAL_MOVE_DIALOG, 'Pindahkan Budi Santoso ke sesi')
        ->assertSeeIn(CAL_MOVE_DIALOG, 'Nomor antrean akan berubah');
});

it('D-316 (6), D-317 (iv), domains/08-assistant-calendar/ui-calendar-grid.md §3.6–§3.7, domains/08-assistant-calendar/ui-panels.md §3.9–§3.10, domains/08-assistant-calendar/ui.md §3.8 [domains/08-assistant-calendar/tests.md §2, R2b S3]: "Pindahkan…" di panel detail membuka dialog yang sama tanpa drag; Esc hanya menutup dialog (panel tetap, fokus kembali); urut ulang lewat pilihan posisi', function () {
    [$assistant, , $branch, $session, $appointments] = calFixture(['Budi Santoso' => AppointmentStatus::Registered, 'Dewi Lestari' => AppointmentStatus::Registered]);
    calSecondDoctor($assistant, $branch, $session);
    ['Budi Santoso' => $budi, 'Dewi Lestari' => $dewi] = $appointments;

    $page = calPage()->click(calCard($budi))->assertPresent(CAL_DETAIL)
        ->click(CAL_DETAIL.' button:has-text("Pindahkan…")')
        ->assertPresent(CAL_MOVE_DIALOG)
        ->assertSeeIn(CAL_MOVE_DIALOG.' h2', 'Pindahkan Budi Santoso')
        ->assertScript('() => document.activeElement?.textContent?.trim()', 'Kembali')
        ->assertSeeIn(CAL_MOVE_DIALOG, 'Tetap di sesi ini, ubah urutan')
        ->assertSeeIn(CAL_MOVE_DIALOG, 'drg. Budi Hartono')
        ->assertAttributeContains(CAL_MOVE_DIALOG.' a:has-text("Pilih tanggal lain")', 'href', "reschedule_appointment_id={$budi->id}");

    // R2b S3 (1): Esc pada dialog yang dibuka dari panel hanya menutup dialog (lapisan teratas); panel detail tetap terbuka
    // dan fokus kembali ke pemicu "Pindahkan…" (domains/08-assistant-calendar/ui-calendar-grid.md §3.7 "Esc / Kembali", domains/08-assistant-calendar/ui.md §3.8).
    // Esc dikirim dari "Kembali" yang sedang terfokus setelah dialog diam (lapisan Radix siap), bukan ke wadah dialog.
    $page->assertScript(CAL_DIALOG_SETTLED, true)
        ->keys(CAL_MOVE_DIALOG.' button:has-text("Kembali")', ['Escape'])->assertMissing(CAL_MOVE_DIALOG)
        ->assertPresent(CAL_DETAIL)
        ->assertScript(calHas(CAL_DETAIL, 'Budi Santoso'), true)
        ->assertScript('() => document.activeElement?.textContent?.trim()', 'Pindahkan…');

    $page->click(CAL_DETAIL.' button:has-text("Pindahkan…")')->assertPresent(CAL_MOVE_DIALOG)
        ->click(CAL_MOVE_DIALOG.' label:has-text("Tetap di sesi ini, ubah urutan")')
        ->assertSeeIn(CAL_MOVE_DIALOG.' h2', 'Ubah urutan Budi Santoso?')
        ->click('#move-position')
        ->click('[role="option"]:has-text("Setelah nomor 2 · Dewi Lestari")')
        ->assertScript(CAL_DIALOG_SETTLED, true)
        ->type('#reason', 'Pasien belum siap')
        ->click(CAL_MOVE_DIALOG.' button[type="submit"]')
        ->assertMissing(CAL_MOVE_DIALOG)
        ->assertScript(calBoxOrder($session->id), [$dewi->id, $budi->id]);
    expect(Appointment::query()->whereKey([$budi->id, $dewi->id])->orderBy('sort_order')->pluck('id')->all())->toBe([$dewi->id, $budi->id]);
});

it('D-316 (6), domains/08-assistant-calendar/ui-calendar-grid.md §3.7, domains/08-assistant-calendar/ui-panels.md §3.10 [domains/08-assistant-calendar/tests.md §2, R2b S3, keputusan B8]: pindah sesi dari "Pindahkan…" di panel detail — panel detail menampilkan pendaftaran pengganti (nomor referensi, dokter, sesi, nomor antrean baru), bukan data lama', function () {
    [$assistant, , $branch, $session, $appointments] = calFixture(['Budi Santoso' => AppointmentStatus::Registered, 'Dewi Lestari' => AppointmentStatus::Registered]);
    $target = calSessionOf(calSecondDoctor($assistant, $branch, $session));
    calAppointment($target, 'Andi Wijaya', AppointmentStatus::Registered, 1);
    $budi = $appointments['Budi Santoso'];
    $range = cal2Range($target);

    $page = calPage()->click(calCard($budi))->assertPresent(CAL_DETAIL)
        ->assertSeeIn(CAL_DETAIL, $budi->reference_number)
        ->click(CAL_DETAIL.' button:has-text("Pindahkan…")')->assertPresent(CAL_MOVE_DIALOG)
        ->click(CAL_MOVE_DIALOG.' label:has-text("drg. Budi Hartono")')
        ->assertSeeIn(CAL_MOVE_DIALOG.' h2', 'Pindahkan Budi Santoso ke sesi')
        ->assertScript(CAL_DIALOG_SETTLED, true)
        ->type('#reason', 'Dokter berhalangan')
        ->click(CAL_MOVE_DIALOG.' button[type="submit"]')
        ->assertMissing(CAL_MOVE_DIALOG)
        ->assertScript(calToast("Budi Santoso dipindah ke sesi {$range} WIB, nomor antrean 2."), true);

    $replacement = Appointment::query()->where('appointment_session_id', $target->id)->where('patient_id', $budi->patient_id)->sole();
    expect($replacement->queue_number)->toBe(2)->and($budi->fresh()->status)->toBe(AppointmentStatus::Cancelled);

    // Panel detail tetap terbuka dan memuat ulang pendaftaran pengganti (B8): nomor referensi baru, dokter kedua, No. 2.
    $page->assertPresent(CAL_DETAIL)
        ->assertSeeIn(CAL_DETAIL, $replacement->reference_number)
        ->assertDontSeeIn(CAL_DETAIL, $budi->reference_number)
        ->assertScript(calHas(CAL_DETAIL, 'drg. Budi Hartono'), true)
        ->assertScript(calHas(CAL_DETAIL, 'No. 2'), true)
        ->assertScript(calHas(CAL_DETAIL, $range), true)
        ->assertPresent('[data-test="calendar-session-'.$target->id.'"] [data-test="calendar-card-'.$replacement->id.'"]')
        ->assertAttribute(calCard($replacement), 'aria-expanded', 'true');
});

it('D-313, D-317 (iv), domains/08-assistant-calendar/ui-panels.md §3.9 [domains/08-assistant-calendar/tests.md §2]: panel daftar pasien sesi — "Pindahkan {nama}" per baris membuka dialog; "Atur urutan" dengan Turunkan + alasan wajib menyimpan urutan', function () {
    [, , , $session, $appointments] = calFixture([
        'Budi Santoso' => AppointmentStatus::Registered, 'Dewi Lestari' => AppointmentStatus::Registered, 'Rahmat Hidayat' => AppointmentStatus::Waiting,
    ], 6, 30);
    ['Budi Santoso' => $budi, 'Dewi Lestari' => $dewi, 'Rahmat Hidayat' => $rahmat] = $appointments;

    $page = calPage()->click("@calendar-session-chip-{$session->id}")->assertPresent(CAL_SESSION_LIST);

    // "Pindahkan {nama}" per baris (can_drag) → dialog yang sama; Kembali → fokus ke tombol baris.
    $page->click(CAL_SESSION_LIST.' button[aria-label="Pindahkan Budi Santoso"]')
        ->assertPresent(CAL_MOVE_DIALOG)->assertSeeIn(CAL_MOVE_DIALOG.' h2', 'Pindahkan Budi Santoso')
        ->click(CAL_MOVE_DIALOG.' button:has-text("Kembali")')->assertMissing(CAL_MOVE_DIALOG)
        ->assertScript('() => document.activeElement?.getAttribute("aria-label")', 'Pindahkan Budi Santoso');

    // Atur urutan: Turunkan Budi → pengumuman antrean §7.3; Simpan nonaktif tanpa alasan.
    $page->click(CAL_SESSION_LIST.' button:has-text("Atur urutan")')
        ->assertPresent(CAL_SESSION_LIST.' button[aria-label="Seret Budi Santoso"]')
        ->click("@session-reorder-down-{$budi->id}")
        ->assertScript(calHas(CAL_SESSION_LIST.' [aria-live="polite"]', 'Budi Santoso dipindah ke posisi 2 dari 3.'), true)
        ->assertScript('() => [...document.querySelectorAll(\'[data-test="calendar-panel-session-list"] button[type="submit"]\')].find((b) => b.textContent.includes("Simpan urutan")).disabled', true)
        ->type(CAL_SESSION_LIST.' #reason', 'Budi menunggu hasil rontgen')
        ->click(CAL_SESSION_LIST.' button:has-text("Simpan urutan")')
        ->assertMissing(CAL_SESSION_LIST.' button:has-text("Simpan urutan")')
        ->assertScript('() => [...document.querySelectorAll(\'[data-test="calendar-panel-session-list"] ol > li\')].map((row) => row.textContent.includes("Budi Santoso") ? "B" : row.textContent.includes("Dewi Lestari") ? "D" : "R").join("")', 'DBR');
    expect(Appointment::query()->whereKey([$budi->id, $dewi->id, $rahmat->id])->orderBy('sort_order')->pluck('id')->all())->toBe([$dewi->id, $budi->id, $rahmat->id]);
});

it('D-321 (10), domains/08-assistant-calendar/ui.md §3.8 [domains/08-assistant-calendar/tests.md §2]: celah 12px antara tepi kanan panel teratas dan tepi kiri intip panel di bawahnya; intip 112px', function () {
    [, , , , $appointments] = calFixture(['Siti Aminah' => AppointmentStatus::Registered]);

    $page = calPage()->click(calCard($appointments['Siti Aminah']))->assertPresent(CAL_DETAIL)
        ->click(CAL_DETAIL.' button[aria-label="Riwayat kunjungan"]')->assertPresent(CAL_HISTORY);

    // Diulang otomatis sampai animasi geser selesai (posisi akhir).
    $page->assertScript('() => { const top = document.querySelector(\'[data-test="calendar-panel-history"]\').getBoundingClientRect(); const below = document.querySelector(\'[data-test="calendar-panel-detail"]\').getBoundingClientRect(); return Math.round(below.left - top.right); }', 12)
        ->assertScript('() => Math.round(window.innerWidth - 16 - document.querySelector(\'[data-test="calendar-panel-detail"]\').getBoundingClientRect().left)', 112);
});

it('D-320, domains/08-assistant-calendar/ui-panels.md §3.11 [domains/08-assistant-calendar/tests.md §2]: stepper — keadaan akhir setelah Lanjut (Selesai/Aktif/garis), aria-current hanya langkah aktif, dan reduced motion tanpa durasi', function () {
    [, , , , $appointments] = calFixture(['Siti Aminah' => AppointmentStatus::InService]);
    MedicalRecord::factory()->create(['visit_id' => Visit::factory()->create(['appointment_id' => $appointments['Siti Aminah']->id])->id, 'complaint' => 'Sakit gigi']);
    $stepper = CAL_WIZARD.' [aria-label="Langkah catatan pemeriksaan"]';
    $state = '() => [...document.querySelectorAll(\'[data-test="calendar-panel-wizard"] [data-test="step-circle"]\')].map((c) => c.dataset.state).join(",")';

    $page = calPage();
    $page->click(calCard($appointments['Siti Aminah']))->assertPresent(CAL_DETAIL)
        ->click('button:has-text("Edit catatan pemeriksaan")')->assertPresent(CAL_WIZARD)
        ->assertScript($state, 'active,pending,pending,pending')
        ->click(CAL_WIZARD.' button:has-text("Lanjut")')
        ->assertScript($state, 'done,active,pending,pending')
        ->assertScript('() => document.querySelectorAll(\''.$stepper.' li[aria-current="step"]\').length', 1)
        ->assertScript('() => document.querySelector(\''.$stepper.' li[aria-current="step"]\').textContent.includes("Langkah 2")', true)
        ->assertSeeIn($stepper.' li:first-child', 'selesai')
        ->assertAttribute($stepper.' li:first-child [data-test="step-check"]', 'data-drawn', 'true');

    // Warna akhir dari token D-320 (diulang otomatis sampai transisi selesai): Selesai --success-soft + border 1px
    // --success-border; Aktif --primary-soft + border 2px --primary; garis 1→2 penuh --success-border, 2→3 setengah --primary,
    // 3→4 kosong. Warna dinormalkan ke RGBA lewat kanvas (token oklch vs nilai terhitung oklab).
    $expected = $page->script('() => { const t = (name) => { const probe = document.createElement("div"); probe.style.color = `var(${name})`; document.body.appendChild(probe); const value = '.CAL_RGBA.'(getComputedStyle(probe).color); probe.remove(); return value; }; return [[t("--success-soft"), t("--success-border"), "1px"], [t("--primary-soft"), t("--primary"), "2px"], [1, t("--success-border")], [0.5, t("--primary")], 0]; }');
    $page->assertScript('() => { const rgba = '.CAL_RGBA.'; const circles = [...document.querySelectorAll(\''.$stepper.' [data-test="step-circle"]\')].slice(0, 2).map((c) => { const s = getComputedStyle(c); return [rgba(s.backgroundColor), rgba(s.borderTopColor), s.borderTopWidth]; }); const lines = [...document.querySelectorAll(\''.$stepper.' [data-test="step-connector-fill"]\')].map((fill) => [Math.round(fill.getBoundingClientRect().width / fill.parentElement.getBoundingClientRect().width * 100) / 100, rgba(getComputedStyle(fill.querySelector(\'[data-test="step-connector-color"]\')).backgroundColor)]); return [...circles, lines[0], lines[1], lines[2][0]]; }', $expected);

    // prefers-reduced-motion: semua durasi 0 di stepper (transisi dan animasi) [D-320, design/02-design-tokens.md §10]; Lanjut berikutnya
    // langsung ke keadaan akhir.
    calPlaywright($page, 'emulateMedia', ['reducedMotion' => 'reduce']);
    $page->assertScript('() => matchMedia("(prefers-reduced-motion: reduce)").matches', true)
        ->click(CAL_WIZARD.' button:has-text("Lanjut")')
        ->assertScript($state, 'done,done,active,pending');
    $moving = $page->script('() => [...document.querySelectorAll(\''.$stepper.' *\')].filter((el) => { const s = getComputedStyle(el); const transition = s.transitionProperty !== "none" && [...s.transitionDuration.split(","), ...s.transitionDelay.split(",")].some((t) => parseFloat(t) > 0); const animation = s.animationName !== "none" && parseFloat(s.animationDuration) > 0; return transition || animation; }).map((el) => el.dataset.test ?? el.tagName)');
    expect($moving)->toBe([], 'reduced motion: tanpa durasi gerak di stepper');
});

it('D-314, D-328, D-378 (a), domains/08-assistant-calendar/ui-calendar-grid.md §3.1, domains/08-assistant-calendar/ui.md §6.2, design/06-accessibility.md §Kalender asisten [domains/08-assistant-calendar/tests.md §2, R2a T16]: ponsel 390 — pita 30 menit berurutan (1 pasien + walk-in) = label kiri + kotak bernama (≥ 48px), tanpa "1 pasien" dan tanpa "Daftarkan" di grid; seluruh pita bisa diketuk; kotak membuka panel detail', function () {
    // D-378 (a) (keputusan user 3 Des 2026, "Ya, tampilkan kotak nama"): di ponsel kotak pasien selalu tampil dengan nama;
    // tombol "Daftarkan" sesi itu tidak ditaruh di kalender (walk-in lewat menu "Daftar walk-in"). Menggantikan harapan D-375
    // (label + "1 pasien" tanpa kotak, walk-in lewat panel daftar sesi). Ketukan seluruh pita (R2a T16) kini mengenai kotaknya.
    [, $doctor, $branch, $session, $appointments] = calFixture(['Budi Santoso' => AppointmentStatus::Registered], 5, 30);
    $next = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'capacity' => 5,
        'starts_at' => $session->ends_at, 'ends_at' => $session->ends_at->addMinutes(30),
    ]);
    $dewi = calAppointment($next, 'Dewi Lestari', AppointmentStatus::Registered, 1);
    $cardOf = [$session->id => $appointments['Budi Santoso'], $next->id => $dewi];

    $page = calPage(390, 844);
    $bands = [];
    foreach ([$session, $next] as $band) {
        $inBand = '[data-test="calendar-session-'.$band->id.'"]';
        $page->assertPresent("@calendar-session-label-{$band->id}")
            ->assertMissing("@calendar-session-chip-{$band->id}")
            ->assertScript('() => document.querySelectorAll(\''.$inBand.' [data-test^="calendar-card-"]\').length', 1)
            ->assertScript('() => document.querySelectorAll(\''.$inBand.' [data-test="calendar-free-space"]\').length', 0)
            ->assertScript('() => [...document.querySelectorAll(\''.$inBand.' button\')].filter((button) => /Daftarkan/.test(button.textContent)).length', 0);
        expect($page->script('() => document.querySelector(\''.$inBand.' [data-test="card-name"]\').getBoundingClientRect().width'))
            ->toBeGreaterThanOrEqual(48, "390: nama pasien pita {$band->id} ≥ 48px");
        $bands[$band->id] = $page->script('() => { const r = document.querySelector(\''.$inBand.'\').getBoundingClientRect(); return { top: r.top, bottom: r.bottom, x: r.right - 24 }; }');
    }
    // Area sentuh = seluruh pita (kontrol tunggal setinggi pita + 2px tiap sisi): atas, tengah, bawah mengenai kotak pita itu.
    foreach ($bands as $id => $rect) {
        foreach ([$rect['top'] + 3, ($rect['top'] + $rect['bottom']) / 2, $rect['bottom'] - 3] as $y) {
            expect($page->script('() => document.elementFromPoint('.$rect['x'].', '.$y.')?.closest(\'button[data-test^="calendar-card-"]\')?.dataset.test'))
                ->toBe("calendar-card-{$cardOf[$id]->id}", "lebar 390: ketukan y={$y} di pita {$id} mengenai kotaknya");
        }
    }
    // Batas dua pita: titik tepat di atas dan di bawah garis batas sama-sama mengenai kotak.
    $boundary = ($bands[$session->id]['bottom'] + $bands[$next->id]['top']) / 2;
    foreach ([-1, 1] as $offset) {
        expect($page->script('() => document.elementFromPoint('.$bands[$session->id]['x'].', '.($boundary + $offset).')?.closest(\'button[data-test^="calendar-card-"]\') !== null'))->toBeTrue("lebar 390: ketukan {$offset}px dari batas pita mengenai kotak");
    }
    $page->click(calCard($dewi))->assertPresent(CAL_DETAIL)->assertSeeIn(CAL_DETAIL.' [data-test="patient-card-identity"]', 'Dewi Lestari');
});

it('D-378 (a), domains/08-assistant-calendar/ui-calendar-grid.md §3.1, domains/08-assistant-calendar/ui.md §6.2 [domains/08-assistant-calendar/tests.md §2]: ponsel 390 Hari — sesi 1 jam berisi 1 pasien yang masih menerima walk-in menampilkan kotak dengan nama ≥ 48px (bukan "1 pasien"); sesi dengan kotak tersembunyi tetap punya "+N" ke panel berisi "Daftarkan pasien"', function () {
    [, $doctor, $branch, $session, $appointments] = calFixture(['Siti Aminah' => AppointmentStatus::Registered], 5, 60);
    $busy = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'capacity' => 5,
        'starts_at' => $session->ends_at, 'ends_at' => $session->ends_at->addMinutes(60),
    ]);
    foreach (['Budi Santoso', 'Dewi Lestari', 'Rahmat Hidayat'] as $queue => $name) {
        calAppointment($busy, $name, AppointmentStatus::Registered, $queue + 1);
    }

    $page = calPage(390, 844);
    $one = '[data-test="calendar-session-'.$session->id.'"]';

    $page->assertPresent(calCard($appointments['Siti Aminah']))
        ->assertMissing("@calendar-session-chip-{$session->id}")
        ->assertDontSeeIn($one, '1 pasien')
        ->assertScript('() => [...document.querySelectorAll(\''.$one.' button\')].filter((button) => /Daftarkan/.test(button.textContent)).length', 0);
    expect($page->script('() => document.querySelector(\''.$one.' [data-test="card-name"]\').getBoundingClientRect().width'))
        ->toBeGreaterThanOrEqual(48, '390: nama "Siti Aminah" ≥ 48px');

    // Paling banyak satu jalur walk-in: sesi dengan kotak tersembunyi → "+N" → panel daftar sesi → "Daftarkan pasien".
    $page->assertSeeIn("@calendar-session-chip-{$busy->id}", '+');
    // D-390: "+N" sebaris di pita 1 jam ≥ 44×44px, tanpa geser mendatar, tidak menimpa kotak.
    expect(cal2ExpectPlusButtonsTouchable($page, 'lebar 390 pita 1 jam'))->toBeGreaterThanOrEqual(1);
    $page->click("@calendar-session-chip-{$busy->id}")->assertPresent(CAL_SESSION_LIST)
        ->click(CAL_SESSION_LIST.' button:has-text("Daftarkan pasien")')->assertPresent(CAL_WALK_IN);
});

it('D-378 (b), domains/08-assistant-calendar/ui-calendar-grid.md §3.4–§3.5 [domains/08-assistant-calendar/tests.md §2]: 768 dan 390 — dalam satu sesi teks status (dan badge kotak menunggu) tampak di semua kotak atau di tidak satu pun', function () {
    // Sesi panjang (lebar penuh): semua kotak muat → semua bertuliskan status. Dua sesi beririsan (varian sempit): kotak biasa
    // tanpa teks status, jadi kotak menunggu di sesi itu juga tanpa badge (dulu badge tetap tampil bila muat, D-377 per kotak).
    [, $doctor, $branch, $session] = calFixture([
        'Dewi Lestari' => AppointmentStatus::InService, 'Siti Aminah' => AppointmentStatus::Registered,
        'Budi Santoso' => AppointmentStatus::Waiting,
    ], 10, 240);
    calPending($session, 'Rahmat Hidayat');
    $lane = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'capacity' => 5,
        'starts_at' => $session->ends_at, 'ends_at' => $session->ends_at->addMinutes(120),
    ]);
    calAppointment($lane, 'Uji Fiktif Nasution', AppointmentStatus::Registered, 1);
    calPending($lane, 'Uji Fiktif Siregar');
    $beside = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'capacity' => 5,
        // Satu dokter tidak boleh punya dua sesi dengan jam mulai sama (indeks unik); mulai 15 menit kemudian tetap beririsan.
        'starts_at' => $lane->starts_at->addMinutes(15), 'ends_at' => $lane->ends_at,
    ]);
    calAppointment($beside, 'Uji Fiktif Dongoran', AppointmentStatus::Registered, 1);

    // Per sesi: [banyak kotak tampil, banyak yang menampilkan teks status/badge].
    $perSession = '() => [...document.querySelectorAll(\'[data-test^="calendar-session-"]\')].filter((el) => /^calendar-session-\d+$/.test(el.dataset.test)).map((band) => { const cards = [...band.querySelectorAll(\'[data-test^="calendar-card-"]\')]; const shown = cards.filter((card) => { const text = card.querySelector(\'[data-test="card-status-text"]\'); if (text) { return text.getBoundingClientRect().width > 1 && getComputedStyle(text).position !== "absolute"; } const badge = [...card.querySelectorAll("span")].find((el) => el.textContent === "Belum disetujui"); return !!badge && badge.getBoundingClientRect().width > 0; }); return [band.dataset.test, cards.length, shown.length]; })';

    $page = null;
    foreach ([[768, 1024], [390, 844]] as [$width, $height]) {
        $page = calPage($width, $height, '/staff/dashboard', $page);
        $result = $page->script($perSession);
        $byBand = collect($result)->keyBy(0);

        expect($result)->not->toBeEmpty();
        foreach ($result as [$band, $cards, $shown]) {
            expect($shown === 0 || $shown === $cards)->toBeTrue("{$width}: {$band} teks status seragam ({$shown} dari {$cards})");
        }
        expect($byBand["calendar-session-{$session->id}"][2])->toBe(4, "{$width}: sesi panjang — semua 4 kotak bertuliskan status");
        expect($byBand["calendar-session-{$lane->id}"][2])->toBe(0, "{$width}: sesi beririsan — tidak satu pun (kotak menunggu ikut)");
    }
});

it('D-378 (c), domains/08-assistant-calendar/ui.md §2.4–§2.5 [domains/08-assistant-calendar/tests.md §2]: Hari — label jam pertama sumbu = jam bulat sesi pertama kolom yang tampil (ponsel satu dokter); Minggu tetap sumbu server', function () {
    // Jam beku 12.00 WIB: sesi dokter pertama 11.30–15.30. Dokter kedua punya sesi 08.00–09.00. Dokter pertama punya sesi lain
    // pukul 07.00 pada hari lain di pekan yang sama (hanya memengaruhi Minggu).
    [$assistant, $doctor, $branch, $session] = calFixture(['Siti Aminah' => AppointmentStatus::Registered], 5, 240);
    $second = calSecondDoctor($assistant, $branch, $session);
    $today = now('Asia/Jakarta')->startOfDay();
    calSessionOf($second)->update(['starts_at' => $today->setTime(8, 0)->utc(), 'ends_at' => $today->setTime(9, 0)->utc()]);
    $otherDay = $today->isMonday() ? $today->addDay() : $today->subDay();
    AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'capacity' => 5,
        'starts_at' => $otherDay->setTime(7, 0)->utc(), 'ends_at' => $otherDay->setTime(8, 0)->utc(),
    ]);
    $labels = '() => [...document.querySelectorAll(\'[data-test="calendar-axis"] [data-test="calendar-hour-label"]\')].map((el) => el.textContent)';

    // K1 (06-testing-pola-browser.md §Pola K1: satu kunjungan, tiga lebar): satu kunjungan; `resize` + `navigate` per lebar/tampilan.
    $page = calPage(390, 844, '/staff/dashboard');
    $phone = $page->script($labels);
    expect($phone[0])->toBe('11.00', 'lebar 390 Hari (satu dokter): sumbu mulai jam bulat sesi pertama dokter itu')
        ->and(end($phone))->toBe('16.00', 'lebar 390 Hari: label penutup = jam bulat setelah sesi terakhir');

    $desktop = calPage(1440, 900, '/staff/dashboard', $page)->script($labels);
    expect($desktop[0])->toBe('08.00', 'lebar 1440 Hari (dua dokter): sesi pertama semua kolom yang tampil');

    $week = calPage(1440, 900, '/staff/dashboard?view=week', $page)->script($labels);
    expect($week[0])->toBe('07.00', 'Minggu: sumbu server tidak berubah')
        ->and(end($week))->toBe('16.00');
});

it('D-316 (7), domains/08-assistant-calendar/ui.md §5 (memuat ulang) [domains/08-assistant-calendar/tests.md §2]: reload berkala dijeda selama dialog Pindahkan (isian utuh) dan selama drag (hantu utuh), lalu berjalan lagi', function () {
    [, , , $session, $appointments] = calFixture(['Budi Santoso' => AppointmentStatus::Registered, 'Dewi Lestari' => AppointmentStatus::Registered]);
    $box = calCard($appointments['Budi Santoso']);

    $page = calPage()->assertSeeIn('@calendar-count', '2 janji temu');

    // Dialog dari "Pindahkan…" + alasan setengah terisi; pendaftaran baru muncul di server.
    $page->click($box)->assertPresent(CAL_DETAIL)->click(CAL_DETAIL.' button:has-text("Pindahkan…")')
        ->assertPresent(CAL_MOVE_DIALOG)->click(CAL_MOVE_DIALOG.' label:has-text("Tetap di sesi ini, ubah urutan")')
        ->assertScript(CAL_DIALOG_SETTLED, true)->type('#reason', 'Alasan sebagian');
    $eka = calAppointment($session, 'Eka Putri', AppointmentStatus::Registered, 3);
    // Interval polling 10 dtk (POLLING_INTERVAL_SLOW_MS) > batas assertion 5 dtk: `wait(11)` = satu siklus penuh (alasan
    // sama dengan test polling v1, 06-testing-pola-browser.md §Penantian: tanpa jeda tetap (wait(11) beralasan)); tanpa satu siklus penuh, jeda polling tidak terbukti.
    $page->wait(11);
    $page->assertPresent(CAL_MOVE_DIALOG)->assertSeeIn('@calendar-count', '2 janji temu')->assertMissing(calCard($eka));
    expect($page->script('() => document.getElementById("reason").value'))->toBe('Alasan sebagian');

    // Dialog dan panel ditutup → polling berjalan lagi dalam satu siklus.
    $page->click(CAL_MOVE_DIALOG.' button:has-text("Kembali")')->assertMissing(CAL_MOVE_DIALOG)
        ->assertScript(calPanelReady(CAL_DETAIL), true)->keys(CAL_DETAIL.' h2', ['Escape'])->assertMissing(CAL_DETAIL);
    $page->wait(11);
    $page->assertSeeIn('@calendar-count', '3 janji temu')->assertPresent(calCard($eka));

    // Selama drag (kotak diambil) polling juga dijeda: hantu tetap, data baru belum muncul.
    $page->keys($box, ['Space'])->assertPresent(CAL_GHOST);
    $fajar = calAppointment($session, 'Fajar Nugroho', AppointmentStatus::Registered, 4);
    $page->wait(11);
    $page->assertPresent(CAL_GHOST)->assertSeeIn('@calendar-count', '3 janji temu')->assertMissing(calCard($fajar));
    $page->keys($box, ['Escape'])->assertMissing(CAL_GHOST);
});

it('D-316 (7), domains/08-assistant-calendar/ui-calendar-grid.md §3.6–§3.7 [domains/08-assistant-calendar/tests.md §2]: setelah drag membuka dialog lalu dialog ditutup ("Kembali"), polling berjalan lagi', function () {
    [, , , $session, $appointments] = calFixture(['Budi Santoso' => AppointmentStatus::Registered, 'Dewi Lestari' => AppointmentStatus::Registered]);
    $box = calCard($appointments['Budi Santoso']);

    $page = calPage()->assertSeeIn('@calendar-count', '2 janji temu');
    $page->keys($box, ['Space'])->assertPresent(CAL_GHOST);
    $page->keys($box, ['ArrowDown'])->keys($box, ['Enter'])->assertPresent(CAL_MOVE_DIALOG)
        ->click(CAL_MOVE_DIALOG.' button:has-text("Kembali")')->assertMissing(CAL_MOVE_DIALOG)->assertMissing(CAL_GHOST);
    $eka = calAppointment($session, 'Eka Putri', AppointmentStatus::Registered, 3);
    // Satu siklus polling penuh (alasan di test di atas).
    $page->wait(11);
    $page->assertSeeIn('@calendar-count', '3 janji temu')->assertPresent(calCard($eka));
});

/**
 * Mulai drag pointer pada `$from` (tekan + gerak kecil melewati ambang 4px), lalu ke `$dy` px dari atas pita `$band`. Pita
 * sesi kosong baru dirender setelah drag dimulai (D-328), jadi posisinya diukur sesudah langkah pertama.
 */
function cal2PointerDragToHidden(mixed $page, string $from, string $band, float $dy): void
{
    $start = calPoint($page, $from);
    calPlaywright($page, 'mouseMove', ['x' => $start['x'], 'y' => $start['y'], 'steps' => 1]);
    calPlaywright($page, 'mouseDown', ['button' => 'left', 'clickCount' => 1]);
    calPlaywright($page, 'mouseMove', ['x' => $start['x'], 'y' => $start['y'] + 8, 'steps' => 2]);
    $page->assertPresent($band);
    $to = calPoint($page, $band, $dy);
    calPlaywright($page, 'mouseMove', ['x' => $to['x'], 'y' => $to['y'], 'steps' => 12]);
}

/** Ekspresi JS: gaya pita sesi `$sessionId` (null bila tidak dirender) untuk membandingkan keadaan diam/drag (D-328). */
function cal2BandLook(int $sessionId): string
{
    return '() => { const band = document.querySelector(\'[data-test="calendar-session-'.$sessionId.'"]\'); if (band === null) return null; const s = getComputedStyle(band); return { border: s.borderTopStyle, background: s.backgroundColor, left: Math.round(band.getBoundingClientRect().left), width: Math.round(band.getBoundingClientRect().width) }; }';
}

it('D-328, domains/08-assistant-calendar/ui-calendar-grid.md §3.1 [domains/08-assistant-calendar/tests.md §2]: sesi kosong tidak terlihat di 1440 dan 390; kolom dokter tanpa pasien tetap tampil dan area sesi kosong berlatar biasa, bukan "Tidak tersedia"', function () {
    [$assistant, $doctor, $branch, $session, $appointments] = calFixture(['Budi Santoso' => AppointmentStatus::Registered]);
    $otherDoctor = calSecondDoctor($assistant, $branch, $session);
    $otherEmpty = calSessionOf($otherDoctor);
    // Sesi kosong dokter pertama sesudah sesinya (dipakai di 390, satu dokter per layar).
    $ownEmpty = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'capacity' => 5,
        'starts_at' => $session->ends_at, 'ends_at' => $session->ends_at->addMinutes(60),
    ]);

    $page = calPage()
        ->assertPresent("@calendar-session-{$session->id}")
        ->assertPresent(calCard($appointments['Budi Santoso']))
        ->assertMissing("@calendar-session-{$otherEmpty->id}")
        ->assertMissing("@calendar-session-{$ownEmpty->id}")
        ->assertPresent("@calendar-column-header-doctor-{$otherDoctor->id}");
    // Jalur walk-in hanya di pita yang tampil (tanpa titik masuk baru).
    expect($page->script('() => [...document.querySelectorAll(\'[data-test="calendar-free-space"], [data-test^="calendar-session-chip-"]\')].every((el) => el.closest(\'[data-test="calendar-session-'.$session->id.'"]\') !== null)'))->toBeTrue('1440: "Daftarkan" hanya di pita yang tampil');

    // Titik di tengah tempat sesi kosong dokter kedua (jam sama dengan sesi dokter pertama): latar kolom biasa, bukan pola
    // "Tidak tersedia" dan bukan pita.
    $probe = $page->script('() => { const own = document.querySelector(\'[data-test="calendar-session-'.$session->id.'"]\').getBoundingClientRect(); const column = document.querySelector(\'[data-test="calendar-column-doctor-'.$otherDoctor->id.'"]\').getBoundingClientRect(); const el = document.elementFromPoint(column.left + column.width / 2, own.top + Math.min(own.height / 2, 60)); return { gap: el?.closest(\'[data-test^="calendar-gap-"]\') !== null, band: el?.closest(\'[data-test^="calendar-session-"]\') !== null, column: el?.closest(\'[data-test="calendar-column-doctor-'.$otherDoctor->id.'"]\') !== null }; }');
    expect($probe)->toBe(['gap' => false, 'band' => false, 'column' => true], '1440: area sesi kosong berlatar biasa');

    $page->resize(390, 844)->refresh()->assertNoJavaScriptErrors()
        ->assertPresent("@calendar-session-{$session->id}")
        ->assertMissing("@calendar-session-{$ownEmpty->id}")
        ->assertMissing("@calendar-session-{$otherEmpty->id}");
});

it('D-328, D-316, domains/08-assistant-calendar/ui-calendar-grid.md §3.6–§3.7 [domains/08-assistant-calendar/tests.md §2]: drag pointer ke sesi kosong — pita muncul samar saat drag dimulai, menyala saat di bawah pointer, lepas → dialog → alasan → pengganti tampil di sesi itu; pita lain tidak bergeser', function () {
    [$assistant, , $branch, $session, $appointments] = calFixture(['Budi Santoso' => AppointmentStatus::Registered, 'Dewi Lestari' => AppointmentStatus::Registered]);
    $target = calSessionOf(calSecondDoctor($assistant, $branch, $session));
    $budi = $appointments['Budi Santoso'];
    $range = cal2Range($target);
    $band = '[data-test="calendar-session-'.$target->id.'"]';

    $page = calPage()->assertMissing($band);
    $ownBefore = $page->script(cal2BandLook($session->id));

    // Tekan + gerak kecil melewati ambang 4px: drag dimulai, pita kosong sah muncul samar (putus-putus, tanpa latar — D-368).
    $start = calPoint($page, '[data-test="calendar-card-'.$budi->id.'"]');
    calPlaywright($page, 'mouseMove', ['x' => $start['x'], 'y' => $start['y'], 'steps' => 1]);
    calPlaywright($page, 'mouseDown', ['button' => 'left', 'clickCount' => 1]);
    calPlaywright($page, 'mouseMove', ['x' => $start['x'], 'y' => $start['y'] + 8, 'steps' => 2]);
    $page->assertPresent(CAL_GHOST)->assertPresent($band)
        ->assertScript("() => getComputedStyle(document.querySelector('{$band}')).borderTopStyle", 'dashed')
        ->assertScript("() => getComputedStyle(document.querySelector('{$band}')).backgroundColor", 'rgba(0, 0, 0, 0)')
        ->assertSeeIn("@calendar-session-label-{$target->id}", "{$range} · 0/5");
    // D-329: garis putus-putus `--input` 1px di keempat sisi (tanpa garis kiri 2px pita biasa).
    expect($page->script("() => { const s = getComputedStyle(document.querySelector('{$band}')); return [s.borderTopWidth, s.borderRightWidth, s.borderBottomWidth, s.borderLeftWidth, s.borderLeftStyle, s.borderTopColor === ".cal2TokenColor('--input', 'borderTopColor').', s.borderLeftColor === '.cal2TokenColor('--input', 'borderTopColor').']; }'))
        ->toBe(['1px', '1px', '1px', '1px', 'dashed', true, true], 'pita samar: putus-putus --input 1px di semua sisi');
    $ownDuring = $page->script(cal2BandLook($session->id));
    expect([$ownDuring['left'], $ownDuring['width']])->toBe([$ownBefore['left'], $ownBefore['width']], 'pita asal tidak bergeser atau berubah lebar');

    // Ke pita kosong: menyala seperti tujuan sah lain (cincin + --primary-soft), teks hantu.
    $to = calPoint($page, $band, 60);
    calPlaywright($page, 'mouseMove', ['x' => $to['x'], 'y' => $to['y'], 'steps' => 12]);
    $page->assertSeeIn('@calendar-drag-ghost-helper', "Pindah ke {$range} WIB (sisa 5)")
        ->assertScript("() => getComputedStyle(document.querySelector('{$band}')).backgroundColor === ".cal2TokenColor('--primary-soft'), true)
        ->assertScript("() => getComputedStyle(document.querySelector('{$band}')).boxShadow.includes(".cal2TokenColor('--primary').')', true);
    calPointerUp($page);

    // Dialog pindah sesi yang sama (alasan wajib); pita tujuan tetap tampil selama dialog terbuka.
    $page->assertPresent(CAL_MOVE_DIALOG)
        ->assertSeeIn(CAL_MOVE_DIALOG, 'Pindahkan Budi Santoso ke sesi')
        ->assertPresent($band)
        ->assertScript('() => document.querySelector(\'[data-test="move-appointment-dialog"] button[type="submit"]\').disabled', true)
        ->assertScript(CAL_DIALOG_SETTLED, true)
        ->type('#reason', 'Dokter berhalangan');
    // D-329 (tanpa kedip): catat bila pita tujuan pernah hilang dari DOM antara kirim dan kalender baru tiba.
    $page->script("() => { window.__bandGone = false; new MutationObserver(() => { if (document.querySelector('{$band}') === null) window.__bandGone = true; }).observe(document.body, { childList: true, subtree: true }); }");
    $page->click(CAL_MOVE_DIALOG.' button[type="submit"]')
        ->assertMissing(CAL_MOVE_DIALOG)
        ->assertScript(calToast("Budi Santoso dipindah ke sesi {$range} WIB, nomor antrean 1."), true);

    $replacement = Appointment::query()->where('appointment_session_id', $target->id)->where('patient_id', $budi->patient_id)->sole();
    // Sesi tujuan kini tidak kosong: pita biasa (latar --muted) berisi kotak pengganti tersorot "Baru" dan terfokus.
    $page->assertPresent($band.' [data-test="calendar-card-'.$replacement->id.'"]')
        ->assertScript('() => window.__bandGone', false)
        // D-360/D-368: sesi biasa tanpa permukaan; tujuan terlarang tidak menyala (tetap transparan, bukan --primary-soft).
        ->assertScript("() => getComputedStyle(document.querySelector('{$band}')).backgroundColor", 'rgba(0, 0, 0, 0)')
        ->assertSeeIn(calCard($replacement), 'Baru')
        ->assertScript(CAL_ACTIVE, "calendar-card-{$replacement->id}");
});

it('D-328, domains/08-assistant-calendar/ui-calendar-grid.md §3.6 [domains/08-assistant-calendar/tests.md §2]: drag dibatalkan (lepas di luar pita, Esc, atau "Kembali" di dialog) → sesi kosong hilang lagi', function () {
    [$assistant, , $branch, $session, $appointments] = calFixture(['Budi Santoso' => AppointmentStatus::Registered, 'Dewi Lestari' => AppointmentStatus::Registered]);
    $target = calSessionOf(calSecondDoctor($assistant, $branch, $session));
    $box = '[data-test="calendar-card-'.$appointments['Budi Santoso']->id.'"]';
    $band = '[data-test="calendar-session-'.$target->id.'"]';

    $page = calPage()->assertMissing($band);

    // Lepas di luar pita (di toolbar): tanpa dialog, pita kosong hilang.
    calPointerDragTo($page, $box, calPoint($page, '[data-test="calendar-date-title"]'));
    $page->assertPresent(CAL_GHOST)->assertPresent($band);
    calPointerUp($page);
    $page->assertMissing(CAL_GHOST)->assertMissing(CAL_MOVE_DIALOG)->assertMissing($band);

    // Esc saat mengambil dengan keyboard.
    $page->keys($box, ['Space'])->assertPresent(CAL_GHOST)->assertPresent($band);
    $page->keys($box, ['Escape'])->assertMissing(CAL_GHOST)->assertMissing($band);

    // Lepas di sesi kosong lalu "Kembali" di dialog: tanpa request, pita kosong hilang.
    cal2PointerDragToHidden($page, $box, $band, 60);
    calPointerUp($page);
    // Klik setelah dialog diam (CAL_DIALOG_SETTLED, BR2-LAPORAN §3: masukan saat animasi buka sesudah drag pointer bisa hilang).
    $page->assertPresent(CAL_MOVE_DIALOG)->assertPresent($band)
        ->assertScript(CAL_DIALOG_SETTLED, true)
        ->click(CAL_MOVE_DIALOG.' button:has-text("Kembali")')
        ->assertMissing(CAL_MOVE_DIALOG)->assertMissing($band);
    expect(Appointment::query()->where('appointment_session_id', $target->id)->count())->toBe(0);
});

it('D-328, D-316 (f), domains/08-assistant-calendar/ui-calendar-grid.md §3.6, domains/08-assistant-calendar/ui.md §4, design/06-accessibility.md §Kalender asisten [domains/08-assistant-calendar/tests.md §2]: keyboard — Spasi mengambil, panah kanan sampai ke sesi kosong (menyala, diumumkan), Enter lepas → dialog pindah sesi', function () {
    [$assistant, , $branch, $session, $appointments] = calFixture(['Budi Santoso' => AppointmentStatus::Registered, 'Dewi Lestari' => AppointmentStatus::Registered]);
    $target = calSessionOf(calSecondDoctor($assistant, $branch, $session));
    $targetRange = cal2Range($target);
    $box = calCard($appointments['Budi Santoso']);
    $band = '[data-test="calendar-session-'.$target->id.'"]';

    $page = calPage()->assertMissing($band);
    $page->keys($box, ['Space'])->assertPresent(CAL_GHOST)->assertPresent($band)
        ->assertScript("() => getComputedStyle(document.querySelector('{$band}')).borderTopStyle", 'dashed');
    $page->keys($box, ['ArrowRight'])
        ->assertSeeIn('@calendar-drag-ghost-helper', "Pindah ke {$targetRange} WIB (sisa 5)")
        ->assertScript("() => getComputedStyle(document.querySelector('{$band}')).backgroundColor === ".cal2TokenColor('--primary-soft'), true)
        ->assertScript(calLive('Sesi '.calRangePattern($targetRange).', drg\\. Budi Hartono, sisa 5\\.'), true);
    $page->keys($box, ['Enter'])->assertPresent(CAL_MOVE_DIALOG)
        ->assertScript(calLive('Dilepas\\. Konfirmasi di dialog\\.'), true)
        ->assertSeeIn(CAL_MOVE_DIALOG, 'Pindahkan Budi Santoso ke sesi')
        ->assertSeeIn(CAL_MOVE_DIALOG, 'Alasan pindah jadwal');
});

it('D-329, D-328, domains/08-assistant-calendar/ui-calendar-grid.md §3.1 dan §3.6 [domains/08-assistant-calendar/tests.md §2, R3-REVIEW no. 3]: sesi kosong beririsan — diam: pita berisi lebar penuh; drag: berbagi lajur dengan pita samar; lepas tepat di sesi kosong setelah pergeseran → dialog sesi itu → pengganti tampil', function () {
    [, $doctor, $branch, $session, $appointments] = calFixture(['Budi Santoso' => AppointmentStatus::Registered, 'Dewi Lestari' => AppointmentStatus::Registered]);
    // Sesi kosong dokter yang sama, beririsan di tengah sesi berisi (pola data demo 13.00–16.00 berisi + 13.30–14.00 kosong).
    $empty = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'capacity' => 5,
        'starts_at' => $session->starts_at->addMinutes(60), 'ends_at' => $session->starts_at->addMinutes(120),
    ]);
    $budi = $appointments['Budi Santoso'];
    $range = cal2Range($empty);
    $band = '[data-test="calendar-session-'.$empty->id.'"]';
    $column = '[data-test="calendar-column-doctor-'.$doctor->id.'"]';

    $page = calPage()->assertMissing($band);
    $columnWidth = $page->script("() => document.querySelector('{$column}').getBoundingClientRect().width");
    $atRest = $page->script(cal2BandLook($session->id));
    // Diam: lajur hanya dari sesi tampil — pita berisi selebar kolom (dikurangi inset 2 × 2px, D-361).
    expect(abs($atRest['width'] - ($columnWidth - 4)))->toBeLessThanOrEqual(1, 'diam: pita berisi lebar penuh');

    cal2PointerDragToHidden($page, '[data-test="calendar-card-'.$budi->id.'"]', $band, 30);
    $during = $page->script(cal2BandLook($session->id));
    $shown = $page->script(cal2BandLook($empty->id));
    // Drag: pita berisi dan pita samar berbagi kolom (setengah-setengah), pita samar di kanan.
    expect(abs($during['width'] - $atRest['width'] / 2))->toBeLessThanOrEqual(2, 'drag: pita berisi setengah lebar')
        ->and(abs($shown['width'] - $atRest['width'] / 2))->toBeLessThanOrEqual(2, 'drag: pita samar setengah lebar')
        ->and($shown['left'])->toBeGreaterThan($during['left'] + $during['width'] - 2)
        ->and($shown['border'])->toBe('dashed');
    // Pointer sudah di pita samar yang baru diukur: menyala (dnd-kit mengukur ulang setelah pergeseran).
    $page->assertSeeIn('@calendar-drag-ghost-helper', "Pindah ke {$range} WIB (sisa 5)")
        ->assertScript("() => getComputedStyle(document.querySelector('{$band}')).backgroundColor === ".cal2TokenColor('--primary-soft'), true);
    calPointerUp($page);

    $page->assertPresent(CAL_MOVE_DIALOG)
        ->assertSeeIn(CAL_MOVE_DIALOG, "Pindahkan Budi Santoso ke sesi {$range}")
        ->assertScript(CAL_DIALOG_SETTLED, true)
        ->type('#reason', 'Dokter berhalangan')
        ->click(CAL_MOVE_DIALOG.' button[type="submit"]')
        ->assertMissing(CAL_MOVE_DIALOG);

    $replacement = Appointment::query()->where('appointment_session_id', $empty->id)->where('patient_id', $budi->patient_id)->sole();
    $page->assertPresent($band.' [data-test="calendar-card-'.$replacement->id.'"]')
        ->assertScript(CAL_ACTIVE, "calendar-card-{$replacement->id}");
});

it('D-329, domains/08-assistant-calendar/ui.md §6.2 [domains/08-assistant-calendar/tests.md §2, R3-REVIEW no. 8]: ponsel 390 — judul tanggal pendek utuh untuk nama hari dan bulan terlebar', function () {
    calFixture();

    // "Kam, 20 Agu 2026" dan "Jum, 28 Agu 2026" = judul pendek terlebar 2026–2027 (16px/600); "Min" dan "Sen" sebagai pembanding.
    // K1 (06-testing-pola-browser.md §Pola K1: satu kunjungan, tiga lebar): satu kunjungan; `navigate` per tanggal.
    $page = null;
    foreach (['2026-08-20' => 'Kam, 20 Agu 2026', '2026-08-28' => 'Jum, 28 Agu 2026', '2026-08-30' => 'Min, 30 Agu 2026', '2026-11-30' => 'Sen, 30 Nov 2026'] as $date => $title) {
        $page = calPage(390, 844, "/staff/dashboard?date={$date}", $page)->assertSeeIn('@calendar-date-title', $title);
        $fit = $page->script('() => { const s = document.querySelector(\'[data-test="calendar-date-title"] span\'); return { fits: s.scrollWidth <= s.clientWidth, page: document.documentElement.scrollWidth <= window.innerWidth }; }');
        expect($fit)->toBe(['fits' => true, 'page' => true], "390: judul \"{$title}\" utuh tanpa elipsis, halaman tanpa gulir mendatar");
    }
});

it('D-392 (S1), domains/08-assistant-calendar/ui.md §6.2 [domains/08-assistant-calendar/tests.md §2]: ponsel 390 — segmen Hari/Minggu berpadding 12px seperti layar besar dan teks ±4px lebih lega dari tepi tombol; judul tanggal pendek terlebar utuh; pemilih dokter bernama panjang berelipsis; tanpa geser mendatar; target 44px', function () {
    [, $doctor] = calFixture();
    $doctor->update(['display_name' => 'drg. Dokter Dengan Nama Sangat Panjang Sekali Sampai Terpotong Elipsis']);

    $page = calPage(390, 844, '/staff/dashboard?date=2026-08-20')->assertSeeIn('@calendar-date-title', 'Kam, 20 Agu 2026');
    $look = $page->script(<<<'JS'
        () => {
            const rect = (el) => { const r = el.getBoundingClientRect(); return {left: r.left, right: r.right, width: r.width, height: r.height}; };
            const segments = [...document.querySelectorAll('[data-test="calendar-view"] [role="radio"]')].map((radio) => {
                const range = document.createRange();
                range.selectNodeContents(radio);
                const text = range.getBoundingClientRect();
                const box = radio.getBoundingClientRect();
                const style = getComputedStyle(radio);

                return {label: radio.textContent.trim(), paddingLeft: parseFloat(style.paddingLeft), paddingRight: parseFloat(style.paddingRight), gapLeft: text.left - box.left, gapRight: box.right - text.right, height: box.height};
            });
            const title = document.querySelector('[data-test="calendar-date-title"] span');
            const doctor = document.querySelector('[data-test="calendar-filter-doctor"]');
            const value = doctor.querySelector('[data-slot="select-value"]');

            return {
                segments,
                titleFits: title.scrollWidth <= title.clientWidth,
                doctorHeight: doctor.getBoundingClientRect().height,
                doctorRight: doctor.getBoundingClientRect().right,
                valueOverflow: getComputedStyle(value).textOverflow,
                valueClipped: value.scrollWidth > value.clientWidth,
                groupRight: rect(document.querySelector('[data-test="calendar-view"]')).right,
                viewport: window.innerWidth,
                page: document.documentElement.scrollWidth <= window.innerWidth,
            };
        }
        JS);

    // Padding kiri-kanan = layar besar (`px-3` = 12px); sebelumnya 8px. Lebar isi segmen ditentukan flex (±38px), bukan teks, jadi
    // yang bertambah adalah lebar tombol: OQ-110 S1 mencatat teks "Minggu" ±50px dalam tombol ±54px (±2px tiap sisi); keputusan
    // user (D-392 S1) = ±4px lebih lega tiap sisi, yaitu jarak teks ke tepi tombol ≥ 6px (±2px + 4px; 0,5px toleransi subpiksel).
    expect(array_column($look['segments'], 'label'))->toBe(['Hari', 'Minggu']);
    foreach ($look['segments'] as $segment) {
        expect($segment['paddingLeft'])->toEqual(12, "390: padding kiri segmen {$segment['label']}")
            ->and($segment['paddingRight'])->toEqual(12, "390: padding kanan segmen {$segment['label']}")
            ->and($segment['gapLeft'])->toBeGreaterThanOrEqual(5.5, "390: teks \"{$segment['label']}\" ≥6px dari tepi kiri tombol (sebelumnya ±2px)")
            ->and($segment['gapRight'])->toBeGreaterThanOrEqual(5.5, "390: teks \"{$segment['label']}\" ≥6px dari tepi kanan tombol (sebelumnya ±2px)")
            ->and($segment['height'])->toBeGreaterThanOrEqual(44.0, "390: segmen {$segment['label']} ≥44px");
    }

    expect($look['titleFits'])->toBeTrue('390: judul pendek terlebar utuh tanpa elipsis')
        ->and($look['valueOverflow'])->toBe('ellipsis', '390: nilai pemilih dokter berelipsis')
        ->and($look['valueClipped'])->toBeTrue('390: nama dokter panjang dipotong dengan "…", bukan melebar')
        ->and($look['doctorHeight'])->toBeGreaterThanOrEqual(44.0, '390: pemilih dokter ≥44px')
        ->and($look['doctorRight'])->toBeLessThanOrEqual((float) $look['viewport'], '390: pemilih dokter di dalam layar')
        ->and($look['page'])->toBeTrue('390: halaman tanpa geser mendatar');
});

/*
 * K4 — rombak visual tanpa wadah pita (D-360 keputusan user 2 Des 2026; D-361..D-371). Harapan dari domains/08-assistant-calendar/ui-calendar-grid.md §3.1–§3.5, domains/08-assistant-calendar/ui.md §2.6–§2.7
 * dan domains/08-assistant-calendar/tests.md §2; ukuran terhitung di browser nyata.
 */
it('D-360, D-362, D-369, domains/08-assistant-calendar/ui-calendar-grid.md §3.1 [domains/08-assistant-calendar/tests.md §2]: sesi tanpa permukaan — tanpa latar, garis, atau radius; label, daftar kotak, dan tombol teks tanpa tambalan latar/z-index', function () {
    [, , , $session] = calFixture(['Siti Aminah' => AppointmentStatus::Registered, 'Budi Santoso' => AppointmentStatus::Waiting]);

    $look = calPage()->script('() => { const band = document.querySelector(\'[data-test="calendar-session-'.$session->id.'"]\'); const s = getComputedStyle(band); const parts = [band.querySelector(\'[data-test="calendar-session-label-'.$session->id.'"]\'), band.querySelector(\'[data-test="calendar-box-list"]\')].map((el) => { const p = getComputedStyle(el); return [p.backgroundColor, p.zIndex]; }); return { background: s.backgroundColor, borders: [s.borderTopWidth, s.borderRightWidth, s.borderBottomWidth, s.borderLeftWidth], radius: s.borderTopLeftRadius, shadow: s.boxShadow, parts }; }');

    expect($look['background'])->toBe('rgba(0, 0, 0, 0)', 'sesi tanpa latar')
        ->and($look['borders'])->toBe(['0px', '0px', '0px', '0px'], 'sesi tanpa garis')
        ->and($look['radius'])->toBe('0px', 'sesi tanpa radius')
        ->and($look['shadow'])->toBe('none')
        ->and($look['parts'])->toBe([['rgba(0, 0, 0, 0)', 'auto'], ['rgba(0, 0, 0, 0)', 'auto']], 'tanpa tambalan latar/z-index (D-369)');
});

it('D-360, D-363, domains/08-assistant-calendar/ui-calendar-grid.md §3.4 [domains/08-assistant-calendar/tests.md §2]: latar kotak = token -soft status (biru Terdaftar, kuning Menunggu, hijau Selesai), tanpa garis', function () {
    [, , , , $appointments] = calFixture(['Siti Aminah' => AppointmentStatus::Registered, 'Budi Santoso' => AppointmentStatus::Waiting, 'Dewi Lestari' => AppointmentStatus::Completed]);
    $page = calPage();

    foreach (['Siti Aminah' => '--info-soft', 'Budi Santoso' => '--warning-soft', 'Dewi Lestari' => '--success-soft'] as $name => $token) {
        $card = '[data-test="calendar-card-'.$appointments[$name]->id.'"]';

        $page->assertScript("() => getComputedStyle(document.querySelector('{$card}')).backgroundColor === ".cal2TokenColor($token), true)
            ->assertScript("() => getComputedStyle(document.querySelector('{$card}')).borderLeftWidth", '0px');
    }
});

it('D-367, domains/08-assistant-calendar/ui-calendar-grid.md §3.3, design/06-accessibility.md §Kalender asisten [domains/08-assistant-calendar/tests.md §2]: slot "Daftarkan" tidak tampak saat diam, tampak saat hover sesi dan saat fokus di dalam sesi; garis putus-putus --input', function () {
    [, , , $session, $appointments] = calFixture(['Siti Aminah' => AppointmentStatus::Registered]);
    $band = '[data-test="calendar-session-'.$session->id.'"]';
    $slot = $band.' button[data-test="calendar-free-space"]';

    $page = calPage()->assertPresent($slot)
        ->assertScript("() => getComputedStyle(document.querySelector('{$slot}')).opacity", '0')
        ->assertScript("() => [getComputedStyle(document.querySelector('{$slot}')).borderTopStyle, getComputedStyle(document.querySelector('{$slot}')).borderTopColor === ".cal2TokenColor('--input', 'borderTopColor').']', ['dashed', true]);

    $page->hover($band.' [data-test="calendar-session-label-'.$session->id.'"]')
        ->assertScript("() => getComputedStyle(document.querySelector('{$slot}')).opacity", '1');

    $page->hover('[data-test="calendar-axis-zone"]')
        ->assertScript("() => getComputedStyle(document.querySelector('{$slot}')).opacity", '0')
        ->script("() => document.querySelector('[data-test=\"calendar-card-{$appointments['Siti Aminah']->id}\"]').focus()");
    $page->assertScript("() => getComputedStyle(document.querySelector('{$slot}')).opacity", '1');
});

it('D-360, D-366, domains/08-assistant-calendar/ui-calendar-grid.md §3.2 [domains/08-assistant-calendar/tests.md §2]: "+N lainnya" tombol teks tanpa garis/latar membuka panel daftar pasien sesi', function () {
    [, , , $session] = calFixture(['Siti Aminah' => AppointmentStatus::Registered, 'Budi Santoso' => AppointmentStatus::Registered, 'Dewi Lestari' => AppointmentStatus::Registered], 5, 60);
    $chip = '[data-test="calendar-session-chip-'.$session->id.'"]';

    $page = calPage()->assertSeeIn($chip, '+2 lainnya')
        ->assertScript("() => { const s = getComputedStyle(document.querySelector('{$chip}')); return [s.backgroundColor, s.borderTopWidth]; }", ['rgba(0, 0, 0, 0)', '0px']);

    $page->click($chip)
        ->assertPresent('[data-test="calendar-panel-session-list"]');
});

/*
 * K4 putaran 2 — R4-REVIEW no. 1 (tombol "Daftarkan" tersembunyi memakan lebar) dan D-372 (label jam + kuota di setiap sesi;
 * keputusan orchestrator msg_50bdb47600b9). Lebar diukur di browser nyata.
 */
it('R4 no. 1, D-372, domains/08-assistant-calendar/ui-calendar-grid.md §3.1 [domains/08-assistant-calendar/tests.md §2]: label sesi beririsan tidak terpotong; "Daftarkan" bertumpuk di label tanpa menggeser isi saat hover, latar = permukaan grid', function () {
    [$assistant, $doctor, $branch, $session] = calFixture(['Siti Aminah' => AppointmentStatus::Registered], 5, 60);
    $overlap = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'capacity' => 5,
        'starts_at' => $session->starts_at->addMinutes(30), 'ends_at' => $session->ends_at->addMinutes(30),
    ]);
    calAppointment($overlap, 'Budi Santoso', AppointmentStatus::Registered, 1);
    calSecondDoctor($assistant, $branch, $session);
    $band = '[data-test="calendar-session-'.$session->id.'"]';
    $chip = '[data-test="calendar-session-chip-'.$session->id.'"]';
    $labels = '() => [...document.querySelectorAll(\'[data-test^="calendar-session-label-"]\')].map((el) => [el.textContent, el.scrollWidth <= el.clientWidth])';

    $page = null;
    foreach ([[768, 1024], [1440, 900]] as [$width, $height]) {
        $page = calPage($width, $height, page: $page);
        $cut = array_values(array_filter($page->script($labels), fn (array $label): bool => ! $label[1]));

        expect($cut)->toBe([], "{$width}: label sesi beririsan utuh (scrollWidth ≤ clientWidth)");
    }

    $page->assertScript("() => getComputedStyle(document.querySelector('{$chip}')).opacity", '0');
    $before = $page->script("() => [...document.querySelectorAll('{$band} p, {$band} [data-test^=\"calendar-card-\"]')].map((el) => JSON.stringify(el.getBoundingClientRect()))");
    $page->hover($chip)
        ->assertScript("() => getComputedStyle(document.querySelector('{$chip}')).opacity", '1')
        ->assertScript("() => getComputedStyle(document.querySelector('{$chip}')).backgroundColor === ".cal2TokenColor('--card'), true);
    $after = $page->script("() => [...document.querySelectorAll('{$band} p, {$band} [data-test^=\"calendar-card-\"]')].map((el) => JSON.stringify(el.getBoundingClientRect()))");

    expect($after)->toBe($before, 'hover tidak menggeser label atau kotak');
});

it('R4 no. 1, D-372, domains/08-assistant-calendar/ui-calendar-grid.md §3.1, domains/08-assistant-calendar/ui.md §2.4 [domains/08-assistant-calendar/tests.md §2]: Minggu — setiap kotak memuat nama pasien; sesi 30 menit tampil label jam + kuota dan "N pasien" tanpa kotak', function () {
    [, $doctor, $branch, $session, $appointments] = calFixture(['Siti Aminah' => AppointmentStatus::Registered, 'Budi Santoso' => AppointmentStatus::Registered], 5, 60);
    $short = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'capacity' => 5,
        'starts_at' => $session->ends_at, 'ends_at' => $session->ends_at->addMinutes(30),
    ]);
    calAppointment($short, 'Dewi Lestari', AppointmentStatus::Registered, 1);

    $page = calPage(1440, 900, '/staff/dashboard?view=week');
    $names = $page->script('() => [...document.querySelectorAll(\'[data-test^="calendar-card-"] [data-test="card-name"]\')].map((el) => [el.textContent, el.getBoundingClientRect().width])');

    expect($names)->not->toBeEmpty();

    foreach ($names as [$name, $width]) {
        expect($width)->toBeGreaterThanOrEqual(48, "kotak Minggu memuat nama \"{$name}\" (bukan hanya nomor + titik)");
    }

    $page->assertPresent('[data-test="calendar-card-'.$appointments['Siti Aminah']->id.'"]')
        ->assertSeeIn('[data-test="calendar-session-label-'.$short->id.'"]', '/5')
        ->assertSeeIn('[data-test="calendar-session-chip-'.$short->id.'"]', '1 pasien')
        ->assertScript('() => document.querySelector(\'[data-test="calendar-session-'.$short->id.'"] [data-test^="calendar-card-"]\') === null', true);
});

/*
 * K4 putaran 3 — R4-REVIEW putaran 2 P2-1 dan P2-2, D-375 (jawaban orchestrator msg_d78cd537085c). Lebar diukur di browser
 * nyata pada 390, 768, dan 1440, Hari dan Minggu.
 */
/*
 * D-390 (keputusan user 3 Des 2026, V1 W1), domains/08-assistant-calendar/ui-calendar-grid.md §3.2, domains/08-assistant-calendar/ui.md §6.2, design/06-accessibility.md §Kalender asisten: di ponsel tombol teks "+N" ≥ 44×44px.
 * Lebar = `getBoundingClientRect`; tinggi efektif = tinggi tombol atau, bila ada `::after` absolut (pita 30 menit, kontrol
 * tunggal), tinggi `::after`. Area efektif (tombol + `::after`) tidak boleh menimpa kotak sesinya.
 */
const CAL2_PLUS_BUTTONS = <<<'JS'
() => [...document.querySelectorAll('[data-test^="calendar-session-chip-"]')]
    .filter((button) => /^\+\d+$/.test(button.textContent.trim()))
    .map((button) => {
        const rect = button.getBoundingClientRect();
        const after = getComputedStyle(button, '::after');
        const afterHeight = after.position === 'absolute' ? parseFloat(after.height) : 0;
        const height = Math.max(rect.height, afterHeight);
        const top = rect.top - (height - rect.height) / 2;
        let band = button;
        while (band !== null && !/^calendar-session-\d+$/.test(band.dataset.test ?? '')) {
            band = band.parentElement;
        }
        const overlaps = [...band.querySelectorAll('[data-test^="calendar-card-"]')].some((card) => {
            const c = card.getBoundingClientRect();
            return rect.left < c.right - 0.5 && rect.right > c.left + 0.5 && top < c.bottom - 0.5 && top + height > c.top + 0.5;
        });
        return { name: button.textContent.trim(), width: rect.width, height, overlaps };
    })
JS;

/** Asersi D-390 untuk semua "+N" yang tampil di halaman ponsel (390) sekarang; mengembalikan banyaknya. */
function cal2ExpectPlusButtonsTouchable(mixed $page, string $where): int
{
    $buttons = $page->script(CAL2_PLUS_BUTTONS);
    foreach ($buttons as $button) {
        expect($button['width'])->toBeGreaterThanOrEqual(44, "{$where}: \"{$button['name']}\" selebar ≥ 44px")
            ->and($button['height'])->toBeGreaterThanOrEqual(44, "{$where}: \"{$button['name']}\" setinggi ≥ 44px")
            ->and($button['overlaps'])->toBeFalse("{$where}: \"{$button['name']}\" tidak menimpa kotak di dekatnya");
    }
    expect($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue("{$where}: tanpa geser mendatar");

    return count($buttons);
}

const CAL2_VIEWS = [[390, 844], [768, 1024], [1440, 900]];
const CAL2_URLS = ['/staff/dashboard', '/staff/dashboard?view=week'];

it('R4 putaran 2 P2-1, D-375, design/04-components/02-cards-alerts-badges.md §7, domains/08-assistant-calendar/ui-calendar-grid.md §3.5 [domains/08-assistant-calendar/tests.md §2]: penanda kotak menunggu utuh — badge/label tidak terpotong, tanpa pil kosong, ikon 16px, tidak menabrak nama; status di title', function () {
    [$assistant, , $branch, $session] = calFixture(['Budi Santoso' => AppointmentStatus::Registered]);
    $otherDoctor = calSecondDoctor($assistant, $branch, $session);
    $original = calAppointment(calSessionOf($otherDoctor), 'Rahmat Hidayat', AppointmentStatus::Registered, 1);
    calPending($session, 'Dewi Lestari Kusumawardhani', ['created_at' => now()->subMinutes(2)]);
    calPending($session, 'Rahmat Hidayat', [
        'patient_id' => $original->patient_id, 'rescheduled_from_appointment_id' => $original->id, 'created_at' => now()->subMinute(),
    ]);
    $inspect = <<<'JS'
        () => [...document.querySelectorAll('div[data-test^="calendar-pending-"]:has([data-test="card-name"])')].map((box) => {
            const shown = (el) => el.getClientRects().length > 0 && getComputedStyle(el).visibility !== 'hidden';
            const name = box.querySelector('[data-test="card-name"]').getBoundingClientRect();
            const markers = [...box.querySelectorAll('[data-slot="badge"], [data-test="pending-reschedule"], [data-test="pending-dot"]')].filter(shown);
            return {
                markers: markers.length,
                cut: markers.filter((el) => el.scrollWidth > el.clientWidth).length,
                // Pil kosong: pil tampak tanpa teks "Belum disetujui" yang benar-benar tergambar utuh (bukan sr-only 1px/terpotong).
                emptyPill: [...box.querySelectorAll('[data-slot="badge"]')].filter(shown).filter((el) => {
                    const text = [...el.querySelectorAll('span')].find((span) => span.textContent.trim() === 'Belum disetujui');
                    return text === undefined || text.getBoundingClientRect().width <= 1 || text.scrollWidth > text.clientWidth;
                }).length,
                smallIcon: [...box.querySelectorAll('svg')].filter(shown).filter((el) => Math.round(el.getBoundingClientRect().width) < 16).length,
                overlap: markers.filter((el) => el.getBoundingClientRect().left < name.right - 0.5).length,
                title: box.querySelector('button').title.includes('Belum disetujui'),
            };
        })
        JS;

    $page = null;
    foreach (CAL2_URLS as $url) {
        foreach (CAL2_VIEWS as [$width, $height]) {
            $page = calPage($width, $height, $url, $page);
            $boxes = $page->script($inspect);
            $where = "{$width} {$url}";

            expect($boxes)->toHaveCount(2, "{$where}: dua kotak menunggu tampil");
            foreach ($boxes as $box) {
                expect($box['markers'])->toBeGreaterThanOrEqual(1, "{$where}: minimal satu penanda utuh")
                    ->and($box['cut'])->toBe(0, "{$where}: penanda tidak terpotong (scrollWidth ≤ clientWidth)")
                    ->and($box['emptyPill'])->toBe(0, "{$where}: tanpa pil kosong/terpotong")
                    ->and($box['smallIcon'])->toBe(0, "{$where}: ikon tidak lebih kecil dari 16px")
                    ->and($box['overlap'])->toBe(0, "{$where}: penanda tidak menabrak nama")
                    ->and($box['title'])->toBeTrue("{$where}: status menunggu tetap berteks di title");
            }
        }
    }
});

it('R4 putaran 2 P2-2, D-375, domains/08-assistant-calendar/ui-calendar-grid.md §3.1 dan §3.4 [domains/08-assistant-calendar/tests.md §2]: nama setiap kotak ≥ NAME_MIN_PX (48px) di 390/768/1440, Hari dan Minggu; sesi yang tidak muat dilipat ke "+N" lalu "N pasien"', function () {
    [$assistant, $doctor, $branch, $session] = calFixture([
        'Siti Aminah' => AppointmentStatus::Registered, 'Budi Santoso' => AppointmentStatus::Waiting,
        'Dewi Lestari' => AppointmentStatus::InService, 'Rahmat Hidayat' => AppointmentStatus::Registered,
        'Uji Fiktif Bakiadi' => AppointmentStatus::Registered,
    ], 5, 30);
    $hour = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'capacity' => 5,
        'starts_at' => $session->ends_at, 'ends_at' => $session->ends_at->addMinutes(60),
    ]);
    calAppointment($hour, 'Uji Fiktif Dongoran', AppointmentStatus::Registered, 1);
    $short = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'capacity' => 5,
        'starts_at' => $hour->ends_at, 'ends_at' => $hour->ends_at->addMinutes(30),
    ]);
    calAppointment($short, 'Uji Fiktif Nasution', AppointmentStatus::Registered, 1);
    calAppointment($short, 'Uji Fiktif Siregar', AppointmentStatus::Registered, 2);
    calSecondDoctor($assistant, $branch, $session);
    $names = '() => [...document.querySelectorAll(\'[data-test^="calendar-card-"] [data-test="card-name"]\')].map((el) => [el.textContent, el.getBoundingClientRect().width])';
    // Setiap pendaftaran tetap terhitung: kotak tampil + angka di "+N"/"N pasien" = 8 pendaftaran dokter pertama.
    $counted = '() => [{{ids}}].reduce((sum, id) => { const band = document.querySelector(`[data-test="calendar-session-${id}"]`); const chip = document.querySelector(`[data-test="calendar-session-chip-${id}"]`)?.textContent ?? ""; const number = Number((chip.match(/\d+/) ?? ["0"])[0]); return sum + band.querySelectorAll(\'[data-test^="calendar-card-"]\').length + (/pasien|\+/.test(chip) ? number : 0); }, 0)';
    $counted = str_replace('{{ids}}', implode(',', [$session->id, $hour->id, $short->id]), $counted);

    $page = null;
    foreach (CAL2_URLS as $url) {
        foreach (CAL2_VIEWS as [$width, $height]) {
            $page = calPage($width, $height, $url, $page);
            $where = "{$width} {$url}";
            $shown = $page->script($names);

            // D-378 (a): sesi 60 menit 1 pasien + walk-in kini berkotak juga di Minggu ponsel (dulu ringkasan D-375, test ini
            // melewati 390 Minggu); kini setiap lebar dan tampilan wajib punya kotak tampil (lebih ketat).
            expect($shown)->not->toBeEmpty("{$where}: ada kotak tampil");
            foreach ($shown as [$name, $nameWidth]) {
                expect($nameWidth)->toBeGreaterThanOrEqual(48, "{$where}: nama \"{$name}\" ≥ 48px");
            }
            expect($page->script($counted))->toBe(8, "{$where}: kotak tampil + tombol teks = 8 pendaftaran");
            if ($width === 390) {
                // D-390: setiap "+N" yang tampil di ponsel (termasuk pita 30 menit, kontrol tunggal) ≥ 44×44px.
                $measured = cal2ExpectPlusButtonsTouchable($page, $where);
                if ($url === '/staff/dashboard') {
                    // Hari 390: pita 30 menit 5 pasien tetap berkotak + "+4" (kontrol tunggal), jadi ada yang terukur.
                    expect($measured)->toBeGreaterThanOrEqual(1, "{$where}: ada \"+N\" yang diukur");
                }
            }
        }
    }
});

/*
 * K4 putaran 4 — D-377 (keputusan orchestrator): urutan lipat lebar (a) "+N" ringkas, (c) teks status per kotak, (d) lipat
 * kotak, (e) ringkasan; perkiraan dari angka terukur. Diukur di browser nyata.
 */
it('D-377, domains/08-assistant-calendar/ui-calendar-grid.md §3.1 dan §3.4 [domains/08-assistant-calendar/tests.md §2]: Hari 768 — sesi 30 menit 5 pasien BERKOTAK (label kiri + kotak + "+4"); sesi panjang menampilkan teks status dengan nama ≥ 48px', function () {
    [$assistant, $doctor, $branch, $session] = calFixture([
        'Siti Aminah' => AppointmentStatus::Registered, 'Budi Santoso' => AppointmentStatus::Registered,
        'Dewi Lestari' => AppointmentStatus::Registered, 'Rahmat Hidayat' => AppointmentStatus::Registered,
        'Uji Fiktif Bakiadi' => AppointmentStatus::Registered,
    ], 5, 30);
    $long = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'capacity' => 5,
        'starts_at' => $session->ends_at, 'ends_at' => $session->ends_at->addMinutes(240),
    ]);
    calAppointment($long, 'Uji Fiktif Dongoran', AppointmentStatus::InService, 1);
    calAppointment($long, 'Uji Fiktif Nasution', AppointmentStatus::Waiting, 2);
    // Tiga dokter seperti data yang dinilai (K4r3-768-hari): kolom selebar minimum (±256–273px), kasus yang dulu terlipat.
    calSecondDoctor($assistant, $branch, $session);
    calSecondDoctor($assistant, $branch, $session);

    $page = calPage(768, 1024, '/staff/dashboard');
    expect($page->script('() => Math.round(document.querySelector(\'[data-test="calendar-session-'.$session->id.'"]\').getBoundingClientRect().width)'))
        ->toBeLessThanOrEqual(280, '768: kolom selebar minimum (tiga dokter)');
    $short = '[data-test="calendar-session-'.$session->id.'"]';

    expect($page->script('() => document.querySelectorAll(\''.$short.' [data-test^="calendar-card-"]\').length'))
        ->toBe(1, '768: sesi 30 menit tetap berkotak');
    $page->assertSeeIn("@calendar-session-chip-{$session->id}", '+4')
        ->assertSeeIn("@calendar-session-label-{$session->id}", '5/5');

    $statuses = $page->script('() => [...document.querySelectorAll(\'[data-test="calendar-session-'.$long->id.'"] [data-test^="calendar-card-"]\')].map((card) => { const text = card.querySelector(\'[data-test="card-status-text"]\'); return [text.textContent, text.getBoundingClientRect().width, card.querySelector(\'[data-test="card-name"]\').getBoundingClientRect().width]; })');

    expect($statuses)->toHaveCount(2);
    foreach ($statuses as [$status, $statusWidth, $nameWidth]) {
        expect($statusWidth)->toBeGreaterThan(20, "768: teks status \"{$status}\" tampak di sesi panjang")
            ->and($nameWidth)->toBeGreaterThanOrEqual(48, "768: nama tetap ≥ 48px dengan status \"{$status}\"");
    }
});

it('D-377, domains/08-assistant-calendar/ui-calendar-grid.md §3.2 [domains/08-assistant-calendar/tests.md §2]: bentuk ringkasan selalu menyebut jumlah "N pasien", juga bila sesi berisi pending', function () {
    [, $doctor, $branch, $session] = calFixture(['Siti Aminah' => AppointmentStatus::Registered], 5, 60);
    $short = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'capacity' => 5,
        'starts_at' => $session->ends_at, 'ends_at' => $session->ends_at->addMinutes(30),
    ]);
    calAppointment($short, 'Dewi Lestari', AppointmentStatus::Registered, 1);
    calPending($short, 'Rahmat Hidayat');

    $page = null;
    foreach (CAL2_VIEWS as [$width, $height]) {
        $page = calPage($width, $height, '/staff/dashboard?view=week', $page);

        $page->assertSeeIn("@calendar-session-chip-{$short->id}", '2 pasien')
            ->assertAttributeContains("@calendar-session-chip-{$short->id}", 'aria-label', '1 belum disetujui');
    }
});

it('D-316 (7), D-847, domains/08-assistant-calendar/ui.md §5 (memuat ulang), domains/09-notifications/ui.md §3.3: Setujui dari kalender membuka dialog Kirim WhatsApp; reload berkala dijeda selama dialog terbuka (fokus tetap di dialog), lalu Setujui menyimpan dan polling berjalan lagi', function () {
    [, , , $session, $appointments] = calFixture(['Budi Santoso' => AppointmentStatus::Registered]);
    $dewi = calPending($session, 'Dewi Lestari');

    $page = calPage()->assertSeeIn('@calendar-count', '1 janji temu');
    $page->hover(calCard($dewi))->click('button[aria-label="Setujui Dewi Lestari"]')
        ->assertScript(CAL_WHATSAPP_DIALOG_SETTLED)
        ->assertSeeIn('@whatsapp-send-dialog', 'Setujui pendaftaran Dewi Lestari?')
        ->assertSeeIn('@whatsapp-send-dialog', 'Pasien mendapat nomor antrean di sesi ini.')
        ->assertSeeIn('@whatsapp-send-dialog', 'Pesan WhatsApp ke pasien')
        ->assertScript('document.activeElement.dataset.test', 'whatsapp-send-back');
    $eka = calAppointment($session, 'Eka Putri', AppointmentStatus::Registered, 2);
    // Satu siklus polling penuh (alasan di test reload berkala di atas): dialog, fokus, dan data lama tetap.
    $page->wait(11);
    $page->assertPresent('@whatsapp-send-dialog')->assertSeeIn('@calendar-count', '1 janji temu')->assertMissing(calCard($eka))
        ->assertScript('document.activeElement.dataset.test', 'whatsapp-send-back');

    $page->click('@whatsapp-send-confirm')
        ->assertMissing('@whatsapp-send-dialog')
        ->assertPresent('[data-test="calendar-card-'.$dewi->id.'"] [data-test="card-number"]');
    expect($dewi->fresh()->status)->toBe(AppointmentStatus::Registered);
    $page->wait(11);
    $page->assertPresent(calCard($eka));
});
