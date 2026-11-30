<?php

use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\User;
use Spatie\Permission\Models\Role;

/**
 * Menu "Ekspor" di `staff/reports/index` (REPORT-06, REPORT-10, TC-35 bagian tampilan; design/06 §4, design/07 §2,
 * kontrak 03 §10 [D-211], keputusan D-212): pemicu utama "Ekspor" di kanan header, tiga tautan unduh dengan kata baku,
 * `href` = filter terpakai + `format` (mengikuti filter yang berubah), hanya untuk pemegang `reports.export`, keyboard
 * D-114, K1 390/768/1440 (08 §3, D-111). Berkas unduhan TIDAK diuji di sini: isi, header, dan log sudah dibuktikan
 * `tests/Feature/Reports/ReportExportTest.php`; di Browser cukup `href`. Angka/tabel/filter halaman = `StaffReportsIndexTest`.
 * Rentang manual 2036 agar tidak bergantung tanggal hari ini.
 */
const EXPORT_FROM = '2036-11-10';
const EXPORT_TO = '2036-11-16';
const EXPORT_PAGE_URL = '/staff/reports?date_from='.EXPORT_FROM.'&date_to='.EXPORT_TO;
const EXPORT_TRIGGER = '[data-test="report-export"]';
const EXPORT_MENU = '[role="menu"]';
const EXPORT_ITEMS = ['pdf' => 'Ekspor PDF', 'xlsx' => 'Ekspor Excel (XLSX)', 'csv' => 'Ekspor CSV'];

/** Dokter berpraktik di dua cabang (agar filter Cabang punya pilihan); login sebagai dokter itu. */
function exportReportDoctor(): array
{
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $owner->doctor->update(['display_name' => 'drg. Rina Wijaya']);
    $cempaka = DoctorBranch::factory()->create([
        'doctor_id' => $owner->doctor->id,
        'branch_id' => Branch::factory()->create(['name' => 'Cabang Cempaka', 'timezone' => 'Asia/Jakarta'])->id,
    ]);
    $melati = DoctorBranch::factory()->create([
        'doctor_id' => $owner->doctor->id,
        'branch_id' => Branch::factory()->create(['name' => 'Cabang Melati', 'timezone' => 'Asia/Jakarta'])->id,
    ]);
    test()->actingAs($owner);

    return [$owner, $cempaka, $melati];
}

function exportPage(string $url = EXPORT_PAGE_URL, int $width = 1440, int $height = 900): mixed
{
    return visit($url)->resize($width, $height)->refresh()->assertNoJavaScriptErrors();
}

/** `path?query` tiap tautan menu terbuka, query diurutkan menurut nama agar tidak bergantung urutan penyusunan, dipisah `|`. */
function exportHrefsScript(): string
{
    return <<<'JS'
        () => [...document.querySelectorAll('[role="menu"] a')].map((link) => {
            const url = new URL(link.href);
            return url.pathname + '?' + [...url.searchParams].sort(([a], [b]) => (a < b ? -1 : 1)).map((pair) => pair.join('=')).join('&');
        }).join('|')
        JS;
}

/** Harapan `exportHrefsScript` untuk filter terpakai `$query` (tiga format urut PDF, XLSX, CSV). */
function exportHrefs(array $query): string
{
    return implode('|', array_map(function (string $format) use ($query) {
        $params = [...$query, 'format' => $format];
        ksort($params);

        return '/staff/reports/export?'.http_build_query($params);
    }, array_keys(EXPORT_ITEMS)));
}

/** Buka menu, tunggu `href` sama dengan harapan (diulang otomatis sampai kunjungan Inertia selesai), lalu tutup dengan Esc. */
function assertExportHrefs(mixed $page, array $query): void
{
    $page->click(EXPORT_TRIGGER)->assertScript(exportHrefsScript(), exportHrefs($query));
    $page->keys('html > body', ['Escape'])->assertMissing(EXPORT_MENU);
}

/** Jeda 0,3 dtk agar Select siap dibuka setelah kunjungan Inertia (pola StaffReportsIndexTest, SessionManagementFlowTest). */
function pickExportOption(mixed $page, string $field, string $label): mixed
{
    return $page->wait(0.3)->click("#{$field}")->click('[role="option"]:has-text("'.$label.'")');
}

