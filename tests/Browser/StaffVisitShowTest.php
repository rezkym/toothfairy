<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordVisibility;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;

/**
 * MED-02, MED-09; halaman `staff/visits/show` tab Pemeriksaan (design/06 §4) — MT-T6.2-02 bagian B, D-168: header objek
 * kunjungan (pasien, No. RM, tanggal lengkap zona cabang, dokter, cabang; pola D-142), tab pill tunggal "Pemeriksaan" (tab
 * lain dirender tiketnya, pola D-133), kartu per field dengan label "Terlihat pasien"/"Tersembunyi" dari `fields`, kartu
 * catatan internal berlatar `--muted`, satu "Simpan" untuk dokter → PATCH `staff.visits.medical-record.update` → toast
 * server; asisten hanya-baca; galat 422 nyata di bawah field (payload `complaint[]`, D-168 butir i); keyboard D-114; K1
 * 390/768/1440. Kontrak HTTP (props, izin, scope, read-only) sudah dibuktikan
 * `tests/Feature/MedicalRecords/StaffVisitShowTest.php` dan `SaveMedicalRecordTest.php`; isi kartu per elemen di Vitest
 * `resources/js/components/visits/*.test.tsx`: tidak diulang di sini (08 §3 [D-111]).
 */

/** Dokter "drg. Rina" di Cabang Utama (WIB); kunjungan "Siti Aminah" mulai 10 Nov 2036 10.00 WIB. */
function staffVisitFixture(): array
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

    return [$doctorUser, $visit, $doctor, $branch];
}

