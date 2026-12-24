<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\MedicalRecord;
use App\Models\Patient;
use App\Models\Treatment;
use App\Models\User;
use App\Models\Visit;

require_once __DIR__.'/AssistantCalendarHelpers.php';

/**
 * Bagian Tindakan di tab Pemeriksaan (domains/06-clinical-records/ui.md §2.1, spec.md §4.3, D-1032). Isi per elemen
 * dibuktikan Vitest (`components/visits/*.test.tsx`); di sini hanya alur ke server, gulir, keyboard, fokus, dan ukuran
 * terhitung (06-testing-pola-browser.md §Kapan Browser dipakai).
 */
const TREATMENT_TRIGGER = '[data-test="treatment-choices-trigger"]';
const TREATMENT_SEARCH = '[data-slot="popover-content"] [data-slot="command-input"]';
const TREATMENT_POPOVER = '[data-slot="popover-content"]';
/** Animasi masuk popover mengecilkan isinya; ukuran baru benar sesudah selesai. */
const TREATMENT_POPOVER_SETTLED = '() => { const popover = document.querySelector(\'[data-slot="popover-content"]\'); return popover !== null && popover.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running"); }';

/** @return array{0: Visit, 1: Treatment, 2: Treatment} dokter sudah masuk; "Tambal gigi" lalu "Scaling" di bank */
function treatmentVisitFixture(): array
{
    $doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $doctor = $doctorUser->doctor()->sole();
    $branch = Branch::factory()->create(['name' => 'Cabang Timur', 'timezone' => 'Asia/Jayapura']);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $patient = Patient::factory()->create(['name' => 'Budi', 'medical_record_number' => 'RM-2036-00001']);
    $appointment = Appointment::factory()->create(['patient_id' => $patient->id, 'appointment_session_id' => $session->id]);
    $visit = Visit::factory()->create(['appointment_id' => $appointment->id, 'started_at' => '2036-11-10 03:00:00']);
    $filling = Treatment::factory()->create(['name' => 'Tambal gigi', 'sort_order' => 1]);
    $scaling = Treatment::factory()->create(['name' => 'Scaling', 'sort_order' => 2]);
    test()->actingAs($doctorUser);

    return [$visit, $filling, $scaling];
}

function treatmentOption(Treatment $treatment): string
{
    return "[role=\"option\"][data-value=\"{$treatment->id}\"]";
}

/** @return list<string> nama pilihan berlaku, urut dipilih */
function storedTreatmentNames(Visit $visit): array
{
    return MedicalRecord::query()->where('visit_id', $visit->id)->sole()->currentTreatments()->pluck('treatment_name')->all();
}

function treatmentHeightOf(mixed $page, string $selector): int
{
    return $page->script('() => Math.round(document.querySelector('.json_encode($selector).').getBoundingClientRect().height)');
}

it('MED-01, D-1032 (K1): ketik "tam", pilih "Tambal gigi" lalu "Scaling", tulis catatan, "Simpan" → tersimpan dan tetap tampil; semua dilepas tersimpan kosong; tanpa gulir samping, target sentuh 44/40 px', function () {
    [$visit, $filling, $scaling] = treatmentVisitFixture();

    $page = visit("/staff/visits/{$visit->id}");

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->click(TREATMENT_TRIGGER)
            ->type(TREATMENT_SEARCH, 'tam')
            ->assertMissing(treatmentOption($scaling))
            ->click(treatmentOption($filling))
            ->assertValue(TREATMENT_SEARCH, '')
            ->assertScript(TREATMENT_POPOVER_SETTLED, true);
        $target = $width < 768 ? 44 : 40;
        expect(treatmentHeightOf($page, treatmentOption($scaling)))->toBeGreaterThanOrEqual($target, "butir {$width}");
        $page->click(treatmentOption($scaling))
            ->keys(TREATMENT_SEARCH, ['Escape'])
            ->assertMissing(TREATMENT_POPOVER)
            ->assertScript('document.activeElement.dataset.test', 'treatment-choices-trigger');
        expect(treatmentHeightOf($page, TREATMENT_TRIGGER))->toBeGreaterThanOrEqual($target, "pemicu {$width}")
            // Tombol lepas: 44 px di ponsel, 32 px mulai 768 px (design/04-components/01-buttons-forms.md §12).
            ->and(treatmentHeightOf($page, '[aria-label="Lepas Scaling"]'))->toBeGreaterThanOrEqual($width < 768 ? 44 : 32, "lepas {$width}")
            ->and($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");

        $page->fill('#treatment', 'gigi 16, komposit')
            ->press('@save-medical-record-button')
            ->assertSee('Catatan medis Budi berhasil disimpan.');
        expect(storedTreatmentNames($visit))->toBe(['Tambal gigi', 'Scaling'], "lebar {$width}");

        $page->refresh()
            ->assertSeeIn('@medical-record-treatment', 'Tambal gigi')
            ->assertSeeIn('@medical-record-treatment', 'Scaling')
            ->assertValue('#treatment', 'gigi 16, komposit')
            ->click('[aria-label="Lepas Tambal gigi"]')
            ->click('[aria-label="Lepas Scaling"]')
            ->press('@save-medical-record-button')
            ->assertSee('Catatan medis Budi berhasil disimpan.')
            ->assertMissing('[aria-label="Tindakan terpilih"]');
        expect(storedTreatmentNames($visit))->toBe([], "lebar {$width}");
    }
});

