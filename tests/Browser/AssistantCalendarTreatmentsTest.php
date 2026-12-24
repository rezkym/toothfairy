<?php

use App\Enums\AppointmentStatus;
use App\Models\AppointmentSession;
use App\Models\MedicalRecord;
use App\Models\Treatment;

require_once __DIR__.'/AssistantCalendarHelpers.php';

/**
 * Bagian Tindakan di wizard "Catatan Pemeriksaan" kalender asisten (domains/08-assistant-calendar/ui-panels.md §3.11–§3.12,
 * D-1032). Isi per elemen dibuktikan Vitest (`components/assistant-calendar/panels/*.test.tsx`); di sini hanya alur ke
 * server, keyboard, dan fokus (06-testing-pola-browser.md §Kapan Browser dipakai).
 */
const CAL_TREATMENT_TRIGGER = '#wizard-treatment_ids';
const CAL_TREATMENT_POPOVER = '[data-slot="popover-content"]';
const CAL_TREATMENT_SEARCH = '[data-slot="popover-content"] [data-slot="command-input"]';
const CAL_TREATMENT_CHOSEN = '[aria-label="Tindakan terpilih"]';
/** Animasi masuk popover mengecilkan isinya; ukuran dan titik baru benar sesudah selesai. */
const CAL_TREATMENT_SETTLED = '() => { const popover = document.querySelector(\'[data-slot="popover-content"]\'); return popover !== null && popover.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running"); }';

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
