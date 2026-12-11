<?php

use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\SystemSetting;
use App\Models\User;

/**
 * D-334 (laporan user 2 Des 2026): form di sheet bisa digeser ke samping karena nilai Select terlalu panjang (mis. "drg. Demo
 * Fiktif Ani Hastuti M.Kom. · Cabang Utama"). Pola baru: "tanpa gulir samping" di sheet harus memeriksa WADAH GULIR SHEET (bukan
 * hanya `document.documentElement.scrollWidth`, yang tetap lolos saat gulir terjadi di dalam wadah). Asersi: wadah isi sheet
 * `scrollWidth <= clientWidth`; trigger tidak melewati tepi kanan sheet; elemen nilai dipotong "…"; daftar pilihan tidak melewati
 * layar dan item panjang tampil utuh (membungkus). Fixture memakai nama ±60 karakter. Fixture mandiri (file test lain tidak dimuat
 * pada proses paralel).
 */
/** Lebar uji (ponsel, tablet, desktop; design/02-design-tokens.md §11). */
const LONG_SELECT_WIDTHS = [390, 768, 1440];

const LONG_DOCTOR = 'drg. Demo Fiktif Ani Hastuti Wulandari Setiawan M.Kom. Sp.KG';
const LONG_BRANCH = 'Cabang Utama Kota Makassar Sulawesi Selatan Indonesia Timur Raya';
const LONG_ASSISTANT = 'Asisten Demo Fiktif Budi Santoso Pratama Wijayakusuma Putra Jaya';

/** Letak wadah gulir sheet, trigger, dan elemen nilainya (nilai sudah terisi). Dipanggil lewat pembungkus dengan selector trigger (`script()` hanya menerima satu string). */
const LONG_SELECT_PROBE = <<<'JS'
(selector) => {
    const trigger = document.querySelector(selector);
    const sheet = trigger.closest('[role="dialog"]');
    let scroller = trigger.parentElement;
    while (scroller !== null && scroller !== sheet && !['auto', 'scroll'].includes(getComputedStyle(scroller).overflowY)) {
        scroller = scroller.parentElement;
    }
    const value = trigger.querySelector('[data-slot="select-value"]');
    const box = (element) => { const rect = element.getBoundingClientRect(); return { left: rect.left, right: rect.right, width: rect.width }; };

    return {
        scrollerFound: scroller !== null && scroller !== sheet,
        scrollerScroll: scroller.scrollWidth, scrollerClient: scroller.clientWidth,
        trigger: box(trigger), sheet: box(sheet), triggerScroll: trigger.scrollWidth, triggerClient: trigger.clientWidth,
        valueText: value.textContent, valueOverflow: getComputedStyle(value).textOverflow,
        valueScroll: value.scrollWidth, valueClient: value.clientWidth,
        ariaText: trigger.textContent, innerWidth: window.innerWidth,
        documentScrolls: document.documentElement.scrollWidth > window.innerWidth,
    };
}
JS;

/** Daftar pilihan terbuka: letak dalam layar dan apakah tiap item tampil utuh (teks membungkus, tidak terpotong). */
const LONG_SELECT_LIST_PROBE = <<<'JS'
() => {
    const content = document.querySelector('[data-slot="select-content"]');
    const rect = content.getBoundingClientRect();
    const items = [...content.querySelectorAll('[role="option"]')].map((item) => {
        return { height: item.getBoundingClientRect().height, scroll: item.scrollWidth, client: item.clientWidth, text: item.textContent };
    });

    return {
        left: rect.left, right: rect.right, innerWidth: window.innerWidth, contentScroll: content.scrollWidth, contentClient: content.clientWidth,
        items, documentScrolls: document.documentElement.scrollWidth > window.innerWidth,
    };
}
JS;

/**
 * Sheet sudah diam: `[role="dialog"]` ada dan animasi bukanya (beserta turunannya) tidak berjalan lagi. Penantian berkondisi
 * (06-testing-pola-browser.md §Penantian: tanpa jeda tetap [D-111]) pengganti jeda tetap: Select baru dibuka sesudah sheet selesai bergeser. Pola `CAL_DIALOG_SETTLED`
 * (`AssistantCalendarHelpers.php`), tetapi berkas ini mandiri (file test lain tidak dimuat pada proses paralel).
 */
const LONG_SELECT_SHEET_SETTLED = '() => { const dialog = document.querySelector(\'[role="dialog"]\'); return dialog !== null && dialog.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running"); }';

