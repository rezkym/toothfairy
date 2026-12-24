<?php

use App\Enums\ChangeRequestStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalRecord;
use App\Models\OdontogramEntry;
use App\Models\Patient;
use App\Models\ToothCondition;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\ToothConditionSeeder;

/**
 * ODONTO-01..06, ODONTO-08, D-12; tab Odontogram `staff/visits/show` (domains/07-odontogram/ui.md §2.1, §3) — MT-T6.5-02, D-180:
 * tab ber-URL `?tab=odontogram` (design/03-layout-navigation-tab.md §Tab ber-URL), empat kuadran FDI + pengalih Permanen/Susu/Campuran, tombol gigi
 * ber-`aria-label`, singkatan + teks lengkap saat hover/fokus (keputusan user D-180 b), legenda "Keterangan", kondisi
 * terakhir sebagai titik awal, dokter/asisten berdelegasi "Simpan" → toast, asisten tanpa delegasi "Ajukan perubahan"
 * lewat dialog D-177, galat 422 kondisi nonaktif, keyboard D-114 (panah kiri/kanan), K1 390/768/1440 (ponsel: grafik
 * bergulir di bingkainya sendiri). Kontrak HTTP (props, izin, validasi, audit) sudah dibuktikan
 * `tests/Feature/Odontogram/*`; isi komponen per elemen di Vitest `resources/js/components/odontogram/*.test.tsx`: tidak
 * diulang di sini (06-testing-pola-browser.md §Kapan Browser dipakai [D-111]).
 *
 * Ditulis ulang [D-254 a, MT-T12.6-03]: dialog kondisi gigi diganti layar detail gigi (D-252; alur bertingkat laporan
 * eksperimen `exp-odo/LAPORAN.md` R1–R4): klik gigi → layar detail "Gigi n" → kelompok kondisi → kondisi → permukaan
 * (+ catatan) → "Terapkan" (hanya draf, belum ke server) → "Kembali ke grafik".
 */

/**
 * Dokter "drg. Rina" di Cabang Utama (WIB); kunjungan "Siti Aminah" 10 Nov 2036 + kunjungan sebelumnya 3 Nov 2036 (dokter
 * dan cabang sama) tempat gigi 46 tercatat Goyang. Kondisi = seed domains/07-odontogram/spec.md §6.7.
 *
 * @return array{0: User, 1: Visit, 2: Visit}
 */
function odontogramVisitFixture(): array
{
    test()->seed(ToothConditionSeeder::class);
    $doctorUser = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Rina Wijaya']);
    $doctor = $doctorUser->doctor()->sole();
    $doctor->update(['display_name' => 'drg. Rina']);
    $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $patient = Patient::factory()->create(['name' => 'Siti Aminah', 'medical_record_number' => 'RM-2036-00001']);
    $visitAt = fn (string $startedAt): Visit => Visit::factory()->create([
        'appointment_id' => Appointment::factory()->create(['patient_id' => $patient->id, 'appointment_session_id' => $session->id])->id,
        'started_at' => $startedAt,
    ]);
    $previous = $visitAt('2036-11-03 03:00:00');
    $visit = $visitAt('2036-11-10 03:00:00');
    OdontogramEntry::factory()->create([
        'visit_id' => $previous->id, 'tooth_number' => 46, 'surface' => null,
        'tooth_condition_id' => odontogramCondition('mobile')->id, 'recorded_by_user_id' => $doctorUser->id,
    ]);

    return [$doctorUser, $visit, $previous];
}

function odontogramCondition(string $code): ToothCondition
{
    return ToothCondition::query()->where('code', $code)->sole();
}

