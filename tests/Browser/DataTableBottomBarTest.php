<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;

/**
 * D-304 (keputusan user 30 Nov 2026): paginasi Data Table di BAWAH tabel dengan pola bawaan Data Table shadcn — kiri rentang
 * "1–10 dari N"; kanan "Baris per halaman", "Halaman x dari y", empat tombol ikon `« ‹ › »`; tanpa bar info di atas tabel.
 * Ponsel (<768px): dua baris, « dan » hanya mulai 768px. Tombol 44px di ponsel dan 32px mulai 768px (D-297). Bentuk, teks, dan
 * kelas dibuktikan di Vitest (`data-table-pagination.test.tsx`); di sini hanya yang butuh peramban sungguhan (letak dan ukuran).
 */
const BOTTOM_BAR = '[data-test="patient-table-pagination"]';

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

function bottomBarPage(int $width): mixed
{
    return visit('/staff/patients')->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent('@patient-table')->assertPresent(BOTTOM_BAR);
}

/** Letak (getBoundingClientRect) bingkai tabel, rentang, pemilih "Baris per halaman", teks halaman, nav, dan tombol paginasi. */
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
        rowsPerPage: rect(bar.querySelector('[role="combobox"]')),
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

it('D-304: 1440px — rentang di kiri, "Baris per halaman", "Halaman 1 dari 2", dan nav di kanan; semuanya satu baris di bawah bingkai tabel; tanpa bar info', function () {
    bottomBarDoctorWithPatients();

    $page = bottomBarPage(1440);
    $geometry = $page->script(BOTTOM_BAR_GEOMETRY);

    expect($geometry['rangeText'])->toBe('1–10 dari 12')
        ->and($geometry['pageText'])->toBe('Halaman 1 dari 2')
        ->and($geometry['info'])->toBe(0, 'tidak ada [data-test$="-info"] lagi')
        // Di bawah bingkai tabel.
        ->and($geometry['range']['top'])->toBeGreaterThan($geometry['frame']['bottom'] - 1)
        ->and($geometry['nav']['top'])->toBeGreaterThan($geometry['frame']['bottom'] - 1)
        // Rentang di kiri (rata dengan tepi kiri bingkai), nav di kanan (rata dengan tepi kanan bingkai).
        ->and(abs($geometry['range']['left'] - $geometry['frame']['left']))->toBeLessThan(2.0)
        ->and(abs($geometry['nav']['right'] - $geometry['frame']['right']))->toBeLessThan(2.0)
        ->and($geometry['range']['right'])->toBeLessThan($geometry['rowsPerPage']['left'])
        // Urutan kanan: "Baris per halaman" → "Halaman x dari y" → tombol, semuanya sebaris dengan rentang.
        ->and($geometry['rowsPerPage']['right'])->toBeLessThan($geometry['page']['left'])
        ->and($geometry['page']['right'])->toBeLessThan($geometry['buttons'][1]['left'])
        ->and(abs($geometry['range']['top'] - $geometry['nav']['top']))->toBeLessThan(20.0)
        ->and(abs($geometry['rowsPerPage']['top'] - $geometry['nav']['top']))->toBeLessThan(20.0)
        ->and($geometry['pageScroll'])->toBeFalse();
});

it('D-304, D-297: 1440px dan 768px — empat tombol 32px berurutan « ‹ › »; 768px tetap satu baris; ‹ › nonaktif sesuai halaman', function (int $width) {
    bottomBarDoctorWithPatients();

    $geometry = bottomBarPage($width)->script(BOTTOM_BAR_GEOMETRY);

    expect(array_column($geometry['buttons'], 'label'))->toBe(['Ke halaman pertama', 'Ke halaman sebelumnya', 'Ke halaman berikutnya', 'Ke halaman terakhir'])
        ->and(array_column($geometry['buttons'], 'visible'))->toBe([true, true, true, true]);
    foreach ($geometry['buttons'] as $button) {
        expect(round($button['width']))->toBe(32.0, "{$button['label']} lebar {$width}")
            ->and(round($button['height']))->toBe(32.0, "{$button['label']} lebar {$width}");
    }
    expect(abs($geometry['range']['top'] - $geometry['nav']['top']))->toBeLessThan(20.0, "satu baris di lebar {$width}")
        ->and($geometry['pageScroll'])->toBeFalse("lebar {$width}");
})->with([768, 1440]);

it('D-304: 390px — dua baris ("1–10 dari 12 … Baris per halaman" lalu "Halaman 1 dari 2 … ‹ ›"), tombol 44px, « dan » tidak tampil, tanpa scroll horizontal', function () {
    bottomBarDoctorWithPatients();

    $geometry = bottomBarPage(390)->script(BOTTOM_BAR_GEOMETRY);
    $visibleButtons = array_values(array_filter($geometry['buttons'], fn (array $button): bool => $button['visible']));

    expect($geometry['pageScroll'])->toBeFalse()
        ->and(array_column($visibleButtons, 'label'))->toBe(['Ke halaman sebelumnya', 'Ke halaman berikutnya'])
        // Baris 1: rentang kiri dan "Baris per halaman" kanan; baris 2: halaman kiri dan tombol kanan, di bawah baris 1.
        ->and(abs($geometry['range']['top'] - $geometry['rowsPerPage']['top']))->toBeLessThan(40.0)
        ->and($geometry['range']['right'])->toBeLessThan($geometry['rowsPerPage']['left'])
        ->and($geometry['nav']['top'])->toBeGreaterThan($geometry['rowsPerPage']['bottom'] - 1)
        ->and($geometry['nav']['top'])->toBeGreaterThan($geometry['range']['bottom'] - 1)
        ->and($geometry['page']['right'])->toBeLessThan($visibleButtons[0]['left'])
        ->and($geometry['range']['top'])->toBeGreaterThan($geometry['frame']['bottom'] - 1)
        ->and($geometry['info'])->toBe(0);
    foreach ($visibleButtons as $button) {
        expect(round($button['width']))->toBe(44.0, $button['label'])
            ->and(round($button['height']))->toBe(44.0, $button['label']);
    }
});

it('D-304, design/07 §5: keyboard — dari "Baris per halaman" Tab ke "Ke halaman berikutnya" lalu "Ke halaman terakhir" (tombol nonaktif dilewati), cincin fokus terlihat', function () {
    bottomBarDoctorWithPatients();

    $page = bottomBarPage(1440);
    $page->script("() => document.querySelector('".BOTTOM_BAR." [role=\"combobox\"]').focus()");
    $page->assertScript('document.querySelector(`label[for="${document.activeElement.id}"]`).textContent', 'Baris per halaman')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys(BOTTOM_BAR.' [role="combobox"]', ['Tab'])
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
