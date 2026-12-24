<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\MedicalRecord;
use App\Models\Treatment;
use App\Models\Visit;
use Pest\Browser\Playwright\Client;

require_once __DIR__.'/AssistantCalendarHelpers.php';

/**
 * Bagian Tindakan di wizard "Catatan Pemeriksaan" kalender asisten (domains/08-assistant-calendar/ui-panels.md §3.11–§3.12,
 * D-1032; gulir panel bertumpuk D-1033). Isi per elemen dibuktikan Vitest (`components/assistant-calendar/panels/*.test.tsx`); di sini hanya alur ke
 * server, gulir, sentuhan, keyboard, dan fokus (06-testing-pola-browser.md §Kapan Browser dipakai).
 */
const CAL_TREATMENT_TRIGGER = '#wizard-treatment_ids';
const CAL_TREATMENT_POPOVER = '[data-slot="popover-content"]';
const CAL_TREATMENT_SEARCH = '[data-slot="popover-content"] [data-slot="command-input"]';
const CAL_TREATMENT_LIST = '[data-slot="command-list"]';
const CAL_TREATMENT_CHOSEN = '[aria-label="Tindakan terpilih"]';
/** Animasi masuk popover mengecilkan isinya; ukuran dan titik baru benar sesudah selesai. */
const CAL_TREATMENT_SETTLED = '() => { const popover = document.querySelector(\'[data-slot="popover-content"]\'); return popover !== null && popover.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running"); }';
/** Badan langkah wizard: leluhur bergulir dari catatan tindakan. */
const CAL_WIZARD_BODY = '(() => { let el = document.querySelector("#wizard-treatment").parentElement; while (getComputedStyle(el).overflowY !== "auto") el = el.parentElement; return el; })()';

beforeEach(function () {
    calFreezeClock();
});

/** Asisten "Rina Wijaya", Budi sedang dilayani dengan catatan terisi dan delegasi langsung semua bagian. */
function calTreatmentFixture(): array
{
    [$assistant, $doctor, , , $appointments] = calFixture(['Budi' => AppointmentStatus::InService]);
    [$visit, $record] = calExamFixture($assistant, $doctor, $appointments['Budi'], [
        'complaint', 'findings', 'diagnosis', 'treatment', 'medication', 'summary', 'recommendation',
    ]);
    $filling = Treatment::factory()->create(['name' => 'Tambal gigi', 'sort_order' => 1]);
    $scaling = Treatment::factory()->create(['name' => 'Scaling', 'sort_order' => 2]);

    return [$appointments['Budi'], $visit, $record, $filling, $scaling];
}

/** Lengkapi bank menjadi 300 tindakan aktif; nama berkelompok agar tiap huruf "karie" menyempitkan daftar. */
function calFillTreatmentBank(): Treatment
{
    $groups = ['Pembersihan', 'Kontrol', 'Kawat', 'Karet', 'Karin', 'Karies'];
    $last = null;
    foreach (range(1, 298) as $number) {
        $last = Treatment::factory()->create([
            'name' => sprintf('%s %03d', $groups[$number % count($groups)], $number),
            'sort_order' => 10 + $number,
        ]);
    }

    return $last;
}

function calTreatmentOption(Treatment $treatment): string
{
    return "[role=\"option\"][data-value=\"{$treatment->id}\"]";
}

/** Buka wizard Budi di langkah 2. */
function calOpenTreatmentStep(mixed $appointment, int $width, int $height, mixed $page = null): mixed
{
    $page = calPage($width, $height, '/dashboard', $page);

    return $page->click(calCard($appointment))
        ->click(CAL_DETAIL.' button:has-text("Edit catatan pemeriksaan")')
        ->assertScript(calPanelReady(CAL_WIZARD), true)
        ->click(CAL_WIZARD.' button:has-text("Lanjut")')
        ->assertVisible('#wizard-treatment');
}

/** Buka sesi CDP halaman; mengembalikan pengirim perintah. Dipakai untuk peristiwa sentuh sungguhan. */
function calCdp(mixed $webpage): Closure
{
    $page = (fn () => $this->page)->call($webpage);
    $pageGuid = (fn () => $this->guid)->call($page);
    $contextGuid = (fn () => (fn () => $this->guid)->call($this->context))->call($page);
    $session = null;
    foreach (Client::instance()->execute($contextGuid, 'newCDPSession', ['page' => ['guid' => $pageGuid]]) as $message) {
        $session = $message['result']['session']['guid'] ?? $session;
    }

    return fn (string $method, array $params) => iterator_to_array(
        Client::instance()->execute($session, 'send', ['method' => $method, 'params' => $params]),
    );
}

/** Sesi CDP dengan emulasi layar sentuh menyala. */
function calTouch(mixed $page): Closure
{
    $cdp = calCdp($page);
    $cdp('Emulation.setTouchEmulationEnabled', ['enabled' => true, 'maxTouchPoints' => 1]);

    return $cdp;
}