function odontogramTab(Visit $visit, int $width = 1440): mixed
{
    return visit("/staff/visits/{$visit->id}?tab=odontogram")->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

/** Asisten "Sari Asisten" dalam scope dokter kunjungan; catatan medis sudah ada (syarat `can.request_change`, D-175/D-176). */
function odontogramAssistant(Visit $visit): User
{
    MedicalRecord::factory()->create(['visit_id' => $visit->id, 'complaint' => 'Gigi goyang', 'version' => 1]);

    return User::factory()->assistantOf($visit->doctor, $visit->branch)->withCurrentConsent()->create(['name' => 'Sari Asisten']);
}

/**
 * Layar detail gigi (D-252, LAPORAN eksperimen R2/R4): klik gigi → judul "Gigi n" → [kelompok kondisi →] kartu kondisi →
 * kotak permukaan (+ "Catatan") → "Terapkan" (draf, belum ke server) → "Kembali ke grafik". Kelompok berisi satu kondisi
 * (Sehat/normal) langsung berupa kartu kondisi di tingkat pertama, dan bawaan cakupannya "Seluruh gigi" (R4 §2.7), jadi
 * `$surfaces` kosong.
 *
 * @param  list<string>  $surfaces  kunci permukaan (`ToothSurface`/`AdditionalToothSurface`), mis. `occlusal`
 */
function applyToothCondition(mixed $page, int $tooth, ?string $group, string $condition, array $surfaces = [], ?string $note = null): mixed
{
    $page->click("@tooth-{$tooth}")
        ->assertSeeIn('[data-test="tooth-detail"] h3', "Gigi {$tooth}");
    if ($group !== null) {
        $page->click("@condition-group-{$group}");
    }
    $page->click("[data-test=\"tooth-inspector\"] label:has-text(\"{$condition}\")");
    foreach ($surfaces as $surface) {
        $page->click("@surface-{$surface}");
    }
    if ($note !== null) {
        $page->fill('#tooth-note', $note);
    }

    return $page->press('@apply-tooth-condition-button')->press('@tooth-detail-back')->assertMissing('@tooth-detail');
}

/** @return list<array{int, string|null, string, string|null}> */
function storedOdontogram(Visit $visit): array
{
    return OdontogramEntry::query()->active()->where('visit_id', $visit->id)->with('toothCondition')->orderBy('tooth_number')->get()
        ->map(fn (OdontogramEntry $entry): array => [$entry->tooth_number, $entry->surface?->value, $entry->toothCondition->code, $entry->note])
        ->all();
}

it('domains/07-odontogram/ui.md §2.1, §3, design/03-layout-navigation-tab.md §Tab ber-URL, ODONTO-01 [D-180 a/b/g]: tab "Odontogram" ber-URL, empat kuadran, pengalih Permanen/Susu/Campuran, legenda "Keterangan"', function () {
    [$doctorUser, $visit] = odontogramVisitFixture();
    test()->actingAs($doctorUser);

    $page = visit("/staff/visits/{$visit->id}")->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertSeeIn('[data-test="visit-tabs"] a[aria-current="page"]', 'Pemeriksaan')
        ->click('[data-test="visit-tabs"] a:has-text("Odontogram")')
        ->assertSeeIn('[data-test="visit-tabs"] a[aria-current="page"]', 'Odontogram')
        ->assertScript('window.location.search', '?tab=odontogram')
        ->assertMissing('@medical-record-form')
        ->assertScript('[...document.querySelectorAll(\'[data-test="odontogram-chart"] [role="group"]\')].map((g) => g.getAttribute("aria-label")).join("|")', 'Rahang atas kanan|Rahang atas kiri|Rahang bawah kanan|Rahang bawah kiri')
        ->assertCount('[data-test^="tooth-"][aria-label^="Gigi "]', 32)
        ->assertAttribute('@tooth-36', 'aria-label', 'Gigi 36, belum ada kondisi')
        ->assertSeeIn('[data-test="odontogram-legend"] h3', 'Keterangan')
        ->assertCount('[data-test="odontogram-legend"] li', 15)
        ->assertSeeIn('@odontogram-legend', 'CAR')
        ->assertSeeIn('@odontogram-legend', 'Karies (berlubang)');

    $page->click('[data-test="odontogram-mode"] button:has-text("Susu")')
        ->assertCount('[data-test^="tooth-"][aria-label^="Gigi "]', 20)
        ->assertPresent('@tooth-55')
        ->click('[data-test="odontogram-mode"] button:has-text("Campuran")')
        ->assertCount('[data-test^="tooth-"][aria-label^="Gigi "]', 52);

    // Tombol Kembali browser memulihkan tab pertama (design/03-layout-navigation-tab.md §Tab ber-URL).
    $page->back()->assertSeeIn('[data-test="visit-tabs"] a[aria-current="page"]', 'Pemeriksaan');
});

it('ODONTO-02..05, PRD ODONTO-04, D-178, D-180 b/c, D-252: dokter — kondisi terakhir jadi titik awal, hover = teks lengkap, layar detail gigi, "Simpan" → toast, entri tersimpan', function () {
    [$doctorUser, $visit] = odontogramVisitFixture();
    test()->actingAs($doctorUser);

    $page = odontogramTab($visit)
        ->assertSeeIn('@odontogram-starting-point', 'Grafik menampilkan kondisi terakhir dari kunjungan sebelumnya sebagai titik awal.')
        ->assertSeeIn('@tooth-46', 'GYG')
        ->assertAttribute('@tooth-46', 'aria-label', 'Gigi 46, Goyang, seluruh gigi')
        ->assertSeeIn('@odontogram-entry-46-whole', 'Kondisi terakhir · Senin, 3 November 2036')
        ->assertSeeIn('@save-odontogram-button', 'Simpan');

    // Keputusan user D-180 b: hover menampilkan teks lengkap tanpa menggeser gigi lain.
    $before = $page->script('() => document.querySelector(\'[data-test="tooth-47"]\').getBoundingClientRect().left');
    $page->hover('@tooth-46')
        ->assertSeeIn('[data-slot="tooltip-content"]', 'Goyang · Seluruh gigi');
    expect($page->script('() => document.querySelector(\'[data-test="tooth-47"]\').getBoundingClientRect().left'))->toBe($before);

    applyToothCondition($page, 36, 'pathology', 'Karies (berlubang)', ['occlusal'], 'Lubang kecil')
        ->assertSeeIn('@tooth-36', 'CAR')
        ->assertSeeIn('@odontogram-dirty', 'Ada perubahan yang belum disimpan.')
        ->press('@save-odontogram-button')
        ->assertSee('Odontogram Siti Aminah berhasil disimpan.')
        ->assertMissing('@odontogram-starting-point')
        ->assertMissing('@odontogram-dirty')
        ->assertNoJavaScriptErrors();

    expect(storedOdontogram($visit))->toBe([[36, 'occlusal', 'caries', 'Lubang kecil'], [46, null, 'mobile', null]]);
});

it('D-178 (temuan kondisi nonaktif), design/04-components/05-overlays-feedback.md §7, D-180 e: entri berkondisi nonaktif → alert warning + badge; "Simpan" → galat 422 di baris, tanpa toast, data tetap', function () {
    [$doctorUser, $visit] = odontogramVisitFixture();
    $fracture = odontogramCondition('fracture');
    OdontogramEntry::factory()->create([
        'visit_id' => $visit->id, 'tooth_number' => 21, 'surface' => 'mesial', 'tooth_condition_id' => $fracture->id,
        'recorded_by_user_id' => $doctorUser->id,
    ]);
    $fracture->update(['is_active' => false]);
    test()->actingAs($doctorUser);

    odontogramTab($visit)
        ->assertSeeIn('@odontogram-inactive', 'Kondisi Fraktur pada gigi 21 sudah tidak tersedia. Ganti kondisinya sebelum menyimpan.')
        ->assertSeeIn('@odontogram-entry-21-mesial', 'Tidak tersedia')
        ->press('@save-odontogram-button')
        ->assertSeeIn('@odontogram-entry-21-mesial-error', 'Kondisi gigi yang dipilih tidak tersedia.')
        ->assertAttribute('@odontogram-error', 'role', 'alert')
        ->assertDontSee('berhasil disimpan')
        ->assertScript('document.activeElement.dataset.test', 'tooth-21');

    expect(storedOdontogram($visit))->toBe([[21, 'mesial', 'fracture', null]]);
});

it('ODONTO-06, MED-04, domains/07-odontogram/ui.md §2.1, D-175, D-177, D-180 f, D-252: asisten tanpa delegasi — alert info, "Ajukan perubahan" (tanpa perubahan → alert), dialog alasan chip "Odontogram" → toast, permintaan Pending berisi daftar lengkap', function () {
    [, $visit] = odontogramVisitFixture();
    test()->actingAs(odontogramAssistant($visit));

    $page = odontogramTab($visit)
        ->assertSeeIn('@request-change-info', 'Perubahan perlu persetujuan dokter.')
        ->assertMissing('@save-odontogram-button')
        ->assertSeeIn('@odontogram-request-change-button', 'Ajukan perubahan');
    // Titik awal dari kondisi terakhir sudah berbeda dari entri kunjungan (kosong); kosongkan dulu agar sama.
    // Kartu "Kosongkan" di layar detail (LAPORAN R1 §2 "Reset", R2 temuan 4) menghapus entri gigi dari draf.
    $page->click('@tooth-46')->press('@reset-tooth-card')->press('@tooth-detail-back')->assertMissing('@tooth-detail')
        ->press('@odontogram-request-change-button')
        ->assertSeeIn('@odontogram-request-empty', 'Tidak ada perubahan odontogram yang diajukan.')
        ->assertMissing('@request-change-dialog');

    applyToothCondition($page, 11, null, 'Sehat/normal')
        ->press('@odontogram-request-change-button')
        ->assertSeeIn('@request-change-fields', 'Odontogram')
        ->fill('#reason', 'Gigi 11 diperiksa ulang.')
        ->press('@confirm-request-change-button')
        ->assertSee('Permintaan perubahan catatan medis untuk Siti Aminah berhasil diajukan.')
        ->assertMissing('@request-change-dialog')
        ->assertNoJavaScriptErrors();

    $request = MedicalChangeRequest::query()->sole();
    expect($request->status)->toBe(ChangeRequestStatus::Pending)
        ->and($request->proposed_values)->toEqual(['odontogram' => [
            ['tooth_number' => 11, 'surface' => null, 'tooth_condition_id' => odontogramCondition('healthy')->id, 'note' => null],
        ]])
        ->and(storedOdontogram($visit))->toBe([]);
});

it('ODONTO-06, D-178 (delegasi odontogram), D-180 f, D-252: asisten berdelegasi odontogram — "Simpan" tanpa "Ajukan perubahan" → toast, entri tersimpan', function () {
    [, $visit] = odontogramVisitFixture();
    $assistant = odontogramAssistant($visit);
    MedicalEditDelegation::factory()->create([
        'doctor_id' => $visit->doctor_id, 'branch_id' => $visit->branch_id, 'assistant_user_id' => $assistant->id,
        'allowed_fields' => ['odontogram'],
    ]);
    test()->actingAs($assistant);

    $page = odontogramTab($visit)
        ->assertMissing('@odontogram-request-change-button')
        ->assertMissing('@request-change-info');
    applyToothCondition($page, 16, 'restoration', 'TMB Tambalan', ['buccal'])
        ->press('@save-odontogram-button')
        ->assertSee('Odontogram Siti Aminah berhasil disimpan.');

    expect(storedOdontogram($visit))->toBe([[16, 'buccal', 'filling', null], [46, null, 'mobile', null]]);
});

it('domains/07-odontogram/tests.md §2.2, domains/07-odontogram/ui.md §3, design/06-accessibility.md §Tabel, kontrol, dan pemilih tanggal, D-114, D-180 a/b, D-252: keyboard — Tab ke gigi pertama, panah kanan/kiri berpindah gigi, fokus = teks lengkap, Enter membuka layar detail gigi, Esc kembali ke grafik dan mengembalikan fokus ke gigi', function () {
    [$doctorUser, $visit] = odontogramVisitFixture();
    test()->actingAs($doctorUser);

    $page = odontogramTab($visit);
    $page->script('() => document.querySelector(\'[data-test="odontogram-mode"] [data-state="on"]\').focus()');
    $page->keys('[data-test="odontogram-mode"] [data-state="on"]', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'tooth-18')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@tooth-18', ['ArrowRight'])
        ->assertScript('document.activeElement.dataset.test', 'tooth-17')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->assertSeeIn('[data-slot="tooltip-content"]', 'Gigi 17');
    $page->keys('@tooth-17', ['ArrowLeft'])
        ->assertScript('document.activeElement.dataset.test', 'tooth-18');
    $page->keys('@tooth-18', ['Enter'])
        ->assertSeeIn('[data-test="tooth-detail"] h3', 'Gigi 18')
        // Peralihan ke layar detail selesai bila fokus sudah berada di dalamnya (analog tunggu animasi dialog, D-111 b).
        ->assertScript('document.activeElement.closest(\'[data-test="tooth-detail"]\') !== null', true);
    $page->keys('@tooth-detail-back', ['Escape'])
        ->assertMissing('@tooth-detail')
        ->assertScript('document.activeElement.dataset.test', 'tooth-18')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

/**
 * Ukuran tombol gigi di grafik (ditulis ulang D-254 a, keputusan orchestrator berdasarkan D-252): tombol selebar gigi
 * (LAPORAN eksperimen R3 butir 1, R3c butir 5) menggantikan tombol tetap 44×44/40×40. Batas: ponsel lebar dan tinggi ≥ 44
 * (design/06-accessibility.md §Tabel, kontrol, dan pemilih tanggal); tablet/desktop tinggi ≥ 40 dan lebar ≥ 24 (WCAG 2.2 butir 2.5.8 Target Size Minimum).
 */
it('ODONTO-08, NFR-01, domains/07-odontogram/ui.md §3, design/03-layout-navigation-tab.md §7 (K1) [D-252, D-254 a]: 390 grafik bergulir di bingkainya sendiri tanpa scroll halaman, gigi ≥ 44×44; 768/1440 tanpa gulir, gigi tinggi ≥ 40 dan lebar ≥ 24; "Simpan" penuh lebar ponsel', function () {
    [$doctorUser, $visit] = odontogramVisitFixture();
    test()->actingAs($doctorUser);

    $page = visit("/staff/visits/{$visit->id}?tab=odontogram");

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent('@tooth-36');

        $state = $page->script(<<<'JS'
            () => {
                const frame = document.querySelector('[data-test="odontogram-chart"]');
                const tooth = document.querySelector('[data-test="tooth-36"]').getBoundingClientRect();
                const save = document.querySelector('[data-test="save-odontogram-button"]').getBoundingClientRect();
                return {
                    pageScroll: document.documentElement.scrollWidth > window.innerWidth,
                    frameScroll: frame.scrollWidth > frame.clientWidth,
                    frameInside: frame.getBoundingClientRect().right <= window.innerWidth,
                    tooth: [Math.round(tooth.width), Math.round(tooth.height)],
                    save: [Math.round(save.width), Math.round(save.height)],
                };
            }
            JS);

        $size = $width < 768 ? 44 : 40;
        $minWidth = $width < 768 ? 44 : 24;
        expect($state['pageScroll'])->toBeFalse("lebar {$width}")
            ->and($state['frameInside'])->toBeTrue("lebar {$width}")
            ->and($state['frameScroll'])->toBe($width < 768, "lebar {$width}")
            ->and($state['tooth'][0])->toBeGreaterThanOrEqual($minWidth, "lebar {$width} lebar gigi")
            ->and($state['tooth'][1])->toBeGreaterThanOrEqual($size, "lebar {$width} tinggi gigi")
            ->and($state['save'][1])->toBeGreaterThanOrEqual($size, "lebar {$width}");
        if ($width < 768) {
            expect($state['save'][0])->toBeGreaterThan($width - 120, "lebar {$width}");
        }
    }
});

/**
 * Penanda warna kondisi (ditulis ulang D-254 a, keputusan orchestrator): bentuk garis 4px di tepi bawah diganti titik di
 * chip singkatan oleh D-252; yang dikunci hanya arti D-228 (warna kondisi yang singkatannya tampil pertama, aria-hidden,
 * singkatan tetap penanda utama, kotak warna di legenda). Ukuran titik tidak dikunci (tidak ada angka yang disetujui).
 */
it('D-220 (7), D-228, domains/07-odontogram/ui.md §3, design/06-accessibility.md §Tabel, kontrol, dan pemilih tanggal, D-114 (K1) [D-252, D-254 a]: warna klinik = satu penanda di tombol gigi + kotak legenda; tanpa scroll halaman, fokus tetap', function () {
    [$doctorUser, $visit] = odontogramVisitFixture();
    odontogramCondition('mobile')->update(['color' => '#D97706']);
    test()->actingAs($doctorUser);

    $page = visit("/staff/visits/{$visit->id}?tab=odontogram");

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertSeeIn('@tooth-46', 'GYG');

        $state = $page->script(<<<'JS'
            () => {
                const tooth = document.querySelector('[data-test="tooth-46"]');
                const box = tooth.getBoundingClientRect();
                const marker = tooth.querySelector('[data-test="tooth-condition-marker"]');
                const dot = marker.getBoundingClientRect();
                return {
                    pageScroll: document.documentElement.scrollWidth > window.innerWidth,
                    visible: dot.width > 0 && dot.height > 0,
                    inside: dot.left >= box.left && dot.right <= box.right && dot.top >= box.top && dot.bottom <= box.bottom,
                    color: getComputedStyle(marker).backgroundColor,
                    hidden: marker.getAttribute('aria-hidden'),
                    otherMarkers: document.querySelectorAll('[data-test="odontogram-chart"] [data-test="tooth-condition-marker"]').length,
                    swatches: document.querySelectorAll('[data-test="odontogram-legend"] [data-test="tooth-condition-swatch"]').length,
                };
            }
            JS);

        expect($state['pageScroll'])->toBeFalse("lebar {$width}")
            ->and($state['visible'])->toBeTrue("lebar {$width}")
            ->and($state['inside'])->toBeTrue("lebar {$width}")
            ->and($state['color'])->toBe('rgb(217, 119, 6)', "lebar {$width}")
            ->and($state['hidden'])->toBe('true', "lebar {$width}")
            ->and($state['otherMarkers'])->toBe(1, "lebar {$width}")
            ->and($state['swatches'])->toBe(1, "lebar {$width}");
    }

    $page->assertAttribute('@tooth-46', 'aria-label', 'Gigi 46, Goyang, seluruh gigi');
    $page->script('() => document.querySelector(\'[data-test="tooth-46"]\').focus()');
    $page->assertScript('document.activeElement.dataset.test', 'tooth-46')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('D-230 (2), D-227, domains/07-odontogram/ui.md §3: kolom singkatan legenda muat simbol 4 karakter tanpa meluap dan tidak menempel ke label; tanpa scroll halaman', function () {
    [$doctorUser, $visit] = odontogramVisitFixture();
    odontogramCondition('mobile')->update(['symbol' => 'ABCD']);
    test()->actingAs($doctorUser);

    $page = visit("/staff/visits/{$visit->id}?tab=odontogram");

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertSeeIn('@odontogram-legend', 'ABCD');

        $state = $page->script(<<<'JS'
            () => {
                const row = [...document.querySelectorAll('[data-test="odontogram-legend"] li')]
                    .find((li) => li.textContent.startsWith('ABCD'));
                const [abbreviation, label] = row.querySelectorAll('span.font-semibold, span.text-muted-foreground');
                const text = document.createRange();
                text.selectNodeContents(abbreviation);
                return {
                    pageScroll: document.documentElement.scrollWidth > window.innerWidth,
                    overflow: abbreviation.scrollWidth > abbreviation.clientWidth,
                    gap: Math.round(label.getBoundingClientRect().left - text.getBoundingClientRect().right),
                    column: Math.round(abbreviation.getBoundingClientRect().width),
                };
            }
            JS);

        expect($state['pageScroll'])->toBeFalse("lebar {$width}")
            ->and($state['overflow'])->toBeFalse("lebar {$width}")
            ->and($state['gap'])->toBeGreaterThanOrEqual(8, "lebar {$width}")
            ->and($state['column'])->toBe(48, "lebar {$width}");
    }
});

it('ODONTO-04, domains/07-odontogram/ui.md §3.3, design/06-accessibility.md, design/03-layout-navigation-tab.md §7 (K1) [D-1049]: tab "Riwayat" lewat keyboard, isi dari server, pindah gigi tetap di Riwayat; 390 tab 44px, 768/1440 tab 40px; tanpa scroll halaman', function () {
    [$doctorUser, $visit, $previous] = odontogramVisitFixture();
    // Catatan tanpa spasi: kartu kunjungan harus membungkusnya, bukan melebar keluar panel.
    OdontogramEntry::query()->where('visit_id', $previous->id)->update(['note' => str_repeat('abcdefghij', 8)]);
    test()->actingAs($doctorUser);

    $page = visit("/staff/visits/{$visit->id}?tab=odontogram");

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->click('@tooth-46')
            ->assertSeeIn('#tooth-inspector-title', 'Gigi 46')
            ->assertScript('document.activeElement.id', 'tooth-inspector-title')
            ->keys('#tooth-inspector-title', ['Shift+Tab'])
            ->assertScript('document.activeElement.textContent', 'Kondisi')
            ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
            ->keys('[data-test="tooth-inspector"] [role="tab"][aria-selected="true"]', ['ArrowRight'])
            ->assertScript('document.activeElement.textContent', 'Riwayat')
            ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
            ->assertSeeIn('#tooth-history-title', 'Riwayat gigi 46')
            ->assertSeeIn('[data-test="tooth-history-visit"]', '3 Nov 2036')
            ->assertSeeIn('[data-test="tooth-history-visit"]', 'drg. Rina')
            ->assertSeeIn('[data-test="tooth-history-visit"]', 'Goyang · Seluruh gigi')
            // Isi "Kondisi" tetap terpasang tetapi benar-benar tidak terlihat.
            ->assertScript('document.getElementById("tooth-inspector-title").checkVisibility()', false)
            ->keys('[data-test="tooth-inspector"] [role="tab"][aria-selected="true"]', ['Tab'])
            ->assertScript('document.activeElement.getAttribute("role")', 'tabpanel')
            ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

        $state = $page->script(<<<'JS'
            () => ({
                pageScroll: document.documentElement.scrollWidth > window.innerWidth,
                textInside: [...document.querySelectorAll('[data-test="tooth-history-visit"] p')].every((p) => p.getBoundingClientRect().right <= p.closest('li[data-test]').getBoundingClientRect().right),
                tabs: [...document.querySelectorAll('[data-test="tooth-inspector"] [role="tab"]')].map((tab) => Math.round(tab.getBoundingClientRect().height)),
            })
            JS);
        $height = $width < 768 ? 44 : 40;
        expect($state['pageScroll'])->toBeFalse("lebar {$width}")
            ->and($state['textInside'])->toBeTrue("lebar {$width}")
            ->and($state['tabs'])->toBe([$height, $height], "lebar {$width}");

        $page->click('@tooth-scale-47')
            ->assertSeeIn('#tooth-history-title', 'Riwayat gigi 47')
            ->assertSee('Belum ada riwayat untuk gigi 47.')
            ->assertScript('document.querySelector(\'[data-test="tooth-inspector"] [role="tab"][aria-selected="true"]\').textContent', 'Riwayat')
            ->assertNoJavaScriptErrors();
    }
});

/** Keadaan kotak permukaan di layar detail setelah semua animasi selesai. */
const ODONTOGRAM_SURFACE_LAYOUT = <<<'JS'
    async () => {
        await document.fonts.ready;
        await Promise.all(document.getAnimations().filter((animation) => animation.effect.getTiming().iterations !== Infinity).map((animation) => animation.finished.catch(() => {})));
        const panel = document.querySelector('[data-test="tooth-inspector"]').getBoundingClientRect();
        const viewBottom = Math.max(...[...document.querySelectorAll('[data-odo-detail-view]')].map((view) => view.getBoundingClientRect().bottom));
        const switcher = document.querySelector('[data-odo-hero] [role="radiogroup"]').getBoundingClientRect();
        const boxes = [...document.querySelectorAll('[data-odo-hero] > fieldset > div:not(.odo-cell-sc)')];
        const shown = boxes.filter((box) => box.getClientRects().length > 0).map((box) => box.getBoundingClientRect());
        const active = document.activeElement;
        const focusable = boxes.map((box) => box.querySelector('input')).filter((input) => {
            input.focus({ preventScroll: true });

            return document.activeElement === input;
        }).length;
        active.focus({ preventScroll: true });

        return {
            gap: Math.round(panel.top - viewBottom),
            panelTop: Math.round(panel.top + window.scrollY),
            switchShown: switcher.height > 0,
            switchTop: Math.round(switcher.top),
            boxes: boxes.length,
            shown: shown.length,
            focusable,
            small: shown.filter((box) => box.width < 44 || box.height < 44).length,
            overlapping: shown.filter((box) => box.bottom > panel.top).length,
        };
    }
    JS;

it('domains/07-odontogram/ui.md §3.3 [D-1050] (K1): di bawah 768px kotak permukaan baru mengambil tempat setelah cakupan "Per permukaan"; 768/1440 tempatnya sudah disediakan', function () {
    [$doctorUser, $visit] = odontogramVisitFixture();
    test()->actingAs($doctorUser);
    $condition = fn (string $label): string => "[data-test=\"tooth-inspector\"] label:has-text(\"{$label}\")";
    $scope = fn (string $label): string => "[role=\"radiogroup\"][aria-label=\"Cakupan kondisi\"] label:has-text(\"{$label}\")";
    $back = '[data-test="tooth-inspector"] button[aria-label="Kembali ke pilihan kondisi"]';

    $page = odontogramTab($visit, 390)->click('@tooth-16')->assertSeeIn('#tooth-inspector-title', 'Gigi 16');
    $start = $page->script(ODONTOGRAM_SURFACE_LAYOUT);
    expect($start['gap'])->toBeLessThanOrEqual(32)
        ->and([$start['switchShown'], $start['shown'], $start['focusable']])->toBe([false, 0, 0]);

    $page->click('@condition-group-restoration');
    $category = $page->script(ODONTOGRAM_SURFACE_LAYOUT);
    expect($category['panelTop'])->toBe($start['panelTop'])
        ->and([$category['switchShown'], $category['shown'], $category['focusable']])->toBe([false, 0, 0]);

    $page->click($condition('TMB Tambalan'));
    $surfaces = $page->script(ODONTOGRAM_SURFACE_LAYOUT);
    expect([$surfaces['switchShown'], $surfaces['boxes'], $surfaces['shown'], $surfaces['focusable']])->toBe([true, 8, 8, 8])
        ->and([$surfaces['small'], $surfaces['overlapping']])->toBe([0, 0]);

    // Pengalih: kotak muncul/hilang di bawahnya, jadi posisinya di layar dan fokusnya tidak berpindah (sentuhan lalu panah).
    $page->click('@surface-occlusal')->click('@surface-mesial');
    $page->script('() => document.querySelector(\'[data-odo-hero] [role="radiogroup"]\').scrollIntoView({ block: "center" })');
    $before = $page->script(ODONTOGRAM_SURFACE_LAYOUT);
    $page->click($scope('Seluruh gigi'))->assertScript('document.activeElement.value', 'whole');
    $whole = $page->script(ODONTOGRAM_SURFACE_LAYOUT);
    expect([$whole['switchShown'], $whole['shown'], $whole['focusable']])->toBe([true, 0, 0])
        ->and($whole['switchTop'])->toBe($before['switchTop']);
    $page->keys('input[name="surface-scope"][value="whole"]', ['ArrowRight'])->assertScript('document.activeElement.value', 'surfaces');
    $again = $page->script(ODONTOGRAM_SURFACE_LAYOUT);
    expect([$again['shown'], $again['switchTop']])->toBe([8, $before['switchTop']]);
    // Memilih "Seluruh gigi" mengosongkan pilihan permukaan, sama di semua lebar.
    $page->assertAttribute('@surface-occlusal', 'data-checked', 'false');

    // Riwayat lalu Kondisi tidak menghilangkan isian.
    $page->click('@surface-occlusal')
        ->click('[data-test="tooth-inspector"] [role="tab"]:has-text("Riwayat")')
        ->assertSeeIn('#tooth-history-title', 'Riwayat gigi 16')
        ->click('[data-test="tooth-inspector"] [role="tab"]:has-text("Kondisi")')
        ->assertAttribute('@surface-occlusal', 'data-checked', 'true')
        ->press('@apply-tooth-condition-button');

    // "Ubah" entri permukaan langsung menampilkan kotak dengan pilihannya.
    $page->click('[data-test="tooth-inspector"] button:has-text("kondisi tercatat")')
        ->click('[data-test="tooth-entry-occlusal"] button:has-text("Ubah")')
        ->assertAttribute('@surface-occlusal', 'data-checked', 'true');
    expect($page->script(ODONTOGRAM_SURFACE_LAYOUT)['shown'])->toBe(8);
    // Ubah membuka kondisi langsung dari tingkat awal, jadi satu "kembali" sudah sampai ke tingkat awal.
    $page->click($back);
    expect($page->script(ODONTOGRAM_SURFACE_LAYOUT)['shown'])->toBe(0);

    // Gigi depan: dua kotak Kelas 4 tambahan. Sehat: cakupan awal "Seluruh gigi", lalu "Ubah" entri seluruh gigi.
    $page->click('@tooth-detail-back')->click('@tooth-11')->assertSeeIn('#tooth-inspector-title', 'Gigi 11')
        ->click('@condition-group-restoration')->click($condition('TMB Tambalan'));
    $front = $page->script(ODONTOGRAM_SURFACE_LAYOUT);
    expect([$front['boxes'], $front['shown'], $front['small'], $front['overlapping']])->toBe([10, 10, 0, 0]);
    $page->click($back)->click('[data-test="tooth-inspector"] button[aria-label="Kembali ke kelompok kondisi"]')
        ->click($condition('Sehat/normal'));
    $healthy = $page->script(ODONTOGRAM_SURFACE_LAYOUT);
    expect([$healthy['switchShown'], $healthy['shown'], $healthy['focusable']])->toBe([true, 0, 0]);
    $page->press('@apply-tooth-condition-button')->click('[data-test="tooth-inspector"] button:has-text("kondisi tercatat")')
        ->click('[data-test="tooth-entry-whole"] button:has-text("Ubah")');
    $wholeEntry = $page->script(ODONTOGRAM_SURFACE_LAYOUT);
    expect([$wholeEntry['switchShown'], $wholeEntry['shown']])->toBe([true, 0]);

    foreach ([768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->click('@tooth-16');
        expect($page->script(ODONTOGRAM_SURFACE_LAYOUT)['shown'])->toBe(8, "lebar {$width}");
    }
});