function staffVisitPage(Visit $visit, int $width = 1440): mixed
{
    return visit("/staff/visits/{$visit->id}")->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

const VISIT_FIELD_KEYS = ['complaint', 'findings', 'diagnosis', 'treatment', 'medication', 'summary', 'recommendation', 'internal_note'];

it('design/06 §4, design/03 §5/§7 [D-168 butir a/h]: header objek kunjungan, breadcrumb "Beranda › Kunjungan", tab hanya "Pemeriksaan", tanpa "Cetak PDF"', function () {
    [$doctorUser, $visit] = staffVisitFixture();
    test()->actingAs($doctorUser);

    staffVisitPage($visit)
        ->assertTitleContains('Kunjungan Siti Aminah')
        ->assertScript("document.querySelector('main h1').textContent", 'Siti Aminah')
        ->assertSeeIn('nav[aria-label="breadcrumb"] a[href="/staff/dashboard"]', 'Beranda')
        ->assertSeeIn('nav[aria-label="breadcrumb"] [aria-current="page"]', 'Kunjungan')
        ->assertSeeIn('@visit-rm-badge', 'RM-2036-00001')
        ->assertSeeIn('@visit-meta', 'Senin, 10 November 2036 · drg. Rina · Cabang Utama')
        ->assertSeeIn('[data-test="visit-tabs"] a[aria-current="page"]', 'Pemeriksaan')
        ->assertScript('document.querySelectorAll(\'[data-test="visit-tabs"] a\').length', 1)
        ->assertDontSeeIn('@visit-tabs', 'Odontogram')
        ->assertDontSee('Cetak PDF');
});

it('MED-09, DL-26, design/06 §4 [D-168 butir c]: kartu per field urut fields dengan label visibilitas dari server, catatan internal berlatar --muted + labelnya', function () {
    [$doctorUser, $visit] = staffVisitFixture();
    $record = MedicalRecord::factory()->create(['visit_id' => $visit->id]);
    // Override tabel membuktikan label tidak ditulis tetap di frontend.
    MedicalRecordVisibility::factory()->create(['medical_record_id' => $record->id, 'field_key' => 'diagnosis', 'is_visible_to_patient' => true]);
    MedicalRecordVisibility::factory()->create(['medical_record_id' => $record->id, 'field_key' => 'summary', 'is_visible_to_patient' => false]);
    test()->actingAs($doctorUser);

    $page = staffVisitPage($visit);

    $state = $page->script(<<<'JS'
        () => {
            const probe = document.createElement('div');
            probe.className = 'bg-muted';
            document.body.append(probe);
            const muted = getComputedStyle(probe).backgroundColor;
            probe.remove();
            const cards = [...document.querySelectorAll('[data-test^="medical-record-"]')]
                .filter((node) => ! node.dataset.test.startsWith('medical-record-value-') && node.dataset.test !== 'medical-record-form');

            return {
                keys: cards.map((node) => node.dataset.test.replace('medical-record-', '')),
                badges: Object.fromEntries(cards.map((node) => [
                    node.dataset.test.replace('medical-record-', ''),
                    node.querySelector('[data-slot="badge"]')?.textContent ?? null,
                ])),
                internalMuted: getComputedStyle(document.querySelector('[data-test="medical-record-internal_note"]')).backgroundColor === muted,
            };
        }
        JS);

    expect($state)->toBe([
        'keys' => VISIT_FIELD_KEYS,
        'badges' => [
            'complaint' => 'Tersembunyi', 'findings' => 'Tersembunyi', 'diagnosis' => 'Terlihat pasien', 'treatment' => 'Tersembunyi',
            'medication' => 'Tersembunyi', 'summary' => 'Tersembunyi', 'recommendation' => 'Terlihat pasien', 'internal_note' => null,
        ],
        'internalMuted' => true,
    ]);
    $page->assertSeeIn('label[for="internal_note"]', 'Catatan internal — tidak pernah terlihat pasien')
        ->assertSeeIn('label[for="complaint"]', 'Keluhan');
});

it('MED-02, D-165 [D-168 butir b]: dokter mengisi field lalu "Simpan" → toast "Catatan medis Siti Aminah berhasil disimpan.", nilai tersimpan dan tetap tampil', function () {
    [$doctorUser, $visit] = staffVisitFixture();
    test()->actingAs($doctorUser);

    $page = staffVisitPage($visit)
        ->assertSeeIn('@save-medical-record-button', 'Simpan')
        ->fill('#complaint', 'Gigi geraham kiri nyeri')
        ->fill('#internal_note', 'Pasien cemas, jelaskan pelan-pelan')
        ->press('@save-medical-record-button')
        ->assertSee('Catatan medis Siti Aminah berhasil disimpan.')
        ->assertValue('#complaint', 'Gigi geraham kiri nyeri')
        ->assertValue('#internal_note', 'Pasien cemas, jelaskan pelan-pelan')
        ->assertNoJavaScriptErrors();

    $record = MedicalRecord::query()->where('visit_id', $visit->id)->sole();
    expect($record)->complaint->toBe('Gigi geraham kiri nyeri')
        ->internal_note->toBe('Pasien cemas, jelaskan pelan-pelan')
        ->diagnosis->toBeNull()
        ->version->toBe(1);

    // Nilai berasal dari server setelah muat ulang.
    $page->refresh()->assertValue('#complaint', 'Gigi geraham kiri nyeri');
});

it('D-167, design/06 §4 [D-168 butir c]: asisten dalam scope melihat isi hanya-baca termasuk catatan internal, tanpa isian dan tanpa "Simpan"', function () {
    [, $visit, $doctor, $branch] = staffVisitFixture();
    MedicalRecord::factory()->create([
        'visit_id' => $visit->id, 'complaint' => 'Gigi geraham kiri nyeri', 'findings' => null,
        'diagnosis' => null, 'treatment' => null, 'medication' => null, 'summary' => null, 'recommendation' => null,
        'internal_note' => 'Catatan privat fiktif',
    ]);
    $assistant = User::factory()->assistantOf($doctor, $branch)->withCurrentConsent()->create();
    test()->actingAs($assistant);

    staffVisitPage($visit)
        ->assertSeeIn('@medical-record-value-complaint', 'Gigi geraham kiri nyeri')
        ->assertSeeIn('@medical-record-value-findings', '—')
        ->assertSeeIn('@medical-record-value-internal_note', 'Catatan privat fiktif')
        ->assertSeeIn('@medical-record-internal_note', 'Catatan internal — tidak pernah terlihat pasien')
        ->assertMissing('textarea')
        ->assertMissing('@save-medical-record-button')
        ->assertDontSee('Ajukan perubahan');
});

it('design/04 §2.1, design/07 §5 [D-168 butir i]: galat 422 nyata tampil di bawah field, aria-invalid/aria-describedby, fokus ke field, tanpa toast', function () {
    [$doctorUser, $visit] = staffVisitFixture();
    test()->actingAs($doctorUser);

    $page = staffVisitPage($visit);
    // Kontrak menerima semua teks (D-165 butir H): 422 dipicu dengan payload array untuk `complaint`.
    $page->script("() => { document.querySelector('#complaint').name = 'complaint[]'; }");
    $page->fill('#complaint', 'Isian salah bentuk')
        ->press('@save-medical-record-button')
        ->assertSeeIn('#complaint-error', 'Keluhan harus berupa teks.')
        ->assertAttribute('#complaint', 'aria-invalid', 'true')
        ->assertAttribute('#complaint', 'aria-describedby', 'complaint-error')
        ->assertScript('document.activeElement.id', 'complaint')
        ->assertDontSee('berhasil disimpan');

    $this->assertDatabaseCount('medical_records', 0);
});

it('08-testing §5A, design/07 §5, D-114: alur keyboard — Tab dari tab "Pemeriksaan" ke field pertama, fokus terlihat, Enter pada "Simpan" menyimpan', function () {
    [$doctorUser, $visit] = staffVisitFixture();
    test()->actingAs($doctorUser);

    $page = staffVisitPage($visit);

    $page->script("() => document.querySelector('[data-test=\"visit-tabs\"] a').focus()");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('[data-test="visit-tabs"] a', ['Tab'])
        ->assertScript('document.activeElement.id', 'complaint')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->type('#complaint', 'Gigi nyeri');
    $page->script("() => document.querySelector('#internal_note').focus()");
    $page->keys('#internal_note', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'save-medical-record-button')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@save-medical-record-button', ['Enter'])
        ->assertSee('Catatan medis Siti Aminah berhasil disimpan.');

    expect(MedicalRecord::query()->where('visit_id', $visit->id)->sole()->complaint)->toBe('Gigi nyeri');
});

it('NFR-01, design/03 §5/§7, design/04 §2.2 (K1): header, tab, kartu dan "Simpan" rapi di 390/768/1440 tanpa scroll horizontal; tombol penuh lebar di ponsel', function () {
    [$doctorUser, $visit] = staffVisitFixture();
    test()->actingAs($doctorUser);

    $page = visit("/staff/visits/{$visit->id}");

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent('@medical-record-complaint');

        $box = fn (string $selector) => $page->script("() => { const r = document.querySelector('{$selector}').getBoundingClientRect(); return [Math.round(r.left), Math.round(r.width), Math.round(r.height)]; }");
        [, $buttonWidth, $buttonHeight] = $box('[data-test="save-medical-record-button"]');
        [$complaintLeft] = $box('[data-test="medical-record-complaint"]');
        [$findingsLeft] = $box('[data-test="medical-record-findings"]');

        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}")
            ->and($buttonHeight)->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            // design/04 §2.2: form satu kolom di semua lebar.
            ->and($findingsLeft)->toBe($complaintLeft, "lebar {$width}");

        if ($width < 768) {
            $page->assertSeeIn('@visit-patient-name', 'Siti Aminah');
            expect($buttonWidth)->toBeGreaterThan($width - 120, "lebar {$width}");
        } else {
            expect($buttonWidth)->toBeLessThan(200, "lebar {$width}");
        }
    }
});
