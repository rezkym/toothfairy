<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordVisibility;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;

/**
 * MED-08, ODONTO-07, PRD §11.3 Visibilitas data; tab Visibilitas `staff/visits/show` (design/06 §4) — MT-T6.6-02 bagian B,
 * D-183: tab ber-URL `?tab=visibility` (design/03 §7), delapan switch berlabel termasuk "Odontogram" (tanpa catatan
 * internal) + status teks "Terlihat pasien"/"Tersembunyi"; dokter: klik → PUT D-181 → toast server → status dan badge tab
 * Pemeriksaan ikut (reload props, D-183 e); asisten berizin aktif; asisten tanpa izin: switch hanya-baca + alert info +
 * "Minta izin ke dokter" → sheet permintaan delegasi terisi (D-173/D-174); catatan belum ada → petunjuk; galat 422 nyata;
 * keyboard (Tab/Spasi) + fokus D-114; K1 390/768/1440. Kontrak HTTP (props, izin, validasi, audit) sudah dibuktikan
 * `tests/Feature/MedicalRecords/{StaffVisitVisibilityTabTest, UpdateMedicalRecordVisibilityTest}.php`; isi panel per
 * elemen di Vitest `resources/js/components/visits/visibility-panel.test.tsx` dan `ui/switch.test.tsx`: tidak diulang di
 * sini (08 §3 [D-111]).
 */

/**
 * Dokter "drg. Rina" di Cabang Utama (WIB); kunjungan "Siti Aminah" 10 Nov 2036 dengan catatan medis (kecuali diminta).
 *
 * @return array{0: User, 1: Visit, 2: Doctor, 3: Branch}
 */
function visibilityVisitFixture(bool $withRecord = true): array
{
    $doctorUser = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Rina Wijaya']);
    $doctor = $doctorUser->doctor()->sole();
    $doctor->update(['display_name' => 'drg. Rina']);
    $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $patient = Patient::factory()->create(['name' => 'Siti Aminah', 'medical_record_number' => 'RM-2036-00001']);
    $appointment = Appointment::factory()->create(['patient_id' => $patient->id, 'appointment_session_id' => $session->id]);
    $visit = Visit::factory()->create(['appointment_id' => $appointment->id, 'started_at' => '2036-11-10 03:00:00']);
    if ($withRecord) {
        MedicalRecord::factory()->create(['visit_id' => $visit->id]);
    }

    return [$doctorUser, $visit, $doctor, $branch];
}

