<?php

use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * 08-testing.md §5A + design/07 §5 (Reflow 1.4.10, Fokus terlihat 2.4.7).
 * Lebar uji wajib 390, 768, 1440px (design/02 §11). Ukuran layar diatur dengan
 * `resize(lebar, tinggi)` Pest Browser (pestphp.com/docs/browser-testing, bagian Element Interactions).
 * Dibuat di MT-T0.9-06 untuk login dan dashboard kosong; diperluas di microtask tiap halaman.
 */
const RESPONSIVE_WIDTHS = [390, 768, 1440];

function documentWiderThanViewport(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

it('NFR-01: halaman login tidak bergulir horizontal', function () {
    $page = visit('/login');

    foreach (RESPONSIVE_WIDTHS as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        expect($page->script(documentWiderThanViewport()))->toBeFalse("lebar {$width}");
    }
});

it('NFR-01: dashboard kosong di kerangka aplikasi tidak bergulir horizontal', function () {
    $this->actingAs(User::factory()->withCurrentConsent()->create());

    $page = visit('/dashboard');

    foreach (RESPONSIVE_WIDTHS as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        $page->assertPresent('[data-test="app-top-bar"]');
        expect($page->script(documentWiderThanViewport()))->toBeFalse("lebar {$width}");
    }
});

it('NFR-01: fokus keyboard terlihat di halaman login', function () {
    $page = visit('/login');

    foreach (RESPONSIVE_WIDTHS as $width) {
        // refresh() memuat ulang halaman sehingga fokus kembali ke awal sebelum Tab ditekan.
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        $page->keys('html > body', 'Tab');

        $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    }
});

it('NFR-01: fokus keyboard terlihat di kerangka aplikasi', function () {
    $this->actingAs(User::factory()->withCurrentConsent()->create());

    $page = visit('/dashboard');

    foreach (RESPONSIVE_WIDTHS as $width) {
        // refresh() memuat ulang halaman sehingga fokus kembali ke awal sebelum Tab ditekan.
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        $page->assertPresent('[data-test="app-top-bar"]');
        $page->keys('html > body', ['Tab', 'Tab']);

        $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
        expect($page->script("() => document.activeElement.closest('[data-test=\"app-top-bar\"], [data-sidebar=\"sidebar\"], [data-test=\"content-sheet\"]') !== null"))->toBeTrue("lebar {$width}");
    }
});

it('NFR-01, design/05 §5/§7 [D-119]: halaman booking dan sheet sukses tidak bergulir horizontal; sheet 440px di kanan (≥768px) atau penuh layar dari bawah (390px)', function () {
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->actingAs($owner);
    $branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    $practice = DoctorBranch::factory()->create([
        'doctor_id' => Doctor::factory()->create(['display_name' => 'drg. Rina Wijaya'])->id, 'branch_id' => $branch->id,
    ]);
    $tomorrow = CarbonImmutable::now('Asia/Jakarta')->addDay()->format('Y-m-d');
    // Satu sesi per lebar: tiap lebar mengirim pendaftaran sendiri, jadi sheet selalu baru dan tanpa sisa state lebar lain.
    $sessions = collect(['06:00', '11:00', '16:00'])->map(function (string $time) use ($practice, $tomorrow) {
        $startsAt = CarbonImmutable::parse("{$tomorrow} {$time}", 'Asia/Jakarta')->utc();

        return AppointmentSession::factory()->create([
            'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id,
            'starts_at' => $startsAt, 'ends_at' => $startsAt->addHours(4), 'capacity' => 5,
        ]);
    })->all();

    $page = visit("/booking?date={$tomorrow}");

    foreach (RESPONSIVE_WIDTHS as $index => $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        expect($page->script(documentWiderThanViewport()))->toBeFalse("lebar {$width}, halaman booking");

        $page->click("@session-card-{$sessions[$index]->id}")->click('@booking-submit')
            ->assertSeeIn('[role="dialog"]', 'Pendaftaran terkirim');

        // Animasi masuk sheet belum punya kondisi selesai selain posisi akhir: assertScript mengulang sampai sheet di tempatnya.
        $dialog = '[role="dialog"]';
        $expectedLeft = $width >= 768 ? $width - 440 : 0;
        $page->assertScript("(() => { const r = document.querySelector('{$dialog}').getBoundingClientRect(); return Math.round(r.left) + ',' + Math.round(r.top); })()", "{$expectedLeft},0");

        $sheet = $page->script("() => { const r = document.querySelector('{$dialog}').getBoundingClientRect(); return [Math.round(r.left), Math.round(r.top), Math.round(r.width), Math.round(r.height)]; }");
        $again = $page->script("() => { const r = [...document.querySelectorAll('{$dialog} button')].find((b) => b.textContent === 'Daftar lagi').getBoundingClientRect(); return [Math.round(r.height), Math.round(r.bottom)]; }");
        $close = $page->script("() => { const r = [...document.querySelectorAll('{$dialog} button')].find((b) => b.textContent === 'Tutup').getBoundingClientRect(); return [Math.round(r.width), Math.round(r.height)]; }");

        expect($sheet[2])->toBe($width >= 768 ? 440 : $width, "lebar {$width}, sheet")
            ->and($sheet[3])->toBe(900, "lebar {$width}, sheet")
            ->and($again[0])->toBeGreaterThanOrEqual($width >= 768 ? 40 : 44, "lebar {$width}, Daftar lagi");

        expect($again[1])->toBeLessThanOrEqual(900, "lebar {$width}, Daftar lagi di dalam layar")
            ->and($close[0])->toBeGreaterThanOrEqual(44, "lebar {$width}, Tutup")
            ->and($close[1])->toBeGreaterThanOrEqual(44, "lebar {$width}, Tutup")
            ->and($page->script(documentWiderThanViewport()))->toBeFalse("lebar {$width}, dengan sheet");
    }
});
