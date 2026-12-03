<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;

/**
 * D-304 (keputusan user 30 Nov 2026): paginasi Data Table di BAWAH tabel dengan pola bawaan Data Table shadcn — kiri rentang
 * "1–10 dari N"; kanan "Halaman x dari y", empat tombol ikon `« ‹ › »`; tanpa bar info di atas tabel. D-331 (2 Des 2026):
 * "Baris per halaman" pindah ke baris atas tabel (dibuktikan `DataTableTopBarTest`); baris bawah tidak memuatnya lagi.
 * Ponsel (<768px): dua baris, « dan » hanya mulai 768px. Tombol 44px di ponsel dan 32px mulai 768px (D-297). Bentuk, teks, dan
 * kelas dibuktikan di Vitest (`data-table-pagination.test.tsx`); di sini hanya yang butuh peramban sungguhan (letak dan ukuran).
 */
const BOTTOM_BAR = '[data-test="patient-table-pagination"]';

/** Lebar uji (ponsel, tablet, desktop; design/02 §11). */
const BOTTOM_BAR_WIDTHS = [390, 768, 1440];

/** Dokter dengan 12 pasien di sesinya: halaman 1 berisi 10 baris, paginator selalu dua halaman. */
function bottomBarDoctorWithPatients(): User
{
    $doctor = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->doctor->id, 'branch_id' => $branch->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $doctor->doctor->id, 'branch_id' => $branch->id]);
    for ($i = 1; $i <= 12; $i++) {
        Appointment::factory()->create([
            'patient_id' => Patient::factory()->create(['name' => sprintf('Pasien %02d', $i)])->id,
            'appointment_session_id' => $session->id,
        ]);
    }
    test()->actingAs($doctor);

    return $doctor;
}

/**
 * Halaman `staff/patients` di `$width`. Pola K1 (08 §3 [D-111] butir 2): test yang memeriksa beberapa lebar memanggilnya dengan
 * `$page = null` pada lebar pertama (satu `visit`), lalu menyerahkan `$page` itu kembali pada lebar berikutnya (`resize` + `navigate`).
 */
function bottomBarPage(int $width, mixed $page = null): mixed
{
    $page = $page === null
        ? visit('/staff/patients')->resize($width, 900)->refresh()
        : $page->resize($width, 900)->navigate('/staff/patients');

    return $page->assertNoJavaScriptErrors()->assertPresent('@patient-table')->assertPresent(BOTTOM_BAR);
}

/** Letak (getBoundingClientRect) bingkai tabel, rentang, teks halaman, nav, dan tombol paginasi (tanpa "Baris per halaman", D-331). */
const BOTTOM_BAR_GEOMETRY = <<<'JS'
() => {
    const rect = (element) => {
        const box = element.getBoundingClientRect();

        return { top: box.top, bottom: box.bottom, left: box.left, right: box.right, width: box.width, height: box.height };
    };
    const bar = document.querySelector('[data-test="patient-table-pagination"]');
    const visible = (element) => element.offsetParent !== null && element.getBoundingClientRect().width > 0;

    return {
        frame: rect(document.querySelector('[data-slot="table-frame"]')),
        bar: rect(bar),
        range: rect(bar.querySelector('[data-slot="pagination-range"]')),
        combobox: bar.querySelectorAll('[role="combobox"]').length,
        page: rect(bar.querySelector('[data-slot="pagination-page"]')),
        nav: rect(bar.querySelector('nav')),
        buttons: [...bar.querySelectorAll('nav button')].map((button) => ({ label: button.getAttribute('aria-label'), visible: visible(button), ...rect(button) })),
        info: document.querySelectorAll('[data-test$="-info"]').length,
        pageScroll: document.documentElement.scrollWidth > window.innerWidth,
        pageText: bar.querySelector('[data-slot="pagination-page"]').textContent,
        rangeText: bar.querySelector('[data-slot="pagination-range"]').textContent,
    };
}
JS;