function visibilityPage(Visit $visit, int $width = 1440): mixed
{
    return visit("/staff/visits/{$visit->id}?tab=visibility")->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

/** Status per switch: label → [aria-checked, nonaktif, teks status yang dirujuk aria-describedby]. */
const VISIBILITY_STATE_JS = <<<'JS'
    () => Object.fromEntries([...document.querySelectorAll('[data-test="visibility-panel"] [role="switch"]')].map((control) => [
        document.querySelector(`label[for="${control.id}"]`)?.textContent ?? null,
        [control.getAttribute('aria-checked'), control.disabled, document.getElementById(control.getAttribute('aria-describedby'))?.textContent ?? null],
    ]))
    JS;

it('design/06 §4, design/03 §7, MED-08, ODONTO-07 [D-183 c/d]: tab "Visibilitas" ber-URL, delapan switch berlabel termasuk Odontogram tanpa catatan internal, status teks dari nilai efektif', function () {
    [$doctorUser, $visit] = visibilityVisitFixture();
    MedicalRecordVisibility::factory()->create([
        'medical_record_id' => MedicalRecord::query()->where('visit_id', $visit->id)->value('id'), 'field_key' => 'diagnosis', 'is_visible_to_patient' => true,
    ]);
    test()->actingAs($doctorUser);

    $page = visit("/staff/visits/{$visit->id}")->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->click('[data-test="visit-tabs"] a:has-text("Visibilitas")')
        ->assertSeeIn('[data-test="visit-tabs"] a[aria-current="page"]', 'Visibilitas')
        ->assertScript('window.location.search', '?tab=visibility')
        ->assertSeeIn('[data-test="visibility-panel"] h2', 'Yang terlihat pasien')
        ->assertMissing('@visibility-no-permission');

    expect($page->script(VISIBILITY_STATE_JS))->toBe([
        'Keluhan' => ['false', false, 'Tersembunyi'],
        'Hasil pemeriksaan' => ['false', false, 'Tersembunyi'],
        'Diagnosis' => ['true', false, 'Terlihat pasien'],
        'Tindakan' => ['false', false, 'Tersembunyi'],
        'Obat/resep' => ['false', false, 'Tersembunyi'],
        'Ringkasan pemeriksaan' => ['true', false, 'Terlihat pasien'],
        'Rekomendasi perawatan' => ['true', false, 'Terlihat pasien'],
        'Odontogram' => ['false', false, 'Tersembunyi'],
    ]);

    $page->back()->assertSeeIn('[data-test="visit-tabs"] a[aria-current="page"]', 'Pemeriksaan');
});

it('MED-08, D-181, D-183 b/e: dokter klik switch "Diagnosis" → toast server, status berubah, badge tab Pemeriksaan ikut; odontogram juga bisa ditampilkan', function () {
    [$doctorUser, $visit] = visibilityVisitFixture();
    test()->actingAs($doctorUser);

    $page = visibilityPage($visit)
        ->click('[data-test="visibility-switch-diagnosis"]')
        ->assertSee('Bagian Diagnosis untuk Siti Aminah sekarang terlihat oleh pasien.')
        ->assertAttribute('@visibility-switch-diagnosis', 'aria-checked', 'true')
        ->assertSeeIn('@visibility-status-diagnosis', 'Terlihat pasien')
        ->assertScript('window.location.search', '?tab=visibility')
        ->click('[data-test="visibility-switch-odontogram"]')
        ->assertSee('Bagian Odontogram untuk Siti Aminah sekarang terlihat oleh pasien.')
        ->assertAttribute('@visibility-switch-odontogram', 'aria-checked', 'true')
        ->click('[data-test="visibility-switch-summary"]')
        ->assertSee('Bagian Ringkasan pemeriksaan untuk Siti Aminah disembunyikan dari pasien.')
        ->assertAttribute('@visibility-switch-summary', 'aria-checked', 'false')
        ->assertNoJavaScriptErrors();

    $values = MedicalRecordVisibility::query()->pluck('is_visible_to_patient', 'field_key')->all();
    expect($values)->toEqual(['diagnosis' => true, 'odontogram' => true, 'summary' => false]);

    $page->click('[data-test="visit-tabs"] a:has-text("Pemeriksaan")')
        ->assertSeeIn('@visibility-badge-diagnosis', 'Terlihat pasien')
        ->assertSeeIn('@visibility-badge-summary', 'Tersembunyi');
});

it('D-25, D-182: asisten dengan delegasi izin tampilan → switch aktif tanpa alert; klik → toast', function () {
    [, $visit, $doctor, $branch] = visibilityVisitFixture();
    $assistant = User::factory()->assistantOf($doctor, $branch)->withCurrentConsent()->create();
    MedicalEditDelegation::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'assistant_user_id' => $assistant->id,
        'allowed_fields' => [], 'can_manage_visibility' => true, 'valid_until' => now()->addDay(),
    ]);
    test()->actingAs($assistant);

    visibilityPage($visit)
        ->assertMissing('@visibility-no-permission')
        ->click('[data-test="visibility-switch-complaint"]')
        ->assertSee('Bagian Keluhan untuk Siti Aminah sekarang terlihat oleh pasien.')
        ->assertAttribute('@visibility-switch-complaint', 'aria-checked', 'true');
});

it('design/06 §4, D-25, D-36, D-173, D-174: asisten tanpa izin → switch hanya-baca + alert info + "Minta izin ke dokter" → sheet permintaan dengan dokter + cabang + centang izin tampilan terisi', function () {
    [, $visit, $doctor, $branch] = visibilityVisitFixture();
    $assistant = User::factory()->assistantOf($doctor, $branch)->withCurrentConsent()->create();
    test()->actingAs($assistant);

    $page = visibilityPage($visit)
        ->assertSeeIn('@visibility-no-permission', 'Anda belum punya izin mengatur apa yang dilihat pasien.')
        ->assertAttribute('@visibility-no-permission', 'role', 'status');

    expect(array_map(fn (array $state) => $state[1], $page->script(VISIBILITY_STATE_JS)))->each->toBeTrue();

    $page->click('[data-test="visibility-request-permission"]')
        ->assertPathIs('/staff/delegations')
        ->assertPresent('[role="dialog"]')
        ->assertSeeIn('[role="dialog"]', 'Minta izin edit')
        ->assertSeeIn('#doctor_option', 'drg. Rina · Cabang Utama')
        ->assertAttribute('#can_manage_visibility', 'aria-checked', 'true')
        ->assertNoJavaScriptErrors();
    expect(MedicalRecordVisibility::query()->count())->toBe(0);
});