it('REPORT-06, design/07 §2, D-211, D-212, D-295: pemegang reports.export melihat satu tombol utama "Ekspor"; menu berisi tiga tautan unduh berteks baku dengan href = filter terpakai + format', function () {
    [, , $melati] = exportReportDoctor();
    $page = exportPage()
        ->assertSeeIn(EXPORT_TRIGGER, 'Ekspor')
        ->assertAttribute(EXPORT_TRIGGER, 'aria-haspopup', 'menu')
        ->assertAttribute(EXPORT_TRIGGER, 'aria-expanded', 'false')
        ->assertScript('() => document.querySelectorAll(\'main button.bg-primary-gradient\').length', 1)
        ->assertScript('() => document.querySelector(\'main button.bg-primary-gradient\').dataset.test', 'report-export')
        ->assertScript('() => document.querySelectorAll("main h1").length', 1);

    // Teks persis design/07 §2, tautan biasa dengan atribut download (bukan visit Inertia), tanpa teks "Download".
    $page->click(EXPORT_TRIGGER)->assertAttribute(EXPORT_TRIGGER, 'aria-expanded', 'true');
    expect($page->script('() => [...document.querySelectorAll(\'[role="menu"] [role="menuitem"]\')].map((item) => item.textContent.trim())'))
        ->toBe(array_values(EXPORT_ITEMS))
        ->and($page->script('() => [...document.querySelectorAll(\'[role="menu"] a\')].map((link) => link.dataset.test + ":" + link.hasAttribute("download"))'))
        ->toBe(['report-export-pdf:true', 'report-export-xlsx:true', 'report-export-csv:true']);
    $page->keys('html > body', ['Escape'])->assertMissing(EXPORT_MENU);

    // Rentang manual: date_from + date_to + format, tanpa period.
    $base = ['date_from' => EXPORT_FROM, 'date_to' => EXPORT_TO];
    assertExportHrefs($page, $base);

    // href mengikuti filter yang diubah (cabang, status), tanggal akhir, dan Periode "Hari" (period saja).
    pickExportOption($page, 'report-branch', 'Cabang Melati')->assertQueryStringHas('branch_id', (string) $melati->branch_id);
    assertExportHrefs($page, [...$base, 'branch_id' => $melati->branch_id]);

    pickExportOption($page, 'report-status', 'Dibatalkan')->assertQueryStringHas('status', 'cancelled');
    assertExportHrefs($page, [...$base, 'branch_id' => $melati->branch_id, 'status' => 'cancelled']);

    // D-295: rentang dipilih lewat satu tombol popover kalender (dua tanggal), bukan isian "Tanggal akhir".
    $page->click('#report-date')
        ->click('[data-test="report-filter-date-popover"] td[data-day="'.EXPORT_FROM.'"] button')
        ->click('[data-test="report-filter-date-popover"] td[data-day="2036-11-12"] button')
        ->assertQueryStringHas('date_to', '2036-11-12');
    assertExportHrefs($page, ['date_from' => EXPORT_FROM, 'date_to' => '2036-11-12', 'branch_id' => $melati->branch_id, 'status' => 'cancelled']);

    $page->click('[data-test="report-period"] button:has-text("Hari")')->assertQueryStringHas('period', 'day');
    assertExportHrefs($page, ['period' => 'day', 'branch_id' => $melati->branch_id, 'status' => 'cancelled']);

    pickExportOption($page, 'report-status', 'Semua status')->assertQueryStringMissing('status');
    assertExportHrefs($page, ['period' => 'day', 'branch_id' => $melati->branch_id]);
    $page->assertNoJavaScriptErrors();
});

it('REPORT-10, D-211, D-212: tanpa izin reports.export (tetap punya reports.view) halaman terbuka tetapi menu Ekspor tidak ada', function () {
    exportReportDoctor();
    Role::findByName('doctor')->revokePermissionTo('reports.export');

    exportPage()
        ->assertScript('() => document.querySelector("main h1").textContent', 'Laporan')
        ->assertPresent('#report-period-label')
        ->assertMissing(EXPORT_TRIGGER)
        ->assertDontSee('Ekspor')
        ->assertScript('() => document.querySelectorAll(\'main button.bg-primary-gradient\').length', 0);
});