/**
 * Badan bergulir panel `$panel` menerima roda dan sentuhan: keduanya harus menggeser dari posisi nol.
 */
function calExpectPanelScrolls(mixed $page, Closure $cdp, string $panel, string $label): void
{
    // Panel masih meluncur saat baru dibuka; titik roda dan sentuh baru benar sesudah animasinya selesai.
    $page->assertScript(calPanelReady($panel), true)
        ->assertScript('() => document.querySelector('.json_encode($panel).').getAnimations().every((animation) => animation.playState !== "running")', true)
        ->assertScript('() => [...document.querySelectorAll('.json_encode($panel.' *').')].some((el) => getComputedStyle(el).overflowY === "auto" && el.scrollHeight > el.clientHeight)', true);
    $page->script('() => { document.querySelectorAll("[data-tmp-body]").forEach((el) => el.removeAttribute("data-tmp-body")); [...document.querySelectorAll('.json_encode($panel.' *').')].find((el) => getComputedStyle(el).overflowY === "auto" && el.scrollHeight > el.clientHeight).setAttribute("data-tmp-body", ""); }');
    $top = '() => document.querySelector("[data-tmp-body]").scrollTop';
    $reset = '() => { document.querySelector("[data-tmp-body]").scrollTop = 0; }';

    $page->script($reset);
    calWheel($page, '[data-tmp-body]', 60);
    expect($page->script($top))->toBeGreaterThan(0, "roda {$label}");
    $page->script($reset);
    calSwipeUp($page, $cdp, '[data-tmp-body]', 60);
    expect($page->script($top))->toBeGreaterThan(0, "sentuh {$label}");
}

/** Geser satu jari dari titik tengah `$selector` ke atas sejauh `$distance` px (isi tergulir ke bawah). */
function calSwipeUp(mixed $page, Closure $cdp, string $selector, int $distance = 120): void
{
    $point = calPoint($page, $selector);
    $touch = fn (string $type, float $y) => $cdp('Input.dispatchTouchEvent', [
        'type' => $type,
        'touchPoints' => $type === 'touchEnd' ? [] : [['x' => $point['x'], 'y' => $y]],
    ]);

    $touch('touchStart', $point['y']);
    foreach (range(1, 10) as $step) {
        $touch('touchMove', $point['y'] - $distance * $step / 10);
        usleep(16_000);
    }
    $touch('touchEnd', $point['y'] - $distance);
    usleep(400_000);
}

/** Putar roda di atas tengah `$selector`. */
function calWheel(mixed $page, string $selector, int $delta): void
{
    $point = calPoint($page, $selector);
    calPlaywright($page, 'mouseMove', ['x' => $point['x'], 'y' => $point['y'], 'steps' => 1]);
    calPlaywright($page, 'mouseWheel', ['deltaX' => 0, 'deltaY' => $delta]);
    usleep(400_000);
}

/** Posisi gulir: daftar pilihan (null bila tertutup), badan wizard, dan halaman. */
function calScrollTops(mixed $page): array
{
    return $page->script('() => ({ list: document.querySelector(\'[data-slot="command-list"]\')?.scrollTop ?? null, body: '.CAL_WIZARD_BODY.'.scrollTop, page: window.scrollY })');
}

it('D-1032 (MED-01): asisten memilih "Tambal gigi" dan "Scaling", menulis catatan, menyimpan di langkah 4 → tersimpan urut dipilih; riwayat menampilkan nama lalu catatan', function () {
    [$appointment, $visit, , $filling, $scaling] = calTreatmentFixture();
    $later = AppointmentSession::factory()->create([
        'doctor_id' => $appointment->session->doctor_id, 'branch_id' => $appointment->session->branch_id,
        'starts_at' => now()->addHours(4), 'ends_at' => now()->addHours(5),
    ]);
    $next = calAppointment($later, 'Budi', AppointmentStatus::Registered, 1);
    $next->update(['patient_id' => $appointment->patient_id]);

    $page = calOpenTreatmentStep($appointment, 1440, 900);
    $page->click(CAL_TREATMENT_TRIGGER)
        ->click(calTreatmentOption($filling))
        ->click(calTreatmentOption($scaling))
        ->keys(CAL_TREATMENT_SEARCH, ['Escape'])
        ->assertMissing(CAL_TREATMENT_POPOVER)
        ->fill('#wizard-treatment', 'gigi 16, komposit')
        ->click(CAL_WIZARD.' button:has-text("Lanjut")')
        ->click(CAL_WIZARD.' button:has-text("Lanjut")')
        ->click(CAL_WIZARD.' button:has-text("Simpan")')
        ->assertSeeIn('@save-summary', 'Tersimpan: Tindakan.');

    $record = MedicalRecord::query()->where('visit_id', $visit->id)->sole();
    expect($record->treatment)->toBe('gigi 16, komposit')
        ->and($record->currentTreatments()->pluck('treatment_name')->all())->toBe(['Tambal gigi', 'Scaling']);

    $page = calPage(1440, 900, '/dashboard', $page)->click(calCard($next))
        ->click(CAL_DETAIL.' button[aria-label="Riwayat kunjungan"]')
        ->assertSeeIn(CAL_HISTORY, 'Tambal gigi')
        ->assertSeeIn(CAL_HISTORY, 'Scaling')
        ->assertSeeIn(CAL_HISTORY, 'gigi 16, komposit');
});

