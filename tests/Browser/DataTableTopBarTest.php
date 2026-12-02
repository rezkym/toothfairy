<?php

use App\Enums\AssignmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorAssistantInvite;
use App\Models\DoctorBranch;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalEditDelegationRequest;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Spatie\Activitylog\Models\Activity;

/**
 * D-331 (keputusan user 2 Des 2026): bar atas Data Table dua baris. Baris 1 = filter halaman + "Reset" (hanya halaman yang punya
 * filter); baris 2 = "Baris per halaman" di kiri dan "Cari" di kanan, tepi sejajar tepi bingkai tabel; halaman tanpa filter =
 * hanya baris 2 ("Reset" di kiri kolom cari). Halaman multi-tabel dengan satu cari bersama: cari di atas rata kanan, "Baris per
 * halaman" di atas tiap tabel, kiri. Ponsel (<768px): filter, cari selebar layar, lalu per tabel "Urutkan menurut" kiri dan
 * "Baris per halaman" kanan; target sentuh 44px. Urutan DOM = urutan tampilan (Tab: filter → Reset → Baris per halaman → Cari →
 * tabel). Bentuk, teks, kunci query dibuktikan Vitest; di sini hanya letak, ukuran, urutan Tab, gulir, dan galat konsol.
 * Fixture mandiri (file test lain tidak dimuat pada proses paralel).
 */
const TOP_BAR_WIDTHS = [390, 768, 1440];
/** Selisih tepi maksimum antara kolom cari / "Baris per halaman" dan bingkai tabel (px). */
const TOP_BAR_EDGE_TOLERANCE = 1.0;
/** Ambang container `--container-table` (35rem × 16px): kolom lebih sempit = bentuk daftar. */
const ASSISTANTS_THRESHOLD = 560;

/** Superadmin dengan 12 log (dua halaman) — halaman dengan filter (`admin/audit-log`). */
function topBarAuditLogAdmin(): User
{
    $admin = User::factory()->withCurrentConsent()->create(['name' => 'Rina Superadmin'])->assignRole('superadmin');
    foreach (range(1, 12) as $number) {
        Activity::query()->create([
            'log_name' => 'consents', 'description' => 'publish_consent_text', 'properties' => ['version' => $number],
            'causer_type' => $admin->getMorphClass(), 'causer_id' => $admin->id,
            'created_at' => sprintf('2026-11-14 %02d:00:00', $number), 'updated_at' => sprintf('2026-11-14 %02d:00:00', $number),
        ]);
    }
    test()->actingAs($admin);

    return $admin;
}

/** Dokter dengan 12 pasien di sesinya — halaman tanpa filter (`staff/patients`). */
function topBarDoctorWithPatients(): User
{
    $doctor = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->doctor->id, 'branch_id' => $branch->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $doctor->doctor->id, 'branch_id' => $branch->id]);
    foreach (range(1, 12) as $number) {
        Appointment::factory()->create([
            'patient_id' => Patient::factory()->create(['name' => sprintf('Pasien %02d', $number)])->id,
            'appointment_session_id' => $session->id,
        ]);
    }
    test()->actingAs($doctor);

    return $doctor;
}