it('D-181, D-182, D-183 c: kunjungan tanpa catatan medis → petunjuk simpan catatan dulu, switch nonaktif dengan nilai bawaan', function () {
    [$doctorUser, $visit] = visibilityVisitFixture(withRecord: false);
    test()->actingAs($doctorUser);

    $page = visibilityPage($visit)
        ->assertSeeIn('@visibility-no-record', 'Catatan medis kunjungan ini belum tersedia. Simpan catatan medis di tab Pemeriksaan terlebih dahulu agar pengaturan tampilan dapat disimpan.');

    expect($page->script(VISIBILITY_STATE_JS)['Ringkasan pemeriksaan'])->toBe(['true', true, 'Terlihat pasien'])
        ->and($page->script(VISIBILITY_STATE_JS)['Odontogram'])->toBe(['false', true, 'Tersembunyi']);
});

it('D-181 (422 internal_note), design/04 §4/§9.4, D-183 c: galat 422 nyata tampil sebagai alert danger, tanpa toast sukses, status tidak berubah', function () {
    [$doctorUser, $visit] = visibilityVisitFixture();
    test()->actingAs($doctorUser);

    $page = visibilityPage($visit);
    // Antarmuka tidak pernah mengirim internal_note; body diubah di event `inertia:before` agar 422 server nyata tampil.
    $page->script("() => document.addEventListener('inertia:before', (event) => { if (event.detail.visit.data?.field) { event.detail.visit.data.field = 'internal_note'; } })");
    $page->click('[data-test="visibility-switch-complaint"]')
        ->assertSeeIn('@visibility-error', 'Catatan internal tidak pernah dapat ditampilkan kepada pasien.')
        ->assertAttribute('@visibility-error', 'role', 'alert')
        ->assertAttribute('@visibility-switch-complaint', 'aria-checked', 'false')
        ->assertDontSee('sekarang terlihat oleh pasien');
    expect(MedicalRecordVisibility::query()->count())->toBe(0);
});

it('08-testing §5A, design/07 §5, D-114: alur keyboard — Tab dari tab "Visibilitas" ke switch pertama bercincin fokus, Spasi mengubah, Tab ke switch berikutnya', function () {
    [$doctorUser, $visit] = visibilityVisitFixture();
    test()->actingAs($doctorUser);

    $page = visibilityPage($visit);
    $page->script("() => document.querySelector('[data-test=\"visit-tabs\"] a[aria-current=\"page\"]').focus()");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('[data-test="visit-tabs"] a[aria-current="page"]', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'visibility-switch-complaint')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@visibility-switch-complaint', ['Space'])
        ->assertSee('Bagian Keluhan untuk Siti Aminah sekarang terlihat oleh pasien.')
        ->assertAttribute('@visibility-switch-complaint', 'aria-checked', 'true')
        ->assertScript('document.activeElement.dataset.test', 'visibility-switch-complaint');
    $page->keys('@visibility-switch-complaint', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'visibility-switch-findings')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('NFR-01, design/03 §7, design/04 §1/§4 (K1): tab Visibilitas rapi di 390/768/1440 tanpa scroll horizontal; baris switch ≥ 44px di ponsel; tombol "Minta izin ke dokter" penuh lebar di ponsel', function () {
    [, $visit, $doctor, $branch] = visibilityVisitFixture();
    $assistant = User::factory()->assistantOf($doctor, $branch)->withCurrentConsent()->create();
    test()->actingAs($assistant);

    $page = visit("/staff/visits/{$visit->id}?tab=visibility");

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent('@visibility-switch-odontogram');

        $rows = $page->script('() => [...document.querySelectorAll(\'[data-test^="visibility-row-"]\')].map((row) => Math.round(row.getBoundingClientRect().height))');
        // [lebar tombol, tinggi tombol, lebar isi alert tempat tombol berada].
        $button = $page->script("() => { const b = document.querySelector('[data-test=\"visibility-request-permission\"]'); const r = b.getBoundingClientRect(); return [Math.round(r.width), Math.round(r.height), Math.round(b.parentElement.getBoundingClientRect().width)]; }");

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}")
            ->and($rows)->toHaveCount(8, "lebar {$width}")
            ->and(min($rows))->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($button[1])->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}");
        if ($width < 768) {
            // Penuh lebar di dalam alert (design/04 §2.2 tombol penuh lebar di ponsel).
            expect($button[0])->toBe($button[2], "lebar {$width}");
        } else {
            expect($button[0])->toBeLessThan($button[2], "lebar {$width}");
        }
    }
});
