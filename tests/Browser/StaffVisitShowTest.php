<?php

use App\Enums\ChangeRequestStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalEditDelegation;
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

it('design/06 §4, design/03 §5/§7 [D-168 butir a/h; harapan tab diubah atas izin D-180 h, D-183 f, D-187 g dan D-190 f]: header objek kunjungan, breadcrumb "Beranda › Kunjungan", tab "Pemeriksaan" aktif + "Odontogram" + "Lampiran" + "Kontrol" + "Visibilitas"; harapan "tanpa Cetak PDF" dihapus atas izin D-193 (tombol ditambah MT-T6.10-01)', function () {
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
        ->assertScript('[...document.querySelectorAll(\'[data-test="visit-tabs"] a\')].map((a) => a.textContent).join("|")', 'Pemeriksaan|Odontogram|Lampiran|Kontrol|Visibilitas');
});

it('ODONTO-09, design/06 §4, design/04 §1, design/07 §2, D-114 [D-193 f] (K1): "Cetak PDF" tombol sekunder di kanan header (ponsel: baris sendiri penuh lebar), tautan PDF di tab baru, tanpa scroll horizontal, fokus terlihat, urutan Tab header → tab', function () {
    [$doctorUser, $visit] = staffVisitFixture();
    test()->actingAs($doctorUser);

    $page = visit("/staff/visits/{$visit->id}");
    $box = fn (string $selector) => $page->script("() => { const r = document.querySelector('{$selector}').getBoundingClientRect(); return [Math.round(r.left), Math.round(r.top), Math.round(r.right), Math.round(r.bottom), Math.round(r.width), Math.round(r.height)]; }");

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertSeeIn('@visit-print-button', 'Cetak PDF')
            ->assertAttribute('@visit-print-button', 'href', "/staff/visits/{$visit->id}/summary.pdf")
            ->assertAttribute('@visit-print-button', 'target', '_blank')
            ->assertAttribute('@visit-print-button', 'rel', 'noopener');
        [, $buttonTop, $buttonRight, , $buttonWidth, $buttonHeight] = $box('[data-test="visit-print-button"]');
        [, $headerTop, $headerRight] = $box('[data-test="visit-detail-header"]');
        [, , , $metaBottom] = $box('[data-test="visit-meta"]');

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}")
            ->and($buttonHeight)->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}");

        if ($width < 640) {
            // Ponsel: di bawah meta, penuh lebar.
            expect($buttonTop)->toBeGreaterThanOrEqual($metaBottom, "lebar {$width}")->and($buttonWidth)->toBeGreaterThan($width - 120, "lebar {$width}");
        } else {
            // Tablet/desktop: rata kanan header, sejajar baris judul (bukan di bawah meta).
            expect($buttonRight)->toBe($headerRight, "lebar {$width}")->and($buttonTop)->toBeLessThan($metaBottom, "lebar {$width}")
                ->and($buttonTop - $headerTop)->toBeLessThan(8, "lebar {$width}")->and($buttonWidth)->toBeLessThan(200, "lebar {$width}");
        }
    }

    // Sekunder (outline), bukan tombol utama: latar berbeda dari "Simpan" (primary) dan bergaris.
    $primaryBackground = $page->script('() => getComputedStyle(document.querySelector(\'[data-test="save-medical-record-button"]\')).backgroundColor');
    expect($page->script('() => getComputedStyle(document.querySelector(\'[data-test="visit-print-button"]\')).backgroundColor'))->not->toBe($primaryBackground)
        ->and($page->script('() => getComputedStyle(document.querySelector(\'[data-test="visit-print-button"]\')).borderTopWidth'))->toBe('1px');

    // Keyboard (design/07 §5, D-114): fokus terlihat, Tab berikutnya ke tab "Pemeriksaan".
    $page->script("() => document.querySelector('[data-test=\"visit-print-button\"]').focus()");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@visit-print-button', ['Tab'])->assertScript('document.activeElement.textContent', 'Pemeriksaan');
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