/** Dokter dengan 11 asisten dan 11 undangan (dua halaman tiap daftar) — halaman dua tabel satu cari (`staff/assistants`). */
function topBarDoctorWithAssistants(): User
{
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create(['name' => 'Cabang Cempaka Putih', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    foreach (range(1, 11) as $number) {
        DoctorAssistantAssignment::factory()->create([
            'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'status' => AssignmentStatus::Active,
            'assistant_user_id' => User::factory()->create(['name' => sprintf('Asisten %02d', $number)])->id,
        ]);
        DoctorAssistantInvite::factory()->create([
            'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'expires_at' => now()->addDays($number + 1),
        ]);
    }
    test()->actingAs($owner);

    return $owner;
}

/** Dokter dengan 11 pendaftaran menunggu persetujuan di sesi yang sedang berjalan — halaman dengan ringkasan pilihan. */
function topBarDoctorWithApprovals(): User
{
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    $now = CarbonImmutable::now('UTC');
    $session = AppointmentSession::factory()->create([
        'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'capacity' => 20,
        'starts_at' => $now->subMinutes(10)->format('Y-m-d H:i:s'), 'ends_at' => $now->addMinutes(50)->format('Y-m-d H:i:s'),
    ]);
    foreach (range(1, 11) as $number) {
        Appointment::factory()->create([
            'patient_id' => Patient::factory()->create(['name' => sprintf('Pasien %02d', $number)])->id,
            'appointment_session_id' => $session->id,
        ]);
    }
    test()->actingAs($owner);

    return $owner;
}

function topBarPage(string $url, int $width, string $marker): mixed
{
    return visit($url)->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent($marker);
}

/**
 * Letak (getBoundingClientRect) tiap bagian bar atas dalam lingkup `scope` (selector akar). Hanya elemen yang tampil
 * (offsetParent) dihitung; yang tidak ada = null. Urutan DOM dibaca lewat compareDocumentPosition.
 */
const TOP_BAR_GEOMETRY = <<<'JS'
(scope) => {
    const root = document.querySelector(scope) ?? document;
    const rect = (element) => {
        if (!element) {
            return null;
        }
        const box = element.getBoundingClientRect();

        return { top: box.top, bottom: box.bottom, left: box.left, right: box.right, width: box.width, height: box.height };
    };
    const filters = root.querySelector('[data-slot="data-table-filters"]');
    const controls = root.querySelector('[data-slot="data-table-controls"]');
    const perPage = root.querySelector('[data-slot="data-table-per-page"]');
    const search = root.querySelector('[data-slot="data-table-search"]');
    const field = search?.querySelector('input[type="search"]');
    const frame = root.querySelector('[data-slot="table-frame"]');
    const phone = window.innerWidth < 768;
    const select = perPage?.querySelector('[role="combobox"]');
    // ≥768px: filter → Baris per halaman → Cari → tabel. Ponsel: filter → Cari → (Urutkan menurut) → Baris per halaman → tabel.
    const order = (phone ? [filters, field, select, frame] : [filters, select, field, frame]).filter(Boolean);
    const inDomOrder = order.every((element, index) => index === 0 || (order[index - 1].compareDocumentPosition(element) & Node.DOCUMENT_POSITION_FOLLOWING) !== 0);

    return {
        filters: rect(filters),
        controls: rect(controls),
        perPage: rect(perPage),
        perPageSelect: rect(perPage?.querySelector('[role="combobox"]')),
        perPageLabel: perPage?.querySelector('label')?.textContent ?? null,
        search: rect(search),
        field: rect(field),
        frame: rect(frame),
        inDomOrder,
        pageScroll: document.documentElement.scrollWidth > window.innerWidth,
        perPageCount: root.querySelectorAll('[data-slot="data-table-per-page"]').length,
        searchCount: document.querySelectorAll('input[type="search"]').length,
    };
}
JS;

it('D-331: halaman dengan filter (audit-log) — baris 1 filter, baris 2 "Baris per halaman" kiri dan Cari kanan sejajar tepi bingkai (≥768px); filter, lalu cari selebar layar, lalu "Baris per halaman" (390px)', function (int $width) {
    topBarAuditLogAdmin();

    $g = topBarPage('/admin/audit-log', $width, '@audit-log-table')->script(TOP_BAR_GEOMETRY, 'body');

    expect($g['perPageLabel'])->toBe('Baris per halaman')
        ->and($g['perPageCount'])->toBe(1)
        ->and($g['searchCount'])->toBe(1, 'satu kolom cari saja di DOM')
        ->and($g['inDomOrder'])->toBeTrue('urutan DOM = urutan tampilan di lebar ini')
        ->and($g['pageScroll'])->toBeFalse("tanpa scroll horizontal di {$width}px")
        // Filter di atas baris kontrol.
        ->and($g['perPage']['top'])->toBeGreaterThan($g['filters']['bottom'] - 1)
        ->and($g['field']['top'])->toBeGreaterThan($g['filters']['bottom'] - 1)
        ->and($g['frame']['top'])->toBeGreaterThan($g['perPage']['bottom'] - 1);
    if ($width >= 768) {
        expect(abs($g['perPage']['top'] - $g['field']['top']))->toBeLessThan(20.0, 'sebaris')
            ->and(abs($g['perPage']['left'] - $g['frame']['left']))->toBeLessThanOrEqual(TOP_BAR_EDGE_TOLERANCE)
            ->and(abs($g['search']['right'] - $g['frame']['right']))->toBeLessThanOrEqual(TOP_BAR_EDGE_TOLERANCE)
            ->and($g['perPage']['right'])->toBeLessThan($g['search']['left']);
    } else {
        // Ponsel: cari selebar layar (setara lebar bingkai), "Baris per halaman" di bawahnya.
        expect(abs($g['search']['left'] - $g['frame']['left']))->toBeLessThanOrEqual(TOP_BAR_EDGE_TOLERANCE)
            ->and(abs($g['search']['right'] - $g['frame']['right']))->toBeLessThanOrEqual(TOP_BAR_EDGE_TOLERANCE)
            ->and($g['perPage']['top'])->toBeGreaterThan($g['field']['bottom'] - 1)
            ->and($g['perPageSelect']['height'])->toBeGreaterThanOrEqual(44.0)
            ->and($g['field']['height'])->toBeGreaterThanOrEqual(44.0);
    }
})->with(TOP_BAR_WIDTHS);

it('D-331: halaman tanpa filter (staff/patients) — hanya baris 2: "Baris per halaman" kiri, Cari kanan, tanpa baris filter', function (int $width) {
    topBarDoctorWithPatients();

    $g = topBarPage('/staff/patients', $width, '@patient-table')->script(TOP_BAR_GEOMETRY, 'body');

    expect($g['filters'])->toBeNull()
        ->and($g['perPageLabel'])->toBe('Baris per halaman')
        ->and($g['searchCount'])->toBe(1)
        ->and($g['inDomOrder'])->toBeTrue()
        ->and($g['pageScroll'])->toBeFalse("tanpa scroll horizontal di {$width}px");
    if ($width >= 768) {
        expect(abs($g['perPage']['top'] - $g['field']['top']))->toBeLessThan(20.0)
            ->and(abs($g['perPage']['left'] - $g['frame']['left']))->toBeLessThanOrEqual(TOP_BAR_EDGE_TOLERANCE)
            ->and(abs($g['search']['right'] - $g['frame']['right']))->toBeLessThanOrEqual(TOP_BAR_EDGE_TOLERANCE);
    } else {
        expect($g['field']['top'])->toBeLessThan($g['perPage']['top'])
            ->and(abs($g['search']['right'] - $g['frame']['right']))->toBeLessThanOrEqual(TOP_BAR_EDGE_TOLERANCE)
            ->and($g['perPageSelect']['height'])->toBeGreaterThanOrEqual(44.0);
    }
})->with(TOP_BAR_WIDTHS);

it('D-331: 390px — "Urutkan menurut" kiri dan "Baris per halaman" kanan sebaris di bawah kolom cari, label di atas pemilih; pemilih tidak saling menimpa dan label tidak terpotong', function () {
    topBarDoctorWithPatients();

    $page = topBarPage('/staff/patients', 390, '@patient-table');
    $g = $page->script('() => {
        const controls = document.querySelector(\'[data-slot="data-table-controls"]\');
        const sortWrapper = controls.children[0];
        const perPageWrapper = controls.querySelector(\'[data-slot="data-table-per-page"]\');
        const sortTrigger = sortWrapper.querySelector(\'[role="combobox"]\');
        const perPageTrigger = perPageWrapper.querySelector(\'[role="combobox"]\');
        const box = (el) => { const b = el.getBoundingClientRect(); return { left: b.left, right: b.right, top: b.top, bottom: b.bottom, height: b.height, width: b.width }; };
        const sortLabel = sortWrapper.querySelector(\'label\');
        const perPageLabel = perPageWrapper.querySelector(\'label\');
        const search = document.querySelector(\'input[type="search"]\');
        const frame = document.querySelector(\'[data-slot="table-frame"]\');

        return {
            sortWrapper: box(sortWrapper), perPageWrapper: box(perPageWrapper), sortTrigger: box(sortTrigger), perPageTrigger: box(perPageTrigger),
            sortLabel: box(sortLabel), perPageLabel: box(perPageLabel), search: box(search), frame: box(frame),
            labelClipped: perPageLabel.scrollWidth > perPageLabel.clientWidth + 1,
            labelText: perPageLabel.textContent,
            pageScroll: document.documentElement.scrollWidth > window.innerWidth,
        };
    }');

    expect($g['labelText'])->toBe('Baris per halaman')
        ->and($g['sortWrapper']['top'])->toBeGreaterThan($g['search']['bottom'] - 1, 'di bawah kolom cari')
        ->and(abs($g['sortWrapper']['top'] - $g['perPageWrapper']['top']))->toBeLessThan(20.0, 'sebaris')
        // Tidak saling menimpa: pemilih urut berakhir sebelum kotak "Baris per halaman" mulai, dengan jarak ≥8px.
        ->and($g['perPageWrapper']['left'] - $g['sortTrigger']['right'])->toBeGreaterThanOrEqual(8.0)
        // Label di atas pemilih (grid): label berakhir di atas pemilih, keduanya di kolom yang sama.
        ->and($g['perPageLabel']['bottom'])->toBeLessThanOrEqual($g['perPageTrigger']['top'] + 1)
        ->and($g['sortLabel']['bottom'])->toBeLessThanOrEqual($g['sortTrigger']['top'] + 1)
        ->and(abs($g['perPageLabel']['left'] - $g['perPageTrigger']['left']))->toBeLessThanOrEqual(1.0)
        // Label penuh muat (tidak terpotong) dan bingkai tidak melebihi layar.
        ->and($g['labelClipped'])->toBeFalse()
        ->and($g['perPageWrapper']['right'])->toBeLessThanOrEqual($g['frame']['right'] + 1)
        // R4: tepi kanan PEMILIH (bukan hanya kotak label) rata dengan tepi kanan bingkai.
        ->and(abs($g['perPageTrigger']['right'] - $g['frame']['right']))->toBeLessThanOrEqual(TOP_BAR_EDGE_TOLERANCE, 'pemilih per-page rata kanan dengan bingkai')
        ->and(abs($g['sortWrapper']['left'] - $g['frame']['left']))->toBeLessThanOrEqual(TOP_BAR_EDGE_TOLERANCE)
        ->and($g['pageScroll'])->toBeFalse()
        ->and($g['perPageTrigger']['height'])->toBeGreaterThanOrEqual(44.0)
        ->and($g['sortTrigger']['height'])->toBeGreaterThanOrEqual(44.0);
});

it('D-331: halaman dua tabel satu cari (staff/assistants) — cari bersama rata kanan di atas; di atas tiap tabel "Urutkan menurut" kiri dan "Baris per halaman" kanan (pemilih rata kanan kolom) selama kolom sempit (≥768px)', function (int $width) {
    topBarDoctorWithAssistants();

    $page = topBarPage('/staff/assistants', $width, '@assistant-table')->assertPresent('@invite-table');
    $g = $page->script('() => {
        const box = (el) => { const b = el.getBoundingClientRect(); return { left: b.left, right: b.right, top: b.top, bottom: b.bottom, height: b.height }; };
        const perPages = [...document.querySelectorAll(\'[data-slot="data-table-per-page"]\')].filter((el) => el.offsetParent !== null);
        const perPageSelects = perPages.map((el) => el.querySelector(\'[role="combobox"]\'));
        const sortLefts = [...document.querySelectorAll(\'[data-slot="data-table-controls"]\')].filter((el) => el.offsetParent !== null).map((el) => { const sort = el.querySelector(\'label[for]\'); return sort && sort.textContent === \'Urutkan menurut\' ? sort.getBoundingClientRect().left : Infinity; });
        const columns = [...document.querySelectorAll(\'section[aria-labelledby="assistants-h"], section[aria-labelledby="invites-h"]\')].filter((el) => el.offsetParent !== null);
        const searches = [...document.querySelectorAll(\'input[type="search"]\')];

        return {
            searchCount: searches.length,
            search: box(searches[0].closest(\'[data-slot="data-table-search"]\')),
            perPages: perPages.map(box),
            perPageSelects: perPageSelects.map(box),
            columns: columns.map((el) => ({ ...box(el), width: el.getBoundingClientRect().width })),
            sortLefts,
            pageScroll: document.documentElement.scrollWidth > window.innerWidth,
        };
    }');

    expect($g['searchCount'])->toBe(1, 'satu kolom cari bersama')
        ->and($g['pageScroll'])->toBeFalse("tanpa scroll horizontal di {$width}px")
        ->and(count($g['perPages']))->toBeGreaterThanOrEqual(1);
    if ($width >= 768) {
        expect(count($g['perPages']))->toBe(2, 'satu "Baris per halaman" per tabel')
            // Cari di atas kedua per-page, rata kanan dengan tepi kanan kolom paling kanan.
            ->and($g['search']['bottom'])->toBeLessThan($g['perPages'][0]['top'] + 1)
            ->and(abs($g['search']['right'] - max($g['columns'][0]['right'], $g['columns'][1]['right'])))->toBeLessThanOrEqual(TOP_BAR_EDGE_TOLERANCE)
            ->and($g['columns'][0]['width'])->toBeLessThan(ASSISTANTS_THRESHOLD, 'kolom sempit (daftar) di lebar uji ini');
        // Kolom sempit = bentuk daftar: "Urutkan menurut" kiri dan "Baris per halaman" kanan (seperti ponsel, D-330 + D-331);
        // tepi kanan per-page rata dengan tepi kanan kolomnya.
        foreach ([0, 1] as $index) {
            expect(abs($g['perPageSelects'][$index]['right'] - $g['columns'][$index]['right']))->toBeLessThanOrEqual(TOP_BAR_EDGE_TOLERANCE, "pemilih per-page rata kanan kolom {$index} di {$width}px")
                ->and(abs($g['perPages'][$index]['right'] - $g['columns'][$index]['right']))->toBeLessThanOrEqual(TOP_BAR_EDGE_TOLERANCE, "per-page kanan kolom {$index}")
                ->and($g['sortLefts'][$index])->toBeLessThan($g['perPages'][$index]['left'], "Urutkan menurut di kiri per-page kolom {$index}");
        }
    }
})->with([390, 768, 1024, 1440]);

it('D-331, R4: staff/assistants 390px — urutan tampilan: kolom cari di atas, lalu segmen "Asisten | Undangan", lalu "Baris per halaman" dan tabel; pemilih per-page rata kanan kolom', function () {
    topBarDoctorWithAssistants();

    $page = topBarPage('/staff/assistants', 390, '@assistant-table');
    $g = $page->script('() => {
        const box = (el) => { const b = el.getBoundingClientRect(); return { left: b.left, right: b.right, top: b.top, bottom: b.bottom }; };
        const visible = (el) => el.offsetParent !== null;
        const column = [...document.querySelectorAll(\'section[aria-labelledby="assistants-h"], section[aria-labelledby="invites-h"]\')].find(visible);
        const perPage = column.querySelector(\'[data-slot="data-table-per-page"]\');
        const segment = document.querySelector(\'[role="radiogroup"]\');
        const search = document.querySelector(\'input[type="search"]\');
        const before = (a, b) => (a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING) !== 0;

        return {
            search: box(search), segment: box(segment), perPage: box(perPage), select: box(perPage.querySelector(\'[role="combobox"]\')), column: box(column),
            domOrder: before(search, segment) && before(segment, perPage),
        };
    }');

    expect($g['domOrder'])->toBeTrue('urutan DOM: cari, segmen, per-page')
        ->and($g['search']['bottom'])->toBeLessThanOrEqual($g['segment']['top'] + 1, 'segmen di bawah kolom cari')
        ->and($g['segment']['bottom'])->toBeLessThanOrEqual($g['perPage']['top'] + 1, 'tabel/baris atas di bawah segmen')
        ->and(abs($g['select']['right'] - $g['column']['right']))->toBeLessThanOrEqual(TOP_BAR_EDGE_TOLERANCE);
});

it('D-331: staff/approvals — susunan sama; ringkasan pilihan tetap ada di baris sendiri di bawah baris atas dan di atas tabel prioritas', function (int $width) {
    topBarDoctorWithApprovals();

    $page = topBarPage('/staff/approvals', $width, '@approval-priority-table');
    $g = $page->script(TOP_BAR_GEOMETRY, 'body');
    $summary = $page->script('() => { const s = document.querySelector(\'[data-test="approval-selection"]\'); const t = document.querySelector(\'[data-test="approval-priority-table"]\'); const p = document.querySelector(\'[data-slot="data-table-per-page"]\'); if (!s) return null; const sb = s.getBoundingClientRect(); return { top: sb.top, bottom: sb.bottom, perPageBottom: p.getBoundingClientRect().bottom, tableTop: t.getBoundingClientRect().top }; }');

    expect($g['perPageLabel'])->toBe('Baris per halaman')
        ->and($g['inDomOrder'])->toBeTrue()
        ->and($g['pageScroll'])->toBeFalse("tanpa scroll horizontal di {$width}px")
        ->and($summary)->not->toBeNull('ringkasan pilihan tetap ada')
        ->and($summary['top'])->toBeGreaterThan($summary['perPageBottom'] - 1)
        ->and($summary['bottom'])->toBeLessThan($summary['tableTop'] + 1);
    if ($width >= 768) {
        expect(abs($g['perPage']['top'] - $g['field']['top']))->toBeLessThan(20.0)
            ->and(abs($g['search']['right'] - $g['frame']['right']))->toBeLessThanOrEqual(TOP_BAR_EDGE_TOLERANCE);
    }
})->with(TOP_BAR_WIDTHS);

it('D-331, R4, design/07 §5: urutan Tab ≥768px (768 dan 1440) dengan Reset — filter → Reset → Baris per halaman → Cari → tabel; cincin fokus terlihat di tiap perhentian', function (int $width) {
    topBarAuditLogAdmin();

    // `causer` aktif supaya "Reset" tampil (kunci cari audit log = causer).
    $page = topBarPage('/admin/audit-log?causer=Rina', $width, '@audit-log-table');
    $page->script("() => document.querySelector('#audit-log-date').focus()");
    $page->assertScript('document.activeElement.id', 'audit-log-date');
    $page->keys('#audit-log-date', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'audit-log-filters-reset')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@audit-log-filters-reset', ['Tab'])
        ->assertScript('document.querySelector(`label[for="${document.activeElement.id}"]`)?.textContent', 'Baris per halaman')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('[data-slot="data-table-per-page"] [role="combobox"]', ['Tab'])
        ->assertScript('document.activeElement.id', 'audit-log-causer')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    // Dari Cari ke tabel: perhentian berikutnya ada di dalam tabel (tombol urut kolom), bukan kontrol lain.
    $page->keys('#audit-log-causer', ['Tab'])
        ->assertScript('document.activeElement.closest(\'[data-test="audit-log-table"]\') !== null', true)
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
})->with([1440, 768]);

it('D-331, R4, design/07 §5: urutan Tab 390px dengan Reset — filter → Reset → Cari → "Urutkan menurut" → "Baris per halaman" → tabel; cincin fokus terlihat di tiap perhentian', function () {
    topBarAuditLogAdmin();

    $page = topBarPage('/admin/audit-log?causer=Rina', 390, '@audit-log-table');
    $page->script("() => document.querySelector('#audit-log-date').focus()");
    $page->keys('#audit-log-date', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'audit-log-filters-reset')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@audit-log-filters-reset', ['Tab'])
        ->assertScript('document.activeElement.id', 'audit-log-causer')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('#audit-log-causer', ['Tab'])
        ->assertScript('document.querySelector(`label[for="${document.activeElement.id}"]`)?.textContent', 'Urutkan menurut')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('[data-slot="data-table-controls"] > :nth-child(1) [role="combobox"]', ['Tab'])
        ->assertScript('document.querySelector(`label[for="${document.activeElement.id}"]`)?.textContent', 'Baris per halaman')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('[data-slot="data-table-per-page"] [role="combobox"]', ['Tab'])
        ->assertScript('document.activeElement.closest(\'[data-test="audit-log-table"]\') !== null', true)
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('D-331, D-304: baris bawah tanpa "Baris per halaman" — rentang kiri dan "Halaman x dari y" + « ‹ › » kanan', function () {
    topBarDoctorWithPatients();

    $g = topBarPage('/staff/patients', 1440, '@patient-table')->script('() => {
        const bar = document.querySelector(\'[data-test="patient-table-pagination"]\');

        return {
            combobox: bar.querySelectorAll(\'[role="combobox"]\').length,
            text: bar.textContent,
            perPageOutside: document.querySelectorAll(\'[data-slot="data-table-per-page"]\').length,
        };
    }');

    expect($g['combobox'])->toBe(0)
        ->and($g['text'])->not->toContain('Baris per halaman')
        ->and($g['perPageOutside'])->toBe(1);
});

it('D-331: mengganti "Baris per halaman" menulis per_page ke URL dan kembali ke halaman 1', function () {
    topBarAuditLogAdmin();

    $page = topBarPage('/admin/audit-log?page=2', 1440, '@audit-log-table');
    $page->click('[data-slot="data-table-per-page"] [role="combobox"]')
        ->click('[role="option"]:has-text("20")')
        ->assertQueryStringHas('per_page', '20')
        ->assertQueryStringMissing('page');
});

it('D-331, R4: "Reset" sungguhan membuang kata cari tetapi mempertahankan per_page, lalu fokus pindah ke kolom cari', function () {
    topBarAuditLogAdmin();

    $page = topBarPage('/admin/audit-log?causer=Rina&per_page=20', 1440, '@audit-log-table');
    $page->click('@audit-log-filters-reset')
        ->assertQueryStringMissing('causer')
        ->assertQueryStringHas('per_page', '20')
        ->assertScript('document.activeElement.id', 'audit-log-causer')
        ->assertMissing('@audit-log-filters-reset');
});

it('D-331, R4: Persetujuan — mencentang satu baris memunculkan kartu "Setujui yang dipilih" DI BAWAH bar atas (di antara baris filter dan baris Baris per halaman/Cari tidak ada kartu), urutan Tab mengikuti tampilan', function (int $width) {
    topBarDoctorWithApprovals();

    $page = topBarPage('/staff/approvals', $width, '@approval-priority-table');
    $page->assertMissing('@selected-appointments-bar');
    $page->click('[aria-label="Pilih Pasien 01"]')->assertPresent('@selected-appointments-bar');
    $g = $page->script('() => {
        const box = (el) => { const b = el.getBoundingClientRect(); return { top: b.top, bottom: b.bottom, left: b.left, right: b.right }; };
        const filters = document.querySelector(\'[data-slot="data-table-filters"]\');
        const controls = document.querySelector(\'[data-slot="data-table-controls"]\');
        const search = document.querySelector(\'#approval-search\');
        const perPage = document.querySelector(\'[data-slot="data-table-per-page"]\');
        const bar = document.querySelector(\'[data-test="selected-appointments-bar"]\');
        const alert = document.querySelector(\'[data-test="approval-priority-alert"]\');
        const table = document.querySelector(\'[data-test="approval-priority-table"]\');
        const before = (a, b) => (a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING) !== 0;

        return {
            filters: box(filters), controls: box(controls), search: box(search), perPage: box(perPage), bar: box(bar), table: box(table),
            // ≥768px: filter, per-page, cari; ponsel: filter, cari, per-page. Lalu kartu, alert, tabel.
            domOrder: (window.innerWidth < 768 ? before(filters, search) && before(search, perPage) && before(perPage, bar) : before(filters, perPage) && before(perPage, search) && before(search, bar)) && before(bar, alert) && before(alert, table),
            pageScroll: document.documentElement.scrollWidth > window.innerWidth,
        };
    }');

    expect($g['domOrder'])->toBeTrue('DOM: filter, (per-page, cari | cari, per-page di ponsel), kartu pilihan, alert, tabel')
        // Baris filter dan baris per-page/cari tetap berurutan, tanpa kartu di antaranya.
        ->and($g['controls']['top'])->toBeGreaterThan($g['filters']['bottom'] - 1)
        // ≥768px baris kontrol langsung di bawah filter; ponsel: kolom cari (bukan kartu) satu-satunya di antara filter dan baris kontrol.
        ->and($width >= 768 ? $g['controls']['top'] - $g['filters']['bottom'] : $g['controls']['top'] - $g['search']['bottom'])->toBeLessThan(40.0, 'tidak ada kartu di antara filter dan baris kontrol')
        ->and($g['search']['bottom'])->toBeLessThan($g['bar']['top'], 'kartu sesudah kolom cari')
        // Kartu di bawah bar atas dan di atas tabel.
        ->and($g['bar']['top'])->toBeGreaterThan($g['controls']['bottom'] - 1)
        ->and($g['bar']['bottom'])->toBeLessThan($g['table']['top'] + 1)
        ->and($g['pageScroll'])->toBeFalse();
    if ($width >= 768) {
        expect(abs($g['perPage']['top'] - $g['search']['top']))->toBeLessThan(20.0, 'per-page dan cari tetap sebaris setelah centang');
    }
    // Urutan Tab mengikuti tampilan: dari kolom cari, perhentian berikutnya di kartu ("Setujui yang dipilih") sebelum tabel; ponsel
    // melewati "Urutkan menurut" dan "Baris per halaman" lebih dulu.
    if ($width >= 768) {
        $page->script("() => document.querySelector('#approval-search').focus()");
        $page->keys('#approval-search', ['Tab'])->assertScript('document.activeElement.dataset.test', 'approve-selected-button');
    } else {
        $page->script("() => document.querySelector('[data-slot=\"data-table-per-page\"] [role=\"combobox\"]').focus()");
        $page->keys('[data-slot="data-table-per-page"] [role="combobox"]', ['Tab'])->assertScript('document.activeElement.dataset.test', 'approve-selected-button');
    }
})->with([1440, 390]);

/**
 * `staff/delegations` (D-332 + D-331): dokter ATAU asisten dengan 11 delegasi dan 11 permintaan (dua halaman tiap daftar).
 * Dokter: tiap baris milik asisten berbeda; asisten: semua baris miliknya (satu dokter, satu cabang).
 *
 * @return array{0: string, 1: string} kunci jumlah baris [delegasi, permintaan] untuk peran ini
 */
function topBarDelegations(string $role): array
{
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create(['name' => 'Cabang Makassar', 'timezone' => 'Asia/Makassar']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    $mine = User::factory()->assistantOf($owner->doctor, $branch)->withCurrentConsent()->create(['name' => 'Sari Asisten']);
    foreach (range(1, 11) as $number) {
        $assistant = $role === 'asisten' ? $mine : User::factory()->assistantOf($owner->doctor, $branch)->withCurrentConsent()->create(['name' => sprintf('Asisten %02d', $number)]);
        MedicalEditDelegation::factory()->create([
            'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'assistant_user_id' => $assistant->id,
            'allowed_fields' => ['complaint', 'diagnosis'], 'valid_until' => CarbonImmutable::parse('2036-11-20 09:00:00')->addDays($number),
        ]);
        MedicalEditDelegationRequest::factory()->create([
            'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'assistant_user_id' => $assistant->id,
            'requested_fields' => ['complaint', 'odontogram'], 'requested_valid_until' => CarbonImmutable::parse('2036-11-20 09:00:00')->addDays($number),
            'can_manage_visibility' => true, 'reason' => 'Membantu melengkapi catatan kunjungan.',
        ]);
    }
    test()->actingAs($role === 'asisten' ? $mine : $owner);

    return $role === 'asisten' ? ['my_delegations_per_page', 'my_requests_per_page'] : ['delegations_per_page', 'requests_per_page'];
}

it('D-331, D-332: staff/delegations — satu cari bersama rata kanan di atas (selebar penuh di ponsel); kolom sempit (768/1024/1440): "Urutkan menurut" kiri dan "Baris per halaman" kanan, pemilih rata kanan kolom; 1600 (tabel): "Baris per halaman" kiri; baris bawah tanpa per-page; tanpa gulir samping', function (string $role, int $width) {
    topBarDelegations($role);

    $page = topBarPage('/staff/delegations', $width, '@delegations-heading');
    $g = $page->script('() => {
        const visible = (el) => el.offsetParent !== null;
        const box = (el) => { const b = el.getBoundingClientRect(); return { left: b.left, right: b.right, top: b.top, bottom: b.bottom, width: b.width }; };
        const columns = [...document.querySelectorAll(\'section[aria-labelledby="delegations-h"], section[aria-labelledby="delegation-requests-h"]\')].filter(visible);
        const searches = [...document.querySelectorAll(\'input[type="search"]\')];
        const searchGroup = searches[0].closest(\'[data-slot="data-table-search"]\');
        const cols = columns.map((column) => {
            const perPage = column.querySelector(\'[data-slot="data-table-per-page"]\');
            const controls = column.querySelector(\'[data-slot="data-table-controls"]\');
            const sortLabel = [...controls.querySelectorAll(\'label\')].find((label) => label.textContent === "Urutkan menurut");
            const range = column.querySelector(\'[data-slot="pagination-range"]\');

            return {
                column: box(column), perPage: box(perPage), select: box(perPage.querySelector(\'[role="combobox"]\')),
                sortLeft: sortLabel && visible(sortLabel) ? sortLabel.getBoundingClientRect().left : null,
                bottomCombobox: range ? range.parentElement.querySelectorAll(\'[role="combobox"]\').length : null,
            };
        });
        const frame = document.querySelector(\'[data-slot="table-frame"]\');

        return { searchCount: searches.length, search: box(searchGroup), searchField: box(searches[0]), cols, frame: box(frame), pageScroll: document.documentElement.scrollWidth > window.innerWidth };
    }');

    expect($g['searchCount'])->toBe(1, 'satu kolom cari bersama')
        ->and($g['pageScroll'])->toBeFalse("tanpa gulir samping di {$width}px")
        ->and(count($g['cols']))->toBe($width >= 768 ? 2 : 1);
    foreach ($g['cols'] as $index => $col) {
        expect($col['bottomCombobox'])->toBe(0, "baris bawah tanpa Baris per halaman (kolom {$index}, {$width}px)")
            // Cari di atas tiap kolom.
            ->and($g['search']['bottom'])->toBeLessThanOrEqual($col['perPage']['top'] + 1);
    }
    if ($width >= 768) {
        $rightmost = max($g['cols'][0]['column']['right'], $g['cols'][1]['column']['right']);
        expect(abs($g['search']['right'] - $rightmost))->toBeLessThanOrEqual(TOP_BAR_EDGE_TOLERANCE, 'cari rata kanan di atas');
        foreach ([0, 1] as $index) {
            $col = $g['cols'][$index];
            if ($col['column']['width'] < ASSISTANTS_THRESHOLD) {
                // Kolom sempit (bentuk daftar): "Urutkan menurut" kiri, "Baris per halaman" kanan, pemilih rata kanan kolom (R4).
                expect($col['sortLeft'])->not->toBeNull("Urutkan menurut tampil di kolom {$index} ({$width}px)")
                    ->and($col['sortLeft'])->toBeLessThan($col['perPage']['left'])
                    ->and(abs($col['select']['right'] - $col['column']['right']))->toBeLessThanOrEqual(TOP_BAR_EDGE_TOLERANCE, "pemilih rata kanan kolom {$index} di {$width}px");
            } else {
                // Bentuk tabel: "Baris per halaman" di kiri atas tabel.
                expect(abs($col['perPage']['left'] - $col['column']['left']))->toBeLessThanOrEqual(TOP_BAR_EDGE_TOLERANCE, "per-page kiri kolom {$index} di {$width}px");
            }
        }
        expect($width === 1600 ? $g['cols'][0]['column']['width'] : 0)->toBeGreaterThanOrEqual($width === 1600 ? ASSISTANTS_THRESHOLD : 0, '1600px = bentuk tabel')
            ->and($width < 1600 ? $g['cols'][0]['column']['width'] : 0)->toBeLessThan(ASSISTANTS_THRESHOLD);
    } else {
        // Ponsel: cari selebar layar (setara lebar bingkai); pemilih per-page rata kanan bingkai.
        expect(abs($g['searchField']['left'] - $g['frame']['left']))->toBeLessThanOrEqual(TOP_BAR_EDGE_TOLERANCE)
            ->and(abs($g['searchField']['right'] - $g['frame']['right']))->toBeLessThanOrEqual(TOP_BAR_EDGE_TOLERANCE)
            ->and(abs($g['cols'][0]['select']['right'] - $g['frame']['right']))->toBeLessThanOrEqual(TOP_BAR_EDGE_TOLERANCE);
    }
})->with(['dokter', 'asisten'])->with([390, 768, 1024, 1440, 1600, 1920]);

it('D-331, D-332: staff/delegations — mengganti "Baris per halaman" kembali ke halaman 1 (1440) dan di 390 mempertahankan tab=permintaan', function (string $role) {
    [$delegationsKey, $requestsKey] = topBarDelegations($role);

    $page = topBarPage('/staff/delegations?'.($role === 'asisten' ? 'my_delegations_page' : 'delegations_page').'=2', 1440, '@delegations-heading');
    $page->click('[aria-labelledby="delegations-h"] [data-slot="data-table-per-page"] [role="combobox"]')
        ->click('[role="option"]:has-text("20")')
        ->assertQueryStringHas($delegationsKey, '20')
        ->assertQueryStringMissing($role === 'asisten' ? 'my_delegations_page' : 'delegations_page');

    $phone = topBarPage('/staff/delegations?tab=permintaan&'.($role === 'asisten' ? 'my_requests_page' : 'requests_page').'=2', 390, '@delegation-requests-heading');
    $phone->click('[aria-labelledby="delegation-requests-h"] [data-slot="data-table-per-page"] [role="combobox"]')
        ->click('[role="option"]:has-text("20")')
        ->assertQueryStringHas($requestsKey, '20')
        ->assertQueryStringHas('tab', 'permintaan')
        ->assertQueryStringMissing($role === 'asisten' ? 'my_requests_page' : 'requests_page')
        ->assertAttribute('@delegations-view-permintaan', 'aria-checked', 'true');
})->with(['dokter', 'asisten']);

it('D-331, D-332, design/07 §5: staff/delegations 390px — urutan Tab cari → segmen → "Urutkan menurut" → "Baris per halaman" → tabel, cincin fokus di tiap perhentian', function (string $role) {
    topBarDelegations($role);

    $page = topBarPage('/staff/delegations', 390, '@delegations-heading');
    $page->script("() => document.querySelector('#delegation-search').focus()");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('#delegation-search', ['Tab'])
        ->assertScript('document.activeElement.getAttribute("role")', 'radio')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('[data-test="delegations-view-switch"] [role="radio"][aria-checked="true"]', ['Tab'])
        ->assertScript('document.querySelector(`label[for="${document.activeElement.id}"]`)?.textContent', 'Urutkan menurut')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('[aria-labelledby="delegations-h"] [data-slot="data-table-controls"] > :nth-child(1) [role="combobox"]', ['Tab'])
        ->assertScript('document.querySelector(`label[for="${document.activeElement.id}"]`)?.textContent', 'Baris per halaman')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    // Perhentian berikutnya ada SESUDAH "Baris per halaman" menurut urutan DOM dan bukan kontrol bar atas lagi. Dokter: tombol
    // dalam baris tabel; asisten: baris ponsel tanpa tombol (Detail hanya di bentuk tabel), jadi perhentian jatuh ke paginasi bawah.
    $page->keys('[aria-labelledby="delegations-h"] [data-slot="data-table-per-page"] [role="combobox"]', ['Tab'])
        ->assertScript('(document.querySelector(\'[aria-labelledby="delegations-h"] [data-slot="data-table-per-page"] [role="combobox"]\').compareDocumentPosition(document.activeElement) & Node.DOCUMENT_POSITION_FOLLOWING) !== 0', true)
        ->assertScript('document.activeElement.closest(\'[data-slot="data-table-controls"]\') === null', true)
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    if ($role === 'dokter') {
        $page->assertScript('document.activeElement.closest(\'[data-test="delegation-table"]\') !== null', true);
    }
})->with(['dokter', 'asisten']);