it('D-1032, design/06-accessibility.md §Fokus keyboard: keyboard saja di wizard — Tab ke pemicu, Enter, ketik, panah, Enter memilih, Esc menutup daftar saja, Tab ke tombol lepas, Enter melepas', function () {
    [$appointment] = calTreatmentFixture();

    calOpenTreatmentStep($appointment, 1440, 900)
        ->keys('#wizard-diagnosis', ['Tab'])
        ->assertScript('document.activeElement.id', 'wizard-treatment_ids')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys(CAL_TREATMENT_TRIGGER, ['Enter'])
        ->assertScript('document.activeElement.dataset.slot', 'command-input')
        ->type(CAL_TREATMENT_SEARCH, 'a')
        ->keys(CAL_TREATMENT_SEARCH, ['ArrowDown'])
        ->keys(CAL_TREATMENT_SEARCH, ['Enter'])
        ->assertSeeIn(CAL_TREATMENT_CHOSEN, 'Scaling')
        ->keys(CAL_TREATMENT_SEARCH, ['Escape'])
        ->assertMissing(CAL_TREATMENT_POPOVER)
        ->assertPresent(CAL_WIZARD)
        ->assertScript('document.activeElement.id', 'wizard-treatment_ids')
        ->keys(CAL_TREATMENT_TRIGGER, ['Tab'])
        ->assertScript('document.activeElement.ariaLabel', 'Lepas Scaling')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys('[aria-label="Lepas Scaling"]', ['Enter'])
        ->assertMissing(CAL_TREATMENT_CHOSEN)
        ->assertScript('document.activeElement.id', 'wizard-treatment_ids');
});

it('D-1033: daftar 300 tindakan di panel kalender bergulir dengan roda dan sentuhan; badan wizard tetap bergulir sesudah ditutup; Esc pertama hanya menutup daftar; butir terakhir bisa dipilih; 390/768/1440', function () {
    [$appointment] = calTreatmentFixture();
    $last = calFillTreatmentBank();
    $page = null;

    foreach ([390, 768, 1440] as $width) {
        $page = calOpenTreatmentStep($appointment, $width, 560, $page);
        $cdp = calTouch($page);
        expect($page->script('() => '.CAL_WIZARD_BODY.'.scrollHeight > '.CAL_WIZARD_BODY.'.clientHeight'))->toBeTrue("badan wizard harus bergulir di {$width}");

        $page->script('() => document.querySelector("#wizard-treatment_ids").scrollIntoView({ block: "start" })');
        $page->click(CAL_TREATMENT_TRIGGER)->assertScript(CAL_TREATMENT_SETTLED, true);

        $before = calScrollTops($page);
        calWheel($page, CAL_TREATMENT_LIST, 400);
        $afterWheel = calScrollTops($page);
        calSwipeUp($page, $cdp, CAL_TREATMENT_LIST);
        $afterTouch = calScrollTops($page);
        $footerTop = $page->script('() => document.querySelector(\'[data-test="calendar-panel-wizard"] footer\').getBoundingClientRect().top');
        $popoverBottom = $page->script('() => document.querySelector(\'[data-slot="popover-content"]\').getBoundingClientRect().bottom');

        expect($afterWheel['list'])->toBeGreaterThan($before['list'], "roda pada daftar {$width}")
            ->and([$afterWheel['body'], $afterWheel['page']])->toBe([$before['body'], $before['page']], "roda tidak menggulir wizard {$width}")
            ->and($afterTouch['list'])->toBeGreaterThan($afterWheel['list'], "sentuh pada daftar {$width}")
            ->and([$afterTouch['body'], $afterTouch['page']])->toBe([$before['body'], $before['page']], "sentuh tidak menggulir wizard {$width}")
            ->and($popoverBottom)->toBeLessThanOrEqual($footerTop, "daftar tidak menutupi kaki wizard {$width}");

        // Butir terakhir: digulir sampai ujung dengan roda, lalu diklik.
        calWheel($page, CAL_TREATMENT_LIST, 20000);
        $page->click(calTreatmentOption($last))->assertSeeIn(CAL_TREATMENT_CHOSEN, $last->name);

        $page->keys(CAL_TREATMENT_SEARCH, ['Escape'])
            ->assertMissing(CAL_TREATMENT_POPOVER)
            ->assertPresent(CAL_WIZARD)
            ->assertScript('document.activeElement.id', 'wizard-treatment_ids');

        $page->script('() => { '.CAL_WIZARD_BODY.'.scrollTop = 0; }');
        calWheel($page, '#wizard-diagnosis', 200);
        $bodyWheel = calScrollTops($page)['body'];
        $page->script('() => { '.CAL_WIZARD_BODY.'.scrollTop = 0; }');
        calSwipeUp($page, $cdp, '#wizard-diagnosis');
        $bodyTouch = calScrollTops($page)['body'];
        expect($bodyWheel)->toBeGreaterThan(0, "roda pada badan wizard {$width}")
            ->and($bodyTouch)->toBeGreaterThan(0, "sentuh pada badan wizard {$width}");
    }
});