it('D-167, design/06 §4 [D-168 butir c; fixture diubah atas izin D-177 → kasus a3]: asisten dalam scope pada kunjungan tanpa catatan medis melihat isi hanya-baca "—" termasuk kartu catatan internal, tanpa isian, tanpa "Simpan" dan tanpa "Ajukan perubahan"', function () {
    [, $visit, $doctor, $branch] = staffVisitFixture();
    // D-176 f: tanpa record `can.request_change=false` (pengajuan D-175 perlu record) → tetap hanya-baca (D-177 a3).
    $assistant = User::factory()->assistantOf($doctor, $branch)->withCurrentConsent()->create();
    test()->actingAs($assistant);

    staffVisitPage($visit)
        ->assertSeeIn('@medical-record-value-complaint', '—')
        ->assertSeeIn('@medical-record-value-findings', '—')
        ->assertSeeIn('@medical-record-value-internal_note', '—')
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

it('08-testing §5A, design/07 §5, D-114 [langkah tab Odontogram ditambah atas izin D-180]: alur keyboard — Tab dari tab "Pemeriksaan" lewat tab "Odontogram" ke field pertama, fokus terlihat, Enter pada "Simpan" menyimpan', function () {
    [$doctorUser, $visit] = staffVisitFixture();
    test()->actingAs($doctorUser);

    $page = staffVisitPage($visit);

    $page->script("() => document.querySelector('[data-test=\"visit-tabs\"] a[aria-current=\"page\"]').focus()");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('[data-test="visit-tabs"] a[aria-current="page"]', ['Tab'])
        ->assertScript('document.activeElement.textContent', 'Odontogram')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('[data-test="visit-tabs"] li:last-child a', ['Tab'])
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

/**
 * MT-T6.4-02 bagian B (D-177): asisten mengajukan perubahan. Catatan medis aktif versi 1 berisi keluhan dan catatan
 * internal; asisten "Sari Asisten" dalam scope dokter kunjungan.
 *
 * @return array{0: Visit, 1: User, 2: MedicalRecord}
 */
function changeRequestVisitFixture(): array
{
    [, $visit, $doctor, $branch] = staffVisitFixture();
    $record = MedicalRecord::factory()->create([
        'visit_id' => $visit->id, 'complaint' => 'Gigi geraham kiri nyeri', 'findings' => null, 'diagnosis' => null,
        'treatment' => null, 'medication' => null, 'summary' => null, 'recommendation' => null,
        'internal_note' => 'Catatan privat fiktif', 'version' => 1,
    ]);
    $assistant = User::factory()->assistantOf($doctor, $branch)->withCurrentConsent()->create(['name' => 'Sari Asisten']);
    test()->actingAs($assistant);

    return [$visit, $assistant, $record];
}

it('MED-04, D-167, design/06 §4, D-177 a1: asisten tanpa delegasi — form terisi catatan aktif termasuk catatan internal, alert info, satu tombol utama "Ajukan perubahan", tanpa "Simpan"', function () {
    [$visit] = changeRequestVisitFixture();

    staffVisitPage($visit)
        ->assertValue('#complaint', 'Gigi geraham kiri nyeri')
        ->assertValue('#internal_note', 'Catatan privat fiktif')
        ->assertValue('#findings', '')
        ->assertSeeIn('@request-change-info', 'Perubahan perlu persetujuan dokter.')
        ->assertAttribute('@request-change-info', 'role', 'status')
        ->assertSeeIn('@request-change-button', 'Ajukan perubahan')
        ->assertMissing('@save-medical-record-button')
        ->assertMissing('@change-request-conflict-alert');
});

it('MED-04, D-175, D-177 a1: tanpa perubahan → alert danger tanpa dialog; ubah field → dialog chip field berubah → alasan wajib (galat + fokus) → toast, permintaan Pending hanya field berubah, catatan aktif tetap', function () {
    [$visit, $assistant, $record] = changeRequestVisitFixture();

    $page = staffVisitPage($visit);
    $page->press('@request-change-button')
        ->assertSeeIn('@request-change-empty', 'Tidak ada perubahan catatan medis yang diajukan.')
        ->assertMissing('@request-change-dialog');

    $page->fill('#complaint', 'Gigi nyeri saat minum dingin')
        ->press('@request-change-button')
        ->assertSeeIn('[data-test="request-change-dialog"] h2', 'Ajukan perubahan catatan medis Siti Aminah?')
        ->assertSeeIn('@request-change-fields', 'Keluhan')
        ->assertDontSeeIn('@request-change-fields', 'Catatan internal')
        ->assertScript('document.activeElement.id', 'reason')
        ->press('@confirm-request-change-button')
        ->assertSeeIn('#reason-error', 'Alasan wajib diisi.')
        ->assertScript('document.activeElement.id', 'reason')
        ->fill('#reason', 'Pasien menyebut keluhan tambahan.')
        ->press('@confirm-request-change-button')
        ->assertSee('Permintaan perubahan catatan medis untuk Siti Aminah berhasil diajukan.')
        ->assertMissing('@request-change-dialog')
        ->assertValue('#complaint', 'Gigi geraham kiri nyeri')
        ->assertNoJavaScriptErrors();

    $request = MedicalChangeRequest::query()->sole();
    expect($request->status)->toBe(ChangeRequestStatus::Pending)
        ->and($request->requested_by_user_id)->toBe($assistant->id)
        ->and($request->proposed_values)->toBe(['complaint' => 'Gigi nyeri saat minum dingin'])
        ->and($request->reason)->toBe('Pasien menyebut keluhan tambahan.')
        ->and($record->refresh()->complaint)->toBe('Gigi geraham kiri nyeri')
        ->and($record->version)->toBe(1);
});

it('D-175, D-176 f, D-177 a2: asisten berdelegasi — "Simpan" utama + "Ajukan perubahan" outline tanpa alert info; diff tercakup delegasi → 422 tampil di dialog; catatan internal → toast', function () {
    [$visit, $assistant] = changeRequestVisitFixture();
    MedicalEditDelegation::factory()->create([
        'doctor_id' => $visit->doctor_id, 'branch_id' => $visit->branch_id, 'assistant_user_id' => $assistant->id,
        'allowed_fields' => ['complaint'],
    ]);

    $page = staffVisitPage($visit)
        ->assertSeeIn('@save-medical-record-button', 'Simpan')
        ->assertSeeIn('@request-change-button', 'Ajukan perubahan')
        ->assertMissing('@request-change-info');
    $page->fill('#complaint', 'Gigi nyeri saat minum dingin')
        ->press('@request-change-button')
        ->fill('#reason', 'Tambahan.')
        ->press('@confirm-request-change-button')
        ->assertSeeIn('@request-change-error', 'Semua perubahan ini sudah tercakup delegasi. Silakan simpan catatan medis langsung.')
        ->assertAttribute('@request-change-error', 'role', 'alert')
        ->assertPresent('@request-change-dialog');
    expect(MedicalChangeRequest::query()->count())->toBe(0);

    $page->refresh()
        ->fill('#internal_note', 'Pasien cemas, jelaskan pelan-pelan')
        ->press('@request-change-button')
        ->assertSeeIn('@request-change-fields', 'Catatan internal')
        ->fill('#reason', 'Catatan untuk dokter.')
        ->press('@confirm-request-change-button')
        ->assertSee('Permintaan perubahan catatan medis untuk Siti Aminah berhasil diajukan.')
        ->assertNoJavaScriptErrors();
    expect(MedicalChangeRequest::query()->sole()->proposed_values)->toBe(['internal_note' => 'Pasien cemas, jelaskan pelan-pelan']);
});

it('PRD §7.4, design/06 §4 (konflik versi → alert danger), D-176, D-177 a4: permintaan terakhir Konflik → alert danger; hilang setelah mengajukan ulang', function () {
    [$visit, $assistant, $record] = changeRequestVisitFixture();
    MedicalChangeRequest::factory()->create([
        'medical_record_id' => $record->id, 'requested_by_user_id' => $assistant->id, 'base_version' => 1,
        'status' => ChangeRequestStatus::Conflict, 'reviewed_at' => now(), 'created_at' => now()->subHour(),
    ]);

    staffVisitPage($visit)
        ->assertSeeIn('@change-request-conflict-alert', 'Permintaan perubahan konflik')
        ->assertSeeIn('@change-request-conflict-alert', 'Permintaan perubahan catatan medis untuk Siti Aminah mengalami konflik. Silakan ajukan ulang berdasarkan catatan terbaru.')
        ->assertAttribute('@change-request-conflict-alert', 'role', 'alert')
        ->fill('#complaint', 'Gigi nyeri saat minum dingin')
        ->press('@request-change-button')
        ->fill('#reason', 'Ajukan ulang.')
        ->press('@confirm-request-change-button')
        ->assertSee('Permintaan perubahan catatan medis untuk Siti Aminah berhasil diajukan.')
        ->assertMissing('@change-request-conflict-alert')
        ->assertNoJavaScriptErrors();
});

it('08-testing §5A, design/07 §5, D-114, D-177 a1: keyboard asisten — Tab ke "Ajukan perubahan", Enter membuka dialog dengan fokus di Alasan, Esc menutup dan fokus kembali ke tombol bercincin fokus', function () {
    [$visit] = changeRequestVisitFixture();

    $page = staffVisitPage($visit);
    $page->type('#complaint', ' bertambah');
    $page->script("() => document.querySelector('#internal_note').focus()");
    $page->keys('#internal_note', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'request-change-button')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@request-change-button', ['Enter'])
        ->assertPresent('@request-change-dialog')
        ->assertScript('document.activeElement.id', 'reason')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        // Escape yang ditekan saat dialog masih beranimasi tidak menutupnya (pola AppointmentApprovalFlowTest, D-111 b).
        ->assertScript('document.querySelector(\'[data-test="request-change-dialog"]\').getAnimations().length === 0', true);
    $page->keys('#reason', ['Escape'])
        ->assertMissing('@request-change-dialog')
        ->assertScript('document.activeElement.dataset.test', 'request-change-button')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    expect(MedicalChangeRequest::query()->count())->toBe(0);
});

it('NFR-01, design/04 §2.2/§8.1 (K1), D-177 a1: tampilan asisten — alert, "Ajukan perubahan" dan dialog rapi di 390/768/1440 tanpa scroll horizontal; tombol penuh lebar di ponsel', function () {
    [$visit] = changeRequestVisitFixture();

    $page = visit("/staff/visits/{$visit->id}");

    foreach ([390, 768, 1440] as $width) {
        // refresh() menutup dialog dan mengosongkan isian dari lebar sebelumnya.
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent('@request-change-info');

        $button = $page->script("() => { const r = document.querySelector('[data-test=\"request-change-button\"]').getBoundingClientRect(); return [Math.round(r.width), Math.round(r.height)]; }");
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}")
            ->and($button[1])->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}");
        if ($width < 768) {
            expect($button[0])->toBeGreaterThan($width - 120, "lebar {$width}");
        }

        $page->fill('#complaint', 'Gigi nyeri saat minum dingin')->press('@request-change-button')->assertPresent('@request-change-dialog')
            ->assertScript('(() => { const r = document.querySelector(\'[data-test="request-change-dialog"]\').getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth + 1; })()', true);
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}")
            ->and($page->script('() => document.querySelector(\'[data-test="confirm-request-change-button"]\').offsetHeight'))->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}");
    }
});