/** @return array<string, array{0: string, 1: string, 2: string, 3: array<string, string>, 4: Closure}> */
function longSelectCases(): array
{
    return [
        'Minta izin edit (asisten)' => ['/staff/delegations', 'request-delegation-button', 'doctor_option', ['#doctor_option' => LONG_DOCTOR], function (): void {
            $owner = User::factory()->doctor()->withCurrentConsent()->create();
            $owner->doctor->update(['display_name' => LONG_DOCTOR]);
            $branch = Branch::factory()->create(['name' => LONG_BRANCH, 'timezone' => 'Asia/Makassar']);
            DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
            test()->actingAs(User::factory()->assistantOf($owner->doctor, $branch)->withCurrentConsent()->create(['name' => 'Sari Asisten']));
        }],
        'Beri delegasi (dokter)' => ['/staff/delegations', 'grant-delegation-button', 'assistant_option', ['#assistant_option' => LONG_ASSISTANT], function (): void {
            $owner = User::factory()->doctor()->withCurrentConsent()->create();
            $branch = Branch::factory()->create(['name' => LONG_BRANCH, 'timezone' => 'Asia/Makassar']);
            DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
            User::factory()->assistantOf($owner->doctor, $branch)->withCurrentConsent()->create(['name' => LONG_ASSISTANT]);
            test()->actingAs($owner);
        }],
        'Tambah jadwal (dokter, cabang)' => ['/staff/schedules', 'add-schedule-button', 'doctor_id', ['#doctor_id' => LONG_DOCTOR, '#branch_id' => LONG_BRANCH], function (): void {
            SystemSetting::factory()->create(['key' => 'default_session_capacity', 'value' => 9]);
            $owner = User::factory()->doctor()->withCurrentConsent()->create();
            $owner->doctor->update(['display_name' => LONG_DOCTOR]);
            $branch = Branch::factory()->create(['name' => LONG_BRANCH, 'timezone' => 'Asia/Jakarta']);
            DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
            test()->actingAs($owner);
        }],
        'Buat sesi manual (dokter, cabang)' => ['/staff/sessions', 'add-session-button', 'doctor_id', ['#doctor_id' => LONG_DOCTOR, '#branch_id' => LONG_BRANCH], function (): void {
            SystemSetting::factory()->create(['key' => 'default_session_capacity', 'value' => 9]);
            $owner = User::factory()->doctor()->withCurrentConsent()->create();
            $owner->doctor->update(['display_name' => LONG_DOCTOR]);
            $branch = Branch::factory()->create(['name' => LONG_BRANCH, 'timezone' => 'Asia/Jakarta']);
            DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
            test()->actingAs($owner);
        }],
    ];
}

it('D-334, D-385: nilai Select panjang di sheet dipotong "…", wadah gulir sheet tidak bergulir ke samping, trigger tidak melewati sheet, daftar pilihan di dalam layar dan item panjang tampil utuh (390, 768, 1440)', function (string $case) {
    [$url, $button, , $triggers, $setup] = longSelectCases()[$case];
    $setup();

    // Pola K1 (06-testing-pola-browser.md §Pola K1: satu kunjungan, tiga lebar [D-111]): halaman dan fixture dibuat sekali; tiap lebar `resize` + `refresh` (sheet tertutup lagi),
    // lalu sheet dibuka dan seluruh probe dijalankan. Isian sheet tidak dikirim, jadi tidak ada data yang berubah.
    $page = visit($url);
    foreach (LONG_SELECT_WIDTHS as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $page->click("@{$button}")->assertPresent('[role="dialog"]')->assertScript(LONG_SELECT_SHEET_SETTLED);

        foreach ($triggers as $selector => $fullName) {
            // Pilih opsi pertama (bila belum terisi) supaya nilai panjang tampil di trigger.
            $page->click($selector)->assertPresent('[data-slot="select-content"]');
            $list = $page->script('('.LONG_SELECT_LIST_PROBE.')()');

            expect($list['left'])->toBeGreaterThanOrEqual(-0.5, "{$case}: daftar tidak melewati tepi kiri layar di {$width}px")
                ->and($list['right'])->toBeLessThanOrEqual($list['innerWidth'] + 0.5, "{$case}: daftar tidak melewati tepi kanan layar di {$width}px")
                ->and($list['contentScroll'])->toBeLessThanOrEqual($list['contentClient'] + 1, "{$case}: daftar tanpa gulir samping di {$width}px")
                ->and($list['documentScrolls'])->toBeFalse("{$case}: dokumen tanpa gulir samping (daftar terbuka) di {$width}px");
            foreach ($list['items'] as $item) {
                // Teks lengkap tetap terbaca: item membungkus (tidak terpotong), jadi isinya muat di lebarnya.
                expect($item['scroll'])->toBeLessThanOrEqual($item['client'] + 1, "{$case}: item daftar utuh di {$width}px: {$item['text']}");
            }
            $page->click('[data-slot="select-content"] [role="option"]')->assertMissing('[data-slot="select-content"]');

            $g = $page->script('('.LONG_SELECT_PROBE.')('.json_encode($selector).')');

            expect($g['scrollerFound'])->toBeTrue("{$case}: wadah gulir isi sheet ditemukan di {$width}px")
                // Wadah gulir sheet tidak bergulir ke samping (bukan hanya dokumen).
                ->and($g['scrollerScroll'])->toBeLessThanOrEqual($g['scrollerClient'], "{$case}: wadah isi sheet tanpa gulir samping di {$width}px")
                ->and($g['trigger']['right'])->toBeLessThanOrEqual($g['sheet']['right'] + 0.5, "{$case}: trigger tidak melewati tepi kanan sheet di {$width}px")
                ->and($g['trigger']['left'])->toBeGreaterThanOrEqual($g['sheet']['left'] - 0.5, "{$case}: trigger tidak melewati tepi kiri sheet di {$width}px")
                // Nilai dipotong dengan "…" (bukan meluap) dan teks lengkap tetap ada di DOM/nama aksesibel.
                ->and($g['valueOverflow'])->toBe('ellipsis', "{$case}: nilai dipotong dengan elipsis di {$width}px")
                ->and($g['valueScroll'])->toBeGreaterThan($g['valueClient'], "{$case}: nilai terpotong (teks lebih lebar dari kotaknya) di {$width}px")
                // Nama aksesibel trigger memuat teks lengkap (dipotong hanya secara visual).
                // (`toContain` menerima banyak jarum, bukan pesan; pesan memuat lebar dan teks sebenarnya.)
                ->and(str_contains($g['ariaText'], $fullName))->toBeTrue("{$case}: nama aksesibel memuat \"{$fullName}\" di {$width}px, tetapi isinya: {$g['ariaText']}")
                ->and($g['documentScrolls'])->toBeFalse("{$case}: dokumen tanpa gulir samping di {$width}px");
        }
        $page->assertNoConsoleLogs();
    }
})->with(array_keys(longSelectCases()));