it('D-304, D-297, D-331: baris bawah di 390, 768, dan 1440px — rentang kiri dan "Halaman 1 dari 2" + nav kanan satu baris dengan empat tombol 32px « ‹ › » (768, 1440); dua baris dengan dua tombol 44px, « » tidak tampil (390); tanpa "Baris per halaman" dan tanpa bar info', function () {
    bottomBarDoctorWithPatients();

    $page = null;
    foreach (BOTTOM_BAR_WIDTHS as $width) {
        $page = bottomBarPage($width, $page);
        $geometry = $page->script(BOTTOM_BAR_GEOMETRY);
        $visibleButtons = array_values(array_filter($geometry['buttons'], fn (array $button): bool => $button['visible']));

        expect($geometry['rangeText'])->toBe('1–10 dari 12', "lebar {$width}: rentang")
            ->and($geometry['pageText'])->toBe('Halaman 1 dari 2', "lebar {$width}: halaman")
            ->and($geometry['info'])->toBe(0, "lebar {$width}: tidak ada [data-test\$=\"-info\"] lagi")
            ->and($geometry['combobox'])->toBe(0, "lebar {$width}: \"Baris per halaman\" tidak ada di baris bawah (D-331)")
            // Di bawah bingkai tabel.
            ->and($geometry['range']['top'])->toBeGreaterThan($geometry['frame']['bottom'] - 1, "lebar {$width}: rentang di bawah bingkai")
            ->and($geometry['pageScroll'])->toBeFalse("lebar {$width}: tanpa scroll horizontal");

        if ($width >= 768) {
            expect($geometry['nav']['top'])->toBeGreaterThan($geometry['frame']['bottom'] - 1, "lebar {$width}: nav di bawah bingkai")
                ->and(array_column($geometry['buttons'], 'label'))->toBe(['Ke halaman pertama', 'Ke halaman sebelumnya', 'Ke halaman berikutnya', 'Ke halaman terakhir'], "lebar {$width}: urutan tombol")
                ->and(array_column($geometry['buttons'], 'visible'))->toBe([true, true, true, true], "lebar {$width}: empat tombol tampil")
                ->and(abs($geometry['range']['top'] - $geometry['nav']['top']))->toBeLessThan(20.0, "satu baris di lebar {$width}");
            foreach ($geometry['buttons'] as $button) {
                expect(round($button['width']))->toBe(32.0, "{$button['label']} lebar {$width}")
                    ->and(round($button['height']))->toBe(32.0, "{$button['label']} lebar {$width}");
            }
        } else {
            // Baris 1: rentang; baris 2: halaman kiri dan tombol kanan, di bawah baris 1 (D-331: tanpa "Baris per halaman").
            expect(array_column($visibleButtons, 'label'))->toBe(['Ke halaman sebelumnya', 'Ke halaman berikutnya'], "lebar {$width}: hanya ‹ dan ›")
                ->and($geometry['nav']['top'])->toBeGreaterThan($geometry['range']['bottom'] - 1, "lebar {$width}: nav di baris kedua")
                ->and($geometry['page']['right'])->toBeLessThan($visibleButtons[0]['left'], "lebar {$width}: halaman di kiri tombol");
            foreach ($visibleButtons as $button) {
                expect(round($button['width']))->toBe(44.0, "{$button['label']} lebar {$width}")
                    ->and(round($button['height']))->toBe(44.0, "{$button['label']} lebar {$width}");
            }
        }

        if ($width === 1440) {
            expect($geometry['nav']['top'])->toBeGreaterThan($geometry['frame']['bottom'] - 1, 'lebar 1440: nav di bawah bingkai')
                // Rentang di kiri (rata dengan tepi kiri bingkai), nav di kanan (rata dengan tepi kanan bingkai).
                ->and(abs($geometry['range']['left'] - $geometry['frame']['left']))->toBeLessThan(2.0, 'lebar 1440: rentang rata kiri bingkai')
                ->and(abs($geometry['nav']['right'] - $geometry['frame']['right']))->toBeLessThan(2.0, 'lebar 1440: nav rata kanan bingkai')
                ->and($geometry['range']['right'])->toBeLessThan($geometry['page']['left'], 'lebar 1440: rentang di kiri halaman')
                // Urutan kanan: "Halaman x dari y" → tombol, sebaris dengan rentang.
                ->and($geometry['page']['right'])->toBeLessThan($geometry['buttons'][1]['left'], 'lebar 1440: halaman di kiri tombol');
        }
    }
});

it('D-304, D-331, design/07 §5: keyboard — dari kontrol terakhir tabel Tab mendarat di "Ke halaman berikutnya" (« ‹ nonaktif terlewati), lalu "Ke halaman terakhir"; cincin fokus terlihat', function () {
    bottomBarDoctorWithPatients();

    $page = bottomBarPage(1440);
    // Kontrol terakhir di tabel = tombol "Lihat" baris terakhir (fokus lewat JS hanya untuk titik awal, bukan tujuan).
    $page->script("() => { const links = document.querySelectorAll('[data-test=\"patient-table\"] [data-test^=\"view-patient-\"]'); links[links.length - 1].focus(); }");
    $page->assertScript('document.activeElement.dataset.test.startsWith("view-patient-")', true);
    $page->keys('[data-test="patient-table"] tbody tr:last-child [data-test^="view-patient-"]', ['Tab'])
        ->assertScript('document.activeElement.getAttribute("aria-label")', 'Ke halaman berikutnya')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys(BOTTOM_BAR.' button[aria-label="Ke halaman berikutnya"]', ['Tab'])
        ->assertScript('document.activeElement.getAttribute("aria-label")', 'Ke halaman terakhir')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('D-304: "Ke halaman berikutnya" pindah ke halaman 2; rentang dan "Halaman 2 dari 2" berubah, tombol berikutnya nonaktif', function () {
    bottomBarDoctorWithPatients();

    $page = bottomBarPage(1440);
    $page->click(BOTTOM_BAR.' button[aria-label="Ke halaman berikutnya"]')
        ->assertQueryStringHas('page', '2')
        ->assertSeeIn(BOTTOM_BAR.' [data-slot="pagination-range"]', '11–12 dari 12')
        ->assertSeeIn(BOTTOM_BAR.' [data-slot="pagination-page"]', 'Halaman 2 dari 2')
        ->assertAttribute(BOTTOM_BAR.' button[aria-label="Ke halaman berikutnya"]', 'disabled', '');
    expect($page->script('() => document.querySelectorAll(\'[data-test$="-info"]\').length'))->toBe(0);
});