it('ACCESS-12, MED-11, TC-51, design/06 §4 [D-191 b/e, D-192 e/f], D-289: dokter melihat "Riwayat kunjungan dari dokter lain" di tab Pemeriksaan (tanggal zona cabang, dokter, cabang) dan membukanya; asisten dan dokter tanpa riwayat lain tidak melihat kartunya', function () {
    [$doctorUser, $visit, $doctor, $branch] = staffVisitFixture();
    $otherUser = User::factory()->doctor()->create();
    $other = $otherUser->doctor()->sole();
    $other->update(['display_name' => 'drg. Budi']);
    $east = Branch::factory()->create(['name' => 'Cabang Timur', 'timezone' => 'Asia/Makassar']);
    $session = AppointmentSession::factory()->create(['doctor_id' => $other->id, 'branch_id' => $east->id]);
    // 17.30 UTC 30 Sep = 01.30 WITA 1 Okt: tanggal mengikuti zona cabang kunjungan itu.
    $otherVisit = Visit::factory()->create([
        'appointment_id' => Appointment::factory()->create(['patient_id' => $visit->patient_id, 'appointment_session_id' => $session->id])->id,
        'started_at' => '2036-09-30 17:30:00',
    ]);
    test()->actingAs($doctorUser);

    $page = staffVisitPage($visit)
        ->assertSeeIn('[data-test="visit-history"] h2', 'Riwayat kunjungan dari dokter lain')
        ->assertSeeIn("@visit-history-{$otherVisit->id}", 'Rabu, 1 Oktober 2036')
        // D-289: dokter dan cabang kini dua sel tabel (dulu satu baris "drg. Budi · Cabang Timur").
        ->assertSeeIn("[data-test=\"visit-history-{$otherVisit->id}\"] td:nth-child(2)", 'drg. Budi')
        ->assertSeeIn("[data-test=\"visit-history-{$otherVisit->id}\"] td:nth-child(3)", 'Cabang Timur');
    // Kartu riwayat sesudah isi pemeriksaan (D-192 e).
    expect($page->script('() => !!(document.querySelector(\'[data-test="medical-record-internal_note"]\').compareDocumentPosition(document.querySelector(\'[data-test="visit-history"]\')) & Node.DOCUMENT_POSITION_FOLLOWING)'))->toBeTrue();

    $page->click("[data-test=\"visit-history-{$otherVisit->id}\"] a")->assertPathIs("/staff/visits/{$otherVisit->id}")
        ->assertSeeIn('@visit-meta', 'drg. Budi · Cabang Timur');
    $page->click('[data-test="visit-tabs"] a:has-text("Odontogram")')->assertMissing('@visit-history');

    test()->actingAs(User::factory()->assistantOf($doctor, $branch)->withCurrentConsent()->create());
    staffVisitPage($visit)->assertPresent('@medical-record-internal_note')->assertMissing('@visit-history');
});
