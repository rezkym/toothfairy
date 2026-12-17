<?php

use Carbon\CarbonImmutable;

/**
 * Pembantu bersama Browser test untuk `DateField` (design/04-components/01-buttons-forms.md §9, D-761). Bukan berkas test (tanpa
 * akhiran `Test.php`); dimuat `require_once` oleh tiap berkas yang memilih tanggal di formulir. Tanggal tidak diketik: pembantu
 * membuka kalender dari tombol isian, berpindah bulan, lalu mengklik harinya, seperti petugas. Isian jam (`TimeInput`) tetap
 * diisi dengan `fill`.
 */
const DATE_FIELD_POPOVER = '[data-slot="popover-content"]';

/** Kalender sudah terbuka, tampil penuh (animasi selesai), dan fokus ada di sebuah hari. */
const DATE_FIELD_POPOVER_READY = '() => { const popover = document.querySelector(\'[data-slot="popover-content"]\'); return popover !== null && popover.getAttribute("data-state") === "open" && popover.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running") && document.activeElement !== null && document.activeElement.closest("td[data-day]") !== null; }';

/** Kalender sudah tertutup seluruhnya. */
const DATE_FIELD_POPOVER_CLOSED = '() => document.querySelector(\'[data-slot="popover-content"]\') === null';

/** Hari yang sedang difokus kalender, `Y-m-d`. */
const DATE_FIELD_FOCUSED_DAY = '() => document.activeElement.closest("td[data-day]").getAttribute("data-day")';

/**
 * Memilih `$date` (`Y-m-d`) lewat kalender isian tanggal. `$button` adalah selektor tombol isian (id tombol = kunci galat, mis. `#date`).
 * Dropdown "Pilih tahun" dan "Pilih bulan" (tanggal lahir) dipakai bila ada; selain itu bulan dicapai dengan keyboard kalender
 * (Shift+PageDown/PageUp = tahun, PageDown/PageUp = bulan). Hari di luar `min`/`max` nonaktif, jadi mengkliknya gagal; itu disengaja
 * agar test batas tidak lolos diam-diam.
 */
function pickDate(mixed $page, string $button, string $date): mixed
{
    $page->click($button)->assertScript(DATE_FIELD_POPOVER_READY, true);

    [$targetYear, $targetMonth] = array_map('intval', explode('-', $date));

    if ($page->script('() => document.querySelector(\'[data-slot="popover-content"] select[aria-label="Pilih tahun"]\') !== null')) {
        $page->select(DATE_FIELD_POPOVER.' select[aria-label="Pilih tahun"]', (string) $targetYear)
            ->select(DATE_FIELD_POPOVER.' select[aria-label="Pilih bulan"]', (string) ($targetMonth - 1));
    } else {
        $focused = (string) $page->script(DATE_FIELD_FOCUSED_DAY);
        [$currentYear, $currentMonth] = array_map('intval', explode('-', $focused));
        $focusedDay = DATE_FIELD_POPOVER.' [data-slot="calendar"] button[tabindex="0"]';

        foreach ([
            [$targetYear - $currentYear, 'Shift+PageDown', 'Shift+PageUp'],
            [$targetMonth - $currentMonth, 'PageDown', 'PageUp'],
        ] as [$steps, $forward, $backward]) {
            for ($i = 0; $i < abs($steps); $i++) {
                $page->keys($focusedDay, $steps > 0 ? $forward : $backward);
            }
        }
    }

    return $page->click(DATE_FIELD_POPOVER.' td[data-day="'.$date.'"]:not([data-outside]) button')
        ->assertScript(DATE_FIELD_POPOVER_CLOSED, true);
}

/**
 * Mengganti `Date` di halaman: `new Date()` tanpa argumen dan `Date.now()` mengembalikan `$instant`, argumen lain tetap. Dipanggil
 * sesudah `refresh()` dan sebelum sheet dibuka (`DateField` membaca "hari ini" saat dirender). Jam server dibekukan terpisah lewat
 * `travelTo()`; keduanya harus tanggal yang sama supaya batas `min` dan `max` dari server sejalan dengan "hari ini" di peramban.
 */
const DATE_FIELD_FREEZE_BROWSER_DATE = <<<'JS'
(instant) => {
    const fixed = new Date(instant).getTime();
    const Real = Date;
    window.Date = class extends Real {
        constructor(...args) {
            if (args.length === 0) {
                super(fixed);
            } else {
                super(...args);
            }
        }

        static now() {
            return fixed;
        }
    };
}
JS;

function freezeBrowserDate(mixed $page, CarbonImmutable $instant): void
{
    $page->script('('.DATE_FIELD_FREEZE_BROWSER_DATE.')('.json_encode($instant->toIso8601String()).')');
}