it('D-1033: panel bertumpuk — badan tiap panel teratas bergulir dengan roda dan sentuhan (juga tiga panel, buka-tutup berulang, "kurangi gerak"); halaman di belakang diam; lebar tidak bergeser; sesudah semua ditutup halaman bergulir lagi', function () {
    [$appointment] = calTreatmentFixture();
    // Tiga kunjungan lampau agar badan panel Riwayat meluap.
    foreach (range(1, 3) as $days) {
        $past = AppointmentSession::factory()->create([
            'doctor_id' => $appointment->session->doctor_id, 'branch_id' => $appointment->session->branch_id,
            'starts_at' => now()->subDays($days), 'ends_at' => now()->subDays($days)->addHour(),
        ]);
        $visit = Visit::factory()->create(['appointment_id' => Appointment::factory()->registered()->create([
            'patient_id' => $appointment->patient_id, 'appointment_session_id' => $past->id,
            'status' => AppointmentStatus::Completed, 'queue_number' => 1, 'sort_order' => 1,
        ])->id]);
        MedicalRecord::factory()->create(['visit_id' => $visit->id]);
    }
    $pageTop = '() => window.scrollY';

    $page = calPage(1440, 420);
    calPlaywright($page, 'emulateMedia', ['reducedMotion' => 'reduce']);
    $page->script('() => { document.body.style.minHeight = "3000px"; }');
    $cdp = calTouch($page);
    $page->click(calCard($appointment))->assertScript(calPanelReady(CAL_DETAIL), true);
    $width = '() => document.querySelector(\'[data-test="calendar-frame"]\').getBoundingClientRect().width';
    $widthOne = $page->script($width);

    foreach ([1, 2] as $round) {
        $page->click(CAL_DETAIL.' button:has-text("Edit catatan pemeriksaan")');
        calExpectPanelScrolls($page, $cdp, CAL_WIZARD, "wizard, putaran {$round}");
        expect($page->script($width))->toBe($widthOne);
        $page->click(CAL_WIZARD.' button:has-text("Lanjut")')->click(CAL_WIZARD.' button:has-text("Lihat riwayat kunjungan")')
            ->assertSeeIn(CAL_HISTORY, 'dari 3');
        calExpectPanelScrolls($page, $cdp, CAL_HISTORY, "riwayat di atas wizard, putaran {$round}");

        // Roda di area gelap: halaman di belakang tidak bergerak.
        calPlaywright($page, 'mouseMove', ['x' => 20, 'y' => 200, 'steps' => 1]);
        calPlaywright($page, 'mouseWheel', ['deltaX' => 0, 'deltaY' => 300]);
        usleep(400_000);
        expect($page->script($pageTop))->toBe(0);
        // Lapisan bening tidak mengambil klik: titik di area gelap tetap mengenai satu-satunya `--overlay`.
        expect($page->script('() => document.elementFromPoint(20, 200).dataset.test'))->toBe('calendar-panels-overlay');

        $page->keys(CAL_HISTORY, ['Escape'])->assertMissing(CAL_HISTORY);
        calExpectPanelScrolls($page, $cdp, CAL_WIZARD, "wizard sesudah riwayat ditutup, putaran {$round}");
        $page->click(CAL_WIZARD.' button:has-text("Batal")')->assertMissing(CAL_WIZARD);
        calExpectPanelScrolls($page, $cdp, CAL_DETAIL, "detail sesudah wizard ditutup, putaran {$round}");
    }

    $page->keys(CAL_DETAIL, ['Escape'])->assertMissing(CAL_DETAIL);
    calPlaywright($page, 'mouseMove', ['x' => 700, 'y' => 200, 'steps' => 1]);
    calPlaywright($page, 'mouseWheel', ['deltaX' => 0, 'deltaY' => 300]);
    $page->assertScript('window.scrollY > 0', true);
});
