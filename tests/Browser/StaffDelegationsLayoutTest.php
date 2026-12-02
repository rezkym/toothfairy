<?php

use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalEditDelegationRequest;
use App\Models\User;
use App\Support\ListPagination;

/**
 * D-332 (keputusan user 2 Des 2026), mengikuti pola D-330: `staff/delegations` — Delegasi (kiri) dan Permintaan (kanan) berdampingan
 * mulai 768px di bawah satu bar cari; bentuk ringkas selama KOLOM sempit (<35rem = 560px) dan tabel biasa mulai kolom 35rem
 * (layar ≈1472px); di bentuk tabel kolom yang tidak muat (Field, Cabang, Alasan) disembunyikan dan pindah ke dialog/sheet lewat
 * tombol "Detail"; di ponsel (<768px) satu daftar sekali waktu lewat segmen "Delegasi (n) | Permintaan (n)" yang tersimpan di URL
 * (`?tab=permintaan`). Kelas dibuktikan Vitest; di sini hanya yang butuh peramban sungguhan (letak, ukuran, keterlihatan, fokus,
 * kunci `tab` bertahan setelah aksi). Fixture mandiri (file test lain tidak dimuat pada proses paralel).
 */
const DELEGATIONS_LAYOUT_TOTAL = ListPagination::PER_PAGE + 1;

/** Ambang container `--container-table` (35rem × 16px) yang dikunci `resources/css/app.css`. */
const DELEGATIONS_LAYOUT_THRESHOLD = 560;