it('D-1006, D-1032 (K1): daftar tindakan yang panjang bergulir dengan roda di 390/768/1440', function () {
    [$visit] = treatmentVisitFixture();
    foreach (range(1, 30) as $number) {
        Treatment::factory()->create(['name' => sprintf('Tindakan panjang %02d', $number), 'sort_order' => 10 + $number]);
    }

    $page = visit("/staff/visits/{$visit->id}");

    foreach ([390, 768, 1440] as $width) {
        $page = $page->resize($width, 700)->refresh()->assertNoJavaScriptErrors()->click(TREATMENT_TRIGGER)
            ->assertScript(TREATMENT_POPOVER_SETTLED, true);
        $point = calPoint($page, '[data-slot="command-list"]');
        calPlaywright($page, 'mouseMove', ['x' => $point['x'], 'y' => $point['y'], 'steps' => 1]);
        calPlaywright($page, 'mouseWheel', ['deltaX' => 0, 'deltaY' => 400]);
        $page->assertScript('document.querySelector(\'[data-slot="command-list"]\').scrollTop > 0', true);
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
    }
});

it('D-114, D-1032, design/06-accessibility.md §Fokus keyboard: keyboard saja — Tab ke pemicu, Enter, ketik, panah, Enter memilih, Esc, Tab ke tombol lepas, Enter melepas', function () {
    [$visit] = treatmentVisitFixture();

    $page = visit("/staff/visits/{$visit->id}")->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();
    $page->script("() => document.querySelector('[data-test=\"visit-tabs\"] a[aria-current=\"page\"]').focus()");

    tabUntilFocused($page, 'treatment-choices-trigger')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys(TREATMENT_TRIGGER, ['Enter'])
        ->assertScript('document.activeElement.dataset.slot', 'command-input')
        ->type(TREATMENT_SEARCH, 'a')
        ->keys(TREATMENT_SEARCH, ['ArrowDown'])
        ->keys(TREATMENT_SEARCH, ['Enter'])
        ->assertSeeIn('[aria-label="Tindakan terpilih"]', 'Scaling')
        ->keys(TREATMENT_SEARCH, ['Escape'])
        ->assertMissing(TREATMENT_POPOVER)
        ->assertScript('document.activeElement.dataset.test', 'treatment-choices-trigger')
        ->keys(TREATMENT_TRIGGER, ['Tab'])
        ->assertScript('document.activeElement.ariaLabel', 'Lepas Scaling')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys('[aria-label="Lepas Scaling"]', ['Enter'])
        ->assertMissing('[aria-label="Tindakan terpilih"]')
        ->assertScript('document.activeElement.dataset.test', 'treatment-choices-trigger');
});

it('D-1026, D-1032: tindakan yang dinonaktifkan sesudah halaman dibuka → galat di bawah kotak pilihan, fokus ke pemicu, catatan yang diketik tetap, tidak ada yang tersimpan', function () {
    [$visit, , $scaling] = treatmentVisitFixture();

    $page = visit("/staff/visits/{$visit->id}")->resize(390, 844)->refresh()->assertNoJavaScriptErrors()
        ->click(TREATMENT_TRIGGER)
        ->click(treatmentOption($scaling))
        ->keys(TREATMENT_SEARCH, ['Escape'])
        ->fill('#treatment', 'gigi 16');
    $scaling->update(['is_active' => false]);

    $page->press('@save-medical-record-button')
        ->assertSeeIn('#treatment_ids-error', 'Tindakan Scaling sudah tidak aktif. Lepas pilihan itu, lalu simpan lagi.')
        ->assertAttribute(TREATMENT_TRIGGER, 'aria-invalid', 'true')
        ->assertAttribute(TREATMENT_TRIGGER, 'aria-describedby', 'treatment_ids-error')
        ->assertScript('document.activeElement.dataset.test', 'treatment-choices-trigger')
        ->assertValue('#treatment', 'gigi 16')
        ->assertDontSee('berhasil disimpan');

    $this->assertDatabaseCount('medical_records', 0);
});