it('D-114, design/07 §5, D-212: keyboard saja — Tab ke "Ekspor" dengan cincin fokus, Enter/Space membuka, panah memindah item, Esc menutup dan fokus kembali ke pemicu', function () {
    exportReportDoctor();
    $page = exportPage('/staff/reports');

    for ($presses = 0; $presses < 60; $presses++) {
        $page->keys('html > body', ['Tab']);
        if ($page->script('() => document.activeElement.dataset.test === "report-export"')) {
            break;
        }
    }

    $page->assertScript('() => document.activeElement.dataset.test', 'report-export')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    // Enter membuka dan memfokuskan item pertama (pola menu WAI-ARIA); panah bawah/atas memindah fokus antar tiga item.
    $page->keys('html > body', ['Enter'])->assertPresent(EXPORT_MENU)
        ->assertAttribute(EXPORT_TRIGGER, 'aria-expanded', 'true')
        ->assertScript('() => document.activeElement.textContent.trim()', 'Ekspor PDF');
    $page->keys('html > body', ['ArrowDown'])->assertScript('() => document.activeElement.textContent.trim()', 'Ekspor Excel (XLSX)');
    $page->keys('html > body', ['ArrowDown'])->assertScript('() => document.activeElement.textContent.trim()', 'Ekspor CSV');
    $page->keys('html > body', ['ArrowUp'])->assertScript('() => document.activeElement.textContent.trim()', 'Ekspor Excel (XLSX)');

    // Esc menutup; fokus kembali ke pemicu dengan cincin; Space membuka lagi.
    $page->keys('html > body', ['Escape'])->assertMissing(EXPORT_MENU)
        ->assertScript('() => document.activeElement.dataset.test', 'report-export')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('html > body', ['Space'])->assertPresent(EXPORT_MENU);
    $page->keys('html > body', ['Escape'])->assertMissing(EXPORT_MENU);
});

it('design/03 §5, design/04 §1, design/06 §4, K1, D-212: 390/768/1440 tanpa scroll horizontal; tombol utama kanan sebaris h1 di 1440, kanan di 768, penuh lebar ≥44px di 390; menu tetap di dalam layar', function () {
    exportReportDoctor();
    $page = visit(EXPORT_PAGE_URL);

    foreach ([390 => 844, 768 => 1024, 1440 => 900] as $width => $height) {
        $page->resize($width, $height)->refresh()->assertNoJavaScriptErrors();
        $page->click(EXPORT_TRIGGER)->assertPresent(EXPORT_MENU);

        $box = $page->script(<<<'JS'
            async () => {
                await document.fonts.ready;
                // Animasi buka menu (zoom-in-95) selesai dulu: ukuran diukur penuh, bukan terskala.
                await Promise.all(document.getAnimations().map((animation) => animation.finished.catch(() => null)));
                const rect = (element) => element.getBoundingClientRect();
                const button = document.querySelector('[data-test="report-export"]');
                const row = rect(button.parentElement);
                const heading = document.querySelector('main h1');
                const menu = rect(document.querySelector('[role="menu"]'));
                const items = [...document.querySelectorAll('[role="menu"] [role="menuitem"]')].map(rect);
                const b = rect(button);
                const h = heading.offsetParent !== null ? rect(heading) : null;
                return {
                    overflow: document.documentElement.scrollWidth > window.innerWidth,
                    visibleH1: [...document.querySelectorAll('h1')].filter((item) => item.offsetParent !== null).length,
                    buttonInside: b.left >= 0 && b.right <= window.innerWidth && b.width > 0,
                    height: Math.round(b.height),
                    fullWidth: Math.abs(b.width - row.width) <= 1,
                    rightAligned: Math.abs(b.right - row.right) <= 1,
                    sameRowAsH1: h === null ? null : Math.abs((b.top + b.height / 2) - (h.top + h.height / 2)) <= 4 && b.left > h.right,
                    menuInside: menu.left >= 0 && menu.right <= window.innerWidth && menu.top >= 0 && menu.bottom <= window.innerHeight,
                    minItemHeight: Math.round(Math.min(...items.map((item) => item.height))),
                    primaryCount: document.querySelectorAll('main button.bg-primary-gradient').length,
                };
            }
            JS);

        expect($box['overflow'])->toBeFalse("lebar {$width}: scroll horizontal")
            ->and($box['visibleH1'])->toBe(1, "lebar {$width}: h1")
            ->and($box['buttonInside'])->toBeTrue("lebar {$width}: tombol Ekspor keluar layar")
            ->and($box['primaryCount'])->toBe(1, "lebar {$width}: tombol utama harus satu")
            ->and($box['menuInside'])->toBeTrue("lebar {$width}: menu keluar layar")
            ->and($box['minItemHeight'])->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}: tinggi item menu");

        if ($width === 390) {
            expect($box['height'])->toBeGreaterThanOrEqual(44, "lebar {$width}: tinggi tombol")
                ->and($box['fullWidth'])->toBeTrue("lebar {$width}: tombol tidak selebar baris");
        } else {
            expect($box['height'])->toBe(40, "lebar {$width}: tinggi tombol")
                ->and($box['rightAligned'])->toBeTrue("lebar {$width}: tombol tidak rata kanan")
                ->and($box['fullWidth'])->toBeFalse("lebar {$width}: tombol melebar penuh");
        }

        if ($width === 1440) {
            expect($box['sameRowAsH1'])->toBeTrue("lebar {$width}: tombol tidak sebaris di kanan h1");
        }

        $page->keys('html > body', ['Escape'])->assertMissing(EXPORT_MENU);
    }
});