/** Dokter dengan 11 asisten; tiap asisten punya satu delegasi dan satu permintaan Menunggu (dua halaman tiap daftar). */
function delegationsLayoutDoctor(): User
{
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create(['name' => 'Cabang Cempaka Putih', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    foreach (range(1, DELEGATIONS_LAYOUT_TOTAL) as $number) {
        $assistant = User::factory()->assistantOf($owner->doctor, $branch)->withCurrentConsent()
            ->create(['name' => sprintf('Asisten %02d Dengan Nama Panjang', $number)]);
        MedicalEditDelegation::factory()->create([
            'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'assistant_user_id' => $assistant->id,
            'allowed_fields' => ['complaint', 'diagnosis', 'odontogram'], 'valid_until' => '2036-11-20 09:00:00',
        ]);
        MedicalEditDelegationRequest::factory()->create([
            'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'assistant_user_id' => $assistant->id,
            'requested_fields' => ['complaint', 'odontogram'], 'requested_valid_until' => '2036-11-20 09:00:00',
            'reason' => 'Membantu melengkapi catatan kunjungan.',
        ]);
    }
    test()->actingAs($owner);

    return $owner;
}

/** Asisten dengan 11 delegasi dan 11 permintaan (satu cabang berbeda untuk tiap pasangan; satu dokter). */
function delegationsLayoutAssistant(): User
{
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $owner->doctor->update(['display_name' => 'drg. Rina']);
    $assistant = null;
    foreach (range(1, DELEGATIONS_LAYOUT_TOTAL) as $number) {
        $branch = Branch::factory()->create(['name' => sprintf('Cabang %02d Dengan Nama Panjang', $number), 'timezone' => 'Asia/Makassar']);
        DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
        $assistant ??= User::factory()->assistantOf($owner->doctor, $branch)->withCurrentConsent()->create(['name' => 'Sari Asisten']);
        MedicalEditDelegation::factory()->create([
            'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'assistant_user_id' => $assistant->id,
            'allowed_fields' => ['complaint', 'diagnosis'], 'valid_until' => '2036-11-20 09:00:00',
        ]);
        MedicalEditDelegationRequest::factory()->create([
            'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'assistant_user_id' => $assistant->id,
            'requested_fields' => ['complaint'], 'requested_valid_until' => '2036-11-20 09:00:00',
            'reason' => 'Membantu melengkapi catatan kunjungan.',
        ]);
    }
    test()->actingAs($assistant);

    return $assistant;
}

function delegationsLayoutPage(int $width, string $query = '', string $request = 'delegation-request'): mixed
{
    return visit('/staff/delegations'.$query)->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertPresent('@delegation-table')->assertPresent("@{$request}-table");
}

/** Letak dan bentuk dua tabel: posisi seksi, lebar kolom (container), bentuk (tabel/daftar), gulir bingkai dan halaman, kolom tersembunyi. */
const DELEGATIONS_LAYOUT_GEOMETRY = <<<'JS'
() => {
    const visible = (element) => element !== null && element.offsetParent !== null && element.getBoundingClientRect().width > 0;
    const requestTestId = document.querySelector('[data-test="my-delegation-request-table"]') !== null ? 'my-delegation-request' : 'delegation-request';
    // Lebar minimum tabel = min-content (tabel biasa w-full selalu selebar kolom, jadi lebar terukur tidak menunjukkan sisa).
    const minContentWidth = (table) => {
        if (table === null) {
            throw new Error('elemen <table> tidak ditemukan untuk ukuran minimum');
        }
        const before = table.style.width;
        table.style.width = 'min-content';
        const width = table.getBoundingClientRect().width;
        table.style.width = before;

        return width;
    };
    const read = (name) => {
        const table = document.querySelector(`[data-test="${name}-table"]`);
        const section = table.closest('section');
        const root = table.closest('.\\@container');
        const frame = table.closest('[data-slot="table-frame"]');
        const box = section.getBoundingClientRect();
        const head = table.querySelector('thead');
        const row = table.querySelector('tbody tr');
        const heads = [...table.querySelectorAll('thead th')].map((th) => ({ text: th.textContent.trim(), shown: visible(th) && getComputedStyle(th).display !== 'none' }));
        const detail = table.querySelector('[data-test^="view-"][data-test*="-detail-"]');
        const rowBox = row.getBoundingClientRect();
        const last = [...row.children].filter(visible).pop();

        return {
            visible: visible(section),
            top: box.top, left: box.left, width: box.width,
            container: root.getBoundingClientRect().width,
            headerShown: head !== null && getComputedStyle(head).position !== 'absolute',
            rowDisplay: getComputedStyle(row).display,
            frameScrolls: frame.scrollWidth > frame.clientWidth,
            sortSelectShown: [...section.querySelectorAll('label')].some((label) => label.textContent === 'Urutkan menurut' && visible(label)),
            heads,
            detailShown: detail !== null && visible(detail),
            detailHeight: detail !== null && visible(detail) ? detail.getBoundingClientRect().height : 0,
            minWidth: minContentWidth(table.matches('table') ? table : table.querySelector('table')),
            slack: last ? Math.round(rowBox.right - last.getBoundingClientRect().right) : 0,
        };
    };

    return {
        delegations: read('delegation'),
        requests: read(requestTestId),
        pageScrolls: document.documentElement.scrollWidth > window.innerWidth,
        segment: visible(document.querySelector('[data-test="delegations-view-switch"]')),
    };
}
JS;

it('D-332: 1600px dokter — Delegasi kiri dan Permintaan kanan, sejajar, sama lebar, tabel biasa tanpa Field/Cabang/Alasan, tombol Detail, tanpa gulir', function () {
    delegationsLayoutDoctor();

    $page = delegationsLayoutPage(1600);
    $geometry = $page->script(DELEGATIONS_LAYOUT_GEOMETRY);
    $delegations = $geometry['delegations'];
    $requests = $geometry['requests'];
    $shown = fn (array $list): array => collect($list['heads'])->where('shown', true)->pluck('text')->all();

    expect($delegations['visible'] && $requests['visible'])->toBeTrue()
        ->and(abs($delegations['top'] - $requests['top']))->toBeLessThanOrEqual(1)
        ->and($delegations['left'])->toBeLessThan($requests['left'])
        ->and(abs($delegations['width'] - $requests['width']))->toBeLessThanOrEqual(1)
        ->and($delegations['container'])->toBeGreaterThanOrEqual(DELEGATIONS_LAYOUT_THRESHOLD)
        ->and($delegations['headerShown'] && $requests['headerShown'])->toBeTrue('judul kolom terlihat = bentuk tabel')
        ->and($delegations['rowDisplay'])->toBe('table-row')
        ->and($requests['rowDisplay'])->toBe('table-row')
        ->and($delegations['frameScrolls'] || $requests['frameScrolls'])->toBeFalse('bingkai tabel tidak bergulir ke samping')
        ->and($geometry['pageScrolls'])->toBeFalse()
        ->and($geometry['segment'])->toBeFalse('segmen hanya di ponsel')
        ->and($shown($delegations))->not->toContain('Field')->not->toContain('Cabang')
        ->and($shown($requests))->not->toContain('Field')->not->toContain('Cabang')->not->toContain('Alasan')
        ->and($delegations['detailShown'] && $requests['detailShown'])->toBeTrue('tombol Detail terlihat di bentuk tabel')
        ->and($delegations['detailHeight'])->toBeGreaterThanOrEqual(32)
        ->and($requests['detailHeight'])->toBeGreaterThanOrEqual(32);
    $page->assertSeeIn('main h2:has-text("Delegasi")', 'Delegasi')->assertSeeIn('main h2:has-text("Permintaan")', 'Permintaan')
        ->assertSeeIn('[data-test="delegation-table-pagination"] [data-slot="pagination-range"]', '1–10 dari '.DELEGATIONS_LAYOUT_TOTAL)
        ->assertSeeIn('[data-test="delegation-request-table-pagination"] [data-slot="pagination-range"]', '1–10 dari '.DELEGATIONS_LAYOUT_TOTAL)
        ->assertNoConsoleLogs();
    // Satu bar cari untuk dua daftar, di atas keduanya.
    expect($page->script('() => document.querySelectorAll(\'input[type="search"]\').length'))->toBe(1)
        ->and($page->script('() => document.querySelector("#delegation-search").getBoundingClientRect().bottom <= document.querySelector("[data-test=\"delegation-table\"]").getBoundingClientRect().top'))->toBeTrue();
});

it('D-332 (R5): 1472px, 1600px, dan 1920px — dokter dan asisten: kolom bentuk tabel tanpa gulir, sisa lebar tabel (kolom − lebar minimum) ≥100px', function (string $audience) {
    $audience === 'dokter' ? delegationsLayoutDoctor() : delegationsLayoutAssistant();

    $page = visit('/staff/delegations');
    foreach ([1472, 1600, 1920] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent('@delegation-table');
        $geometry = $page->script(DELEGATIONS_LAYOUT_GEOMETRY);

        foreach (['delegations', 'requests'] as $list) {
            $slack = $geometry[$list]['container'] - $geometry[$list]['minWidth'];
            expect($geometry[$list]['headerShown'])->toBeTrue("{$audience}, layar {$width}, {$list}")
                ->and($geometry[$list]['frameScrolls'])->toBeFalse("{$audience}, layar {$width}, {$list}")
                ->and($slack)->toBeGreaterThanOrEqual(100, "{$audience}, layar {$width}, {$list}: kolom {$geometry[$list]['container']}px − minimum {$geometry[$list]['minWidth']}px")
                ->and($geometry[$list]['slack'])->toBeGreaterThanOrEqual(0, "{$audience}, layar {$width}, {$list}");
        }
        expect($geometry['pageScrolls'])->toBeFalse("{$audience}, layar {$width}");
    }
})->with(['dokter', 'asisten']);

it('D-332: 1600px asisten — tabel Delegasi dan Permintaan saya berdampingan sebagai tabel biasa, tanpa gulir, kolom Aksi dan tombol Detail terlihat', function () {
    delegationsLayoutAssistant();

    $page = delegationsLayoutPage(1600, '', 'my-delegation-request');
    $geometry = $page->script(DELEGATIONS_LAYOUT_GEOMETRY);
    $shown = fn (array $list): array => collect($list['heads'])->where('shown', true)->pluck('text')->all();

    expect($geometry['delegations']['visible'] && $geometry['requests']['visible'])->toBeTrue()
        ->and(abs($geometry['delegations']['top'] - $geometry['requests']['top']))->toBeLessThanOrEqual(1)
        ->and($geometry['delegations']['left'])->toBeLessThan($geometry['requests']['left'])
        ->and($geometry['delegations']['rowDisplay'])->toBe('table-row')
        ->and($geometry['requests']['rowDisplay'])->toBe('table-row')
        ->and($geometry['delegations']['frameScrolls'] || $geometry['requests']['frameScrolls'])->toBeFalse()
        ->and($geometry['pageScrolls'])->toBeFalse()
        ->and($shown($geometry['delegations']))->not->toContain('Field')->not->toContain('Cabang')->toContain('Aksi')
        ->and($shown($geometry['requests']))->not->toContain('Field')->not->toContain('Cabang')->toContain('Aksi')
        ->and($geometry['delegations']['detailShown'] && $geometry['requests']['detailShown'])->toBeTrue();
    $page->assertNoConsoleLogs();
});

it('D-332: 768px, 1024px, 1280px, dan 1440px — dokter dan asisten tetap berdampingan, bentuk daftar ringkas (semua data, tanpa Detail), tanpa gulir halaman maupun bingkai', function () {
    delegationsLayoutDoctor();

    foreach ([768, 1024, 1280, 1440] as $width) {
        $page = delegationsLayoutPage($width);
        $geometry = $page->script(DELEGATIONS_LAYOUT_GEOMETRY);
        $delegations = $geometry['delegations'];
        $requests = $geometry['requests'];

        expect($delegations['visible'] && $requests['visible'])->toBeTrue("lebar {$width}")
            ->and(abs($delegations['top'] - $requests['top']))->toBeLessThanOrEqual(1, "lebar {$width}")
            ->and($delegations['left'])->toBeLessThan($requests['left'])
            ->and(abs($delegations['width'] - $requests['width']))->toBeLessThanOrEqual(1, "lebar {$width}")
            ->and($delegations['container'])->toBeLessThan(DELEGATIONS_LAYOUT_THRESHOLD, "lebar {$width}")
            ->and($delegations['headerShown'] || $requests['headerShown'])->toBeFalse("lebar {$width}: judul kolom sr-only")
            ->and($delegations['rowDisplay'])->toBe('grid', "lebar {$width}")
            ->and($requests['rowDisplay'])->toBe('grid', "lebar {$width}")
            ->and($delegations['sortSelectShown'] && $requests['sortSelectShown'])->toBeTrue("lebar {$width}: pengganti tombol urut")
            ->and($delegations['detailShown'] || $requests['detailShown'])->toBeFalse("lebar {$width}: Detail hanya di bentuk tabel")
            ->and($delegations['frameScrolls'] || $requests['frameScrolls'])->toBeFalse("lebar {$width}: bingkai")
            ->and($geometry['pageScrolls'])->toBeFalse("lebar {$width}: halaman")
            ->and($geometry['segment'])->toBeFalse("lebar {$width}: segmen hanya di ponsel");
        // Field, Cabang, dan Alasan tetap terlihat di bentuk ringkas.
        expect($page->script('() => [...document.querySelectorAll(\'[data-test$="-fields"], [data-test$="-branch"], [data-test$="-reason"]\')].filter((el) => el.closest("tbody")).every((el) => el.offsetParent !== null)'))->toBeTrue("lebar {$width}: semua data tampil");
        expect($page->script('() => [...document.querySelectorAll(\'[data-test$="-table-pagination"]\')].every((bar) => bar.scrollWidth <= bar.clientWidth + 1)'))->toBeTrue("lebar {$width}");
        $page->assertNoConsoleLogs()->screenshot(filename: "d332-delegations-{$width}");
    }
});

it('D-332: bentuk mengikuti LEBAR KOLOM — tabel biasa tepat bila lebar kolom ≥ 560px (layar ≈1472px dengan sidebar 248px), daftar ringkas di bawahnya (dokter dan asisten)', function (string $audience) {
    $audience === 'dokter' ? delegationsLayoutDoctor() : delegationsLayoutAssistant();

    $page = visit('/staff/delegations');
    foreach ([1024, 1280, 1440, 1472, 1536, 1600, 1920] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent('@delegation-table');
        $geometry = $page->script(DELEGATIONS_LAYOUT_GEOMETRY);

        foreach (['delegations', 'requests'] as $list) {
            expect($geometry[$list]['headerShown'])->toBe($geometry[$list]['container'] >= DELEGATIONS_LAYOUT_THRESHOLD, "{$audience}, layar {$width}, {$list}: bentuk = lebar kolom {$geometry[$list]['container']}px")
                ->and($geometry[$list]['frameScrolls'])->toBeFalse("{$audience}, layar {$width}, {$list}");
        }
        expect($geometry['pageScrolls'])->toBeFalse("{$audience}, layar {$width}");
    }
})->with(['dokter', 'asisten']);

it('D-332: 390px — segmen "Delegasi (n) | Permintaan (n)" di bawah bar cari, satu daftar terlihat; ketuk Permintaan → URL tab=permintaan, tanpa gulir', function () {
    delegationsLayoutDoctor();

    $page = delegationsLayoutPage(390);
    $page->assertSeeIn('@delegations-view-delegasi', 'Delegasi ('.DELEGATIONS_LAYOUT_TOTAL.')')
        ->assertSeeIn('@delegations-view-permintaan', 'Permintaan ('.DELEGATIONS_LAYOUT_TOTAL.')')
        ->assertAttribute('[data-test="delegations-view-switch"]', 'aria-label', 'Tampilkan daftar')
        ->assertAttribute('@delegations-view-delegasi', 'aria-checked', 'true')
        ->assertAttribute('@delegations-view-permintaan', 'aria-checked', 'false')
        ->assertQueryStringMissing('tab');
    $geometry = $page->script(DELEGATIONS_LAYOUT_GEOMETRY);

    expect($geometry['segment'])->toBeTrue()
        ->and($geometry['delegations']['visible'])->toBeTrue()
        ->and($geometry['requests']['visible'])->toBeFalse('daftar Permintaan tidak terlihat (display:none)')
        ->and($geometry['delegations']['rowDisplay'])->toBe('grid')
        ->and($geometry['pageScrolls'])->toBeFalse()
        ->and($page->script('() => { const s = document.querySelector("#delegation-search").getBoundingClientRect(); const g = document.querySelector(\'[data-test="delegations-view-switch"]\').getBoundingClientRect(); const t = document.querySelector(\'[data-test="delegation-table"]\').getBoundingClientRect(); return s.bottom <= g.top && g.bottom <= t.top; }'))->toBeTrue()
        ->and($page->script('() => Math.round(document.querySelector(\'[data-test="delegations-view-permintaan"]\').getBoundingClientRect().height)'))->toBeGreaterThanOrEqual(44)
        ->and($page->script('() => getComputedStyle(document.querySelector(\'[data-test="delegations-heading"]\')).position'))->toBe('absolute');

    $page->click('@delegations-view-permintaan')->assertQueryStringHas('tab', 'permintaan')
        ->assertAttribute('@delegations-view-permintaan', 'aria-checked', 'true')
        ->assertAttribute('@delegations-view-delegasi', 'aria-checked', 'false');
    $geometry = $page->script(DELEGATIONS_LAYOUT_GEOMETRY);

    expect($geometry['requests']['visible'])->toBeTrue()
        ->and($geometry['delegations']['visible'])->toBeFalse()
        ->and($geometry['requests']['rowDisplay'])->toBe('grid')
        ->and($geometry['pageScrolls'])->toBeFalse()
        ->and($page->script('() => getComputedStyle(document.querySelector(\'[data-test="delegation-requests-heading"]\')).position'))->toBe('absolute');

    $page->click('@delegations-view-delegasi')->assertQueryStringMissing('tab')->assertAttribute('@delegations-view-delegasi', 'aria-checked', 'true');
    $page->assertNoConsoleLogs();
});

it('D-332: 390px — segmen Permintaan bertahan saat pindah halaman, cari, dan Reset; jumlah pada segmen mengikuti hasil cari', function () {
    delegationsLayoutDoctor();

    $page = delegationsLayoutPage(390, '?tab=permintaan');
    $page->assertAttribute('@delegations-view-permintaan', 'aria-checked', 'true');
    expect($page->script(DELEGATIONS_LAYOUT_GEOMETRY)['requests']['visible'])->toBeTrue();

    $page->click('[data-test="delegation-request-table-pagination"] button[aria-label="Ke halaman berikutnya"]')
        ->assertQueryStringHas('requests_page', '2')->assertQueryStringHas('tab', 'permintaan')
        ->assertAttribute('@delegations-view-permintaan', 'aria-checked', 'true')
        ->assertSeeIn('[data-test="delegation-request-table-pagination"] [data-slot="pagination-range"]', '11–'.DELEGATIONS_LAYOUT_TOTAL.' dari '.DELEGATIONS_LAYOUT_TOTAL);
    expect($page->script(DELEGATIONS_LAYOUT_GEOMETRY)['requests']['visible'])->toBeTrue();

    $page->type('#delegation-search', 'Asisten 01')->assertQueryStringHas('q', 'Asisten 01')->assertQueryStringHas('tab', 'permintaan')
        ->assertQueryStringMissing('requests_page')
        ->assertSeeIn('@delegations-view-delegasi', 'Delegasi (1)')
        ->assertSeeIn('@delegations-view-permintaan', 'Permintaan (1)');
    expect($page->script(DELEGATIONS_LAYOUT_GEOMETRY)['requests']['visible'])->toBeTrue();

    $page->click('@data-table-toolbar-reset')->assertQueryStringMissing('q')->assertQueryStringHas('tab', 'permintaan')
        ->assertAttribute('@delegations-view-permintaan', 'aria-checked', 'true');
    expect($page->script(DELEGATIONS_LAYOUT_GEOMETRY)['requests']['visible'])->toBeTrue();
    $page->assertNoConsoleLogs();
});

it('D-332, design/07 §5: keyboard — Tab dari kolom cari ke segmen (item aktif), cincin fokus 2px; panah memindah fokus dan Enter memilih', function () {
    delegationsLayoutDoctor();

    $page = delegationsLayoutPage(390);
    $page->keys('#delegation-search', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'delegations-view-delegasi')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@delegations-view-delegasi', ['ArrowRight'])
        ->assertScript('document.activeElement.dataset.test', 'delegations-view-permintaan')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->assertQueryStringMissing('tab');
    $page->keys('@delegations-view-permintaan', ['Enter'])
        ->assertQueryStringHas('tab', 'permintaan')
        ->assertAttribute('@delegations-view-permintaan', 'aria-checked', 'true');
    $page->assertNoConsoleLogs();
});

it('D-332: ≥768px judul seksi (h2) berjarak ≥12px dari isi kolomnya di bentuk ringkas (768) dan tabel (1600); di ponsel tetap sr-only', function () {
    delegationsLayoutDoctor();

    foreach ([768, 1600] as $width) {
        $page = delegationsLayoutPage($width);
        $gaps = $page->script(<<<'JS'
() => ['delegations-heading', 'delegation-requests-heading'].map((id) => {
    const heading = document.querySelector(`[data-test="${id}"]`);
    const next = heading.nextElementSibling;

    return { id, position: getComputedStyle(heading).position, gap: next.getBoundingClientRect().top - heading.getBoundingClientRect().bottom };
})
JS);

        foreach ($gaps as $item) {
            expect($item['position'])->not->toBe('absolute', "lebar {$width}: {$item['id']} terlihat")
                ->and($item['gap'])->toBeGreaterThanOrEqual(12, "lebar {$width}: jarak {$item['id']} ke isi kolom");
        }
    }

    $phone = delegationsLayoutPage(390);
    foreach (['delegations-heading', 'delegation-requests-heading'] as $id) {
        expect($phone->script("() => getComputedStyle(document.querySelector('[data-test=\"{$id}\"]')).position"))->toBe('absolute', "390: {$id} sr-only");
    }
});

it('D-332: kunci tab tidak mengubah tata letak ≥768px — ?tab=permintaan di 1600px tetap menampilkan kedua daftar', function () {
    delegationsLayoutDoctor();

    $geometry = delegationsLayoutPage(1600, '?tab=permintaan')->script(DELEGATIONS_LAYOUT_GEOMETRY);

    expect($geometry['delegations']['visible'] && $geometry['requests']['visible'])->toBeTrue()
        ->and($geometry['delegations']['rowDisplay'])->toBe('table-row')
        ->and($geometry['segment'])->toBeFalse();
});

it('D-332: Detail di bentuk tabel — dialog delegasi memuat Field, Cabang, Status, Berlaku sampai; Tutup mengembalikan fokus ke tombol Detail yang membuka', function () {
    delegationsLayoutDoctor();

    $page = delegationsLayoutPage(1600);
    $id = (int) $page->script('() => document.querySelector(\'[data-test^="view-delegation-detail-"]\').dataset.test.replace("view-delegation-detail-", "")');

    // Dibuka dengan keyboard (Enter pada tombol Detail) agar cincin fokus (focus-visible) berlaku pada fokus awal dan fokus kembali.
    $page->script("() => document.querySelector('[data-test=\"view-delegation-detail-{$id}\"]').focus()");
    $page->keys("@view-delegation-detail-{$id}", ['Enter'])
        ->assertPresent('[role="dialog"]')
        ->assertSeeIn('[data-slot="dialog-description"]', 'Delegasi edit')
        ->assertDontSeeIn('[data-slot="dialog-description"]', 'Cabang')
        ->assertSeeIn('[role="dialog"] dt:has-text("Status")', 'Status')
        ->assertSeeIn('[role="dialog"] dt:has-text("Berlaku sampai")', 'Berlaku sampai')
        ->assertSeeIn('[role="dialog"] dt:has-text("Field")', 'Field')
        ->assertSeeIn('[role="dialog"]', 'Keluhan')
        ->assertSeeIn('[role="dialog"] dt:has-text("Cabang")', 'Cabang')
        ->assertSeeIn('@close-delegation-detail-button', 'Tutup')
        ->assertScript('document.activeElement.dataset.test', 'close-delegation-detail-button')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys('@close-delegation-detail-button', ['Enter'])
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', "view-delegation-detail-{$id}")
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->assertNoConsoleLogs();
});

it('D-332, D-174 (a): Detail pada Permintaan dokter membuka sheet D-174 yang sama dengan nama; fokus kembali ke pemicu yang membuka', function () {
    delegationsLayoutDoctor();

    $page = delegationsLayoutPage(1600);
    $id = (int) $page->script('() => document.querySelector(\'[data-test^="view-delegation-request-detail-"]\').dataset.test.replace("view-delegation-request-detail-", "")');

    $page->click("@view-delegation-request-detail-{$id}")
        ->assertPresent('[data-test="delegation-request-sheet"]')
        ->assertPresent('@approve-delegation-request-button')
        ->keys('[data-test="delegation-request-sheet"]', ['Escape'])
        ->assertMissing('[data-test="delegation-request-sheet"]')
        ->assertScript('document.activeElement.dataset.test', "view-delegation-request-detail-{$id}");

    $page->click("@view-delegation-request-{$id}")
        ->assertPresent('[data-test="delegation-request-sheet"]')
        ->keys('[data-test="delegation-request-sheet"]', ['Escape'])
        ->assertScript('document.activeElement.dataset.test', "view-delegation-request-{$id}")
        ->assertNoConsoleLogs();
});

it('D-332: asisten — Detail pada delegasi dan permintaan sendiri membuka dialog (Alasan tampil di permintaan); fokus kembali ke Detail', function () {
    delegationsLayoutAssistant();

    $page = delegationsLayoutPage(1600, '', 'my-delegation-request');
    $delegation = (int) $page->script('() => document.querySelector(\'[data-test^="view-delegation-detail-"]\').dataset.test.replace("view-delegation-detail-", "")');
    $request = (int) $page->script('() => document.querySelector(\'[data-test^="view-my-delegation-request-detail-"]\').dataset.test.replace("view-my-delegation-request-detail-", "")');

    $page->click("@view-delegation-detail-{$delegation}")
        ->assertSeeIn('[role="dialog"]', 'drg. Rina')
        ->assertSeeIn('[data-slot="dialog-description"]', 'Delegasi edit')
        ->assertDontSeeIn('[data-slot="dialog-description"]', 'Cabang')
        ->press('@close-delegation-detail-button')
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', "view-delegation-detail-{$delegation}");

    $page->click("@view-my-delegation-request-detail-{$request}")
        ->assertSeeIn('[data-slot="dialog-description"]', 'Permintaan delegasi edit')
        ->assertDontSeeIn('[data-slot="dialog-description"]', 'Cabang')
        ->assertSeeIn('[role="dialog"]', 'Alasan')
        ->assertSeeIn('[role="dialog"]', 'Membantu melengkapi catatan kunjungan.')
        ->press('@close-delegation-detail-button')
        ->assertScript('document.activeElement.dataset.test', "view-my-delegation-request-detail-{$request}")
        ->assertNoConsoleLogs();
});

it('D-332, D-87/D-174: 390px — Setujui dari sheet pada segmen Permintaan: toast, URL dan segmen tetap Permintaan, fokus ke judul seksi Permintaan (sr-only; seksi tetap ada karena masih ada permintaan lain)', function () {
    delegationsLayoutDoctor();

    $page = delegationsLayoutPage(390, '?tab=permintaan');
    $id = (int) $page->script('() => document.querySelector(\'[data-test^="view-delegation-request-"]\').dataset.test.replace("view-delegation-request-", "")');

    $page->click("@view-delegation-request-{$id}")
        ->assertPresent('[data-test="delegation-request-sheet"]')
        ->press('@approve-delegation-request-button')
        ->assertSee('berhasil disetujui.')
        ->assertMissing('[data-test="delegation-request-sheet"]')
        ->assertQueryStringHas('tab', 'permintaan')
        ->assertAttribute('@delegations-view-permintaan', 'aria-checked', 'true');
    expect($page->script(DELEGATIONS_LAYOUT_GEOMETRY)['requests']['visible'])->toBeTrue()
        ->and($page->script('() => document.activeElement.dataset.test'))->toBe('delegation-requests-heading');
    $page->assertNoConsoleLogs();
});

it('D-332, D-87/D-174: 390px — Tolak dari sheet pada segmen Permintaan: toast, segmen tetap Permintaan, fokus ke judul seksi Permintaan', function () {
    delegationsLayoutDoctor();

    $page = delegationsLayoutPage(390, '?tab=permintaan');
    $id = (int) $page->script('() => document.querySelector(\'[data-test^="view-delegation-request-"]\').dataset.test.replace("view-delegation-request-", "")');

    $page->click("@view-delegation-request-{$id}")
        ->click('@reject-delegation-request-button')
        ->fill('#review_note', 'Belum diperlukan untuk kunjungan ini.')
        ->press('@confirm-reject-delegation-request-button')
        ->assertSee('berhasil ditolak.')
        ->assertMissing('[role="dialog"]')
        ->assertQueryStringHas('tab', 'permintaan')
        ->assertAttribute('@delegations-view-permintaan', 'aria-checked', 'true');
    expect($page->script(DELEGATIONS_LAYOUT_GEOMETRY)['requests']['visible'])->toBeTrue()
        ->and($page->script('() => document.activeElement.dataset.test'))->toBe('delegation-requests-heading');
    $page->assertNoConsoleLogs();
});

it('D-332: 390px — Cabut dari segmen Delegasi: toast, segmen tetap Delegasi tanpa kunci tab', function () {
    delegationsLayoutDoctor();

    $page = delegationsLayoutPage(390);
    $id = (int) $page->script('() => document.querySelector(\'[data-test^="revoke-delegation-"]\').dataset.test.replace("revoke-delegation-", "")');
    $page->click("@revoke-delegation-{$id}")->assertPresent('[role="dialog"]')
        ->press('@confirm-revoke-delegation-button')
        ->assertSee('berhasil dicabut.')
        ->assertMissing('[role="dialog"]')
        ->assertQueryStringMissing('tab')
        ->assertAttribute('@delegations-view-delegasi', 'aria-checked', 'true');
    expect($page->script(DELEGATIONS_LAYOUT_GEOMETRY)['delegations']['visible'])->toBeTrue();
    $page->assertNoConsoleLogs();
});

it('D-332 (B3): kunci tab=permintaan bertahan setelah Cabut (1440px, kedua daftar terlihat) dan setelah Beri delegasi (390px)', function () {
    delegationsLayoutDoctor();

    $page = delegationsLayoutPage(1440, '?tab=permintaan');
    $id = (int) $page->script('() => document.querySelector(\'[data-test^="revoke-delegation-"]\').dataset.test.replace("revoke-delegation-", "")');
    $page->click("@revoke-delegation-{$id}")->assertPresent('[role="dialog"]')
        ->press('@confirm-revoke-delegation-button')
        ->assertSee('berhasil dicabut.')
        ->assertMissing('[role="dialog"]')
        ->assertQueryStringHas('tab', 'permintaan');

    // Beri delegasi: dokter dengan satu asisten tanpa delegasi, dibuka dari segmen Permintaan di ponsel.
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create(['name' => 'Cabang Cempaka Putih', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    $assistant = User::factory()->assistantOf($owner->doctor, $branch)->withCurrentConsent()->create(['name' => 'Budi Asisten']);
    MedicalEditDelegationRequest::factory()->create([
        'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'assistant_user_id' => $assistant->id,
        'requested_fields' => ['complaint'], 'requested_valid_until' => '2036-11-20 09:00:00',
    ]);
    test()->actingAs($owner);

    $page = delegationsLayoutPage(390, '?tab=permintaan');
    // Jeda 0,3 dtk agar animasi buka sheet selesai sebelum Select dibuka (pola StaffDelegationsIndexTest).
    $page->click('@grant-delegation-button')->wait(0.3)
        ->click('#assistant_option')->click('[role="option"]:has-text("Budi Asisten")')
        ->click('@field-option-diagnosis')
        ->fill('#valid_until', '2036-11-20T17:00')
        ->press('@save-delegation-button')
        ->assertSee('Delegasi edit untuk Budi Asisten berhasil diberikan.')
        ->assertMissing('[role="dialog"]')
        ->assertQueryStringHas('tab', 'permintaan')
        ->assertAttribute('@delegations-view-permintaan', 'aria-checked', 'true')
        ->assertNoConsoleLogs();
    expect($page->script(DELEGATIONS_LAYOUT_GEOMETRY)['requests']['visible'])->toBeTrue();
});

it('D-332 (§1.6): asisten 390px — Ajukan permintaan dari segmen Permintaan mempertahankan tab=permintaan', function () {
    delegationsLayoutAssistant();

    $page = delegationsLayoutPage(390, '?tab=permintaan', 'my-delegation-request');
    $page->assertAttribute('@delegations-view-permintaan', 'aria-checked', 'true')
        ->click('@request-delegation-button')->assertPresent('[role="dialog"]')
        ->click('@field-option-diagnosis')
        ->fill('#requested_valid_until', '2036-11-20T17:00')
        ->fill('#reason', 'Membantu melengkapi diagnosis.')
        ->press('@save-delegation-request-button')
        ->assertSee('Permintaan delegasi edit berhasil diajukan.')
        ->assertMissing('[role="dialog"]')
        ->assertQueryStringHas('tab', 'permintaan')
        ->assertAttribute('@delegations-view-permintaan', 'aria-checked', 'true');
    expect($page->script(DELEGATIONS_LAYOUT_GEOMETRY)['requests']['visible'])->toBeTrue();
    $page->assertNoConsoleLogs();
});

it('D-332: dokter tanpa permintaan — kolom Permintaan tetap tampil dengan "Belum ada permintaan delegasi." (berdampingan di 1600px, segmen Permintaan (0) di 390px)', function () {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create(['name' => 'Cabang Cempaka Putih', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    $assistant = User::factory()->assistantOf($owner->doctor, $branch)->withCurrentConsent()->create(['name' => 'Sari Asisten']);
    MedicalEditDelegation::factory()->create([
        'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'assistant_user_id' => $assistant->id,
        'allowed_fields' => ['complaint'], 'valid_until' => '2036-11-20 09:00:00',
    ]);
    test()->actingAs($owner);

    visit('/staff/delegations')->resize(1600, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertSeeIn('main h2:has-text("Permintaan")', 'Permintaan')
        ->assertSee('Belum ada permintaan delegasi.')
        ->assertNoConsoleLogs();

    visit('/staff/delegations?tab=permintaan')->resize(390, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertSeeIn('@delegations-view-permintaan', 'Permintaan (0)')
        ->assertSee('Belum ada permintaan delegasi.')
        ->assertNoConsoleLogs();
});

it('D-332 (R5 temuan 4): 1600px ?delegations_sort=branch — urutan baris mengikuti Cabang walau judul Cabang tersembunyi, tanpa galat konsol', function () {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $assistant = null;
    // Urutan pembuatan berbeda dari urutan nama agar urut menurut cabang terbukti, bukan kebetulan urutan id.
    foreach (['Cabang C', 'Cabang A', 'Cabang B'] as $name) {
        $branch = Branch::factory()->create(['name' => $name, 'timezone' => 'Asia/Jakarta']);
        DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
        $assistant ??= User::factory()->assistantOf($owner->doctor, $branch)->withCurrentConsent()->create(['name' => 'Sari Asisten']);
        MedicalEditDelegation::factory()->create([
            'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'assistant_user_id' => $assistant->id,
            'allowed_fields' => ['complaint'], 'valid_until' => '2036-11-20 09:00:00',
        ]);
    }
    test()->actingAs($owner);

    $page = visit('/staff/delegations?delegations_sort=branch')->resize(1600, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent('@delegation-table');
    $geometry = $page->script(DELEGATIONS_LAYOUT_GEOMETRY);

    expect($geometry['delegations']['headerShown'])->toBeTrue('bentuk tabel')
        ->and(collect($geometry['delegations']['heads'])->where('shown', true)->pluck('text')->all())->not->toContain('Cabang')
        ->and($page->script('() => [...document.querySelectorAll(\'[data-test="delegation-table"] tbody [data-test$="-branch"]\')].map((cell) => cell.textContent.trim())'))
        ->toBe(['Cabang A', 'Cabang B', 'Cabang C']);
    $page->assertNoConsoleLogs();
});
