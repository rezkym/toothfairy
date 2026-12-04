<?php

use App\Enums\AssignmentStatus;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorAssistantInvite;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Support\ListPagination;

/**
 * D-330 (keputusan user 1 Des 2026): `staff/assistants` — Asisten (kiri) dan Undangan (kanan) berdampingan mulai 768px di bawah satu
 * bar cari; bentuk daftar ringkas selama kolom sempit (<35rem = 560px, mengikuti lebar KOLOM, bukan layar) dan tabel biasa mulai kolom
 * 35rem (layar ≈1472px dengan sidebar 248px; tabel butuh 507–546px, jadi 29rem/464px di layar 1280px membuat bingkai bergulir); di ponsel (<768px) satu daftar sekali waktu lewat segmen "Asisten (n) | Undangan (n)"
 * yang tersimpan di URL (`?tab=undangan`). Bentuk dan kelas dibuktikan Vitest (`pages/staff/assistants/index.test.tsx`,
 * `ui/table.test.tsx`, `data-table.test.tsx`); di sini hanya yang butuh peramban sungguhan (letak, ukuran, keterlihatan, fokus).
 * Fixture mandiri (file test lain tidak dimuat pada proses paralel).
 */
const ASSISTANTS_LAYOUT_TOTAL = ListPagination::PER_PAGE + 1;

/** Ambang container `--container-table` (35rem × 16px) yang dikunci `resources/css/app.css`. */
const ASSISTANTS_LAYOUT_THRESHOLD = 560;

/** Dokter dengan 11 asisten dan 11 undangan (dua halaman tiap daftar); status "Perlu Konfigurasi" (badge terlebar) ikut ada. */
function assistantsLayoutDoctor(): User
{
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create(['name' => 'Cabang Cempaka Putih', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    foreach (range(1, ASSISTANTS_LAYOUT_TOTAL) as $number) {
        DoctorAssistantAssignment::factory()->create([
            'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id,
            'status' => $number % 2 === 0 ? AssignmentStatus::PendingConfiguration : AssignmentStatus::Active,
            'assistant_user_id' => User::factory()->create(['name' => sprintf('Asisten %02d Dengan Nama Panjang', $number)])->id,
            'created_at' => '2026-11-07 20:30:00',
        ]);
        DoctorAssistantInvite::factory()->create([
            'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'expires_at' => now()->addDays($number + 1),
        ]);
    }
    test()->actingAs($owner);

    return $owner;
}

/**
 * Halaman `staff/assistants` di `$width`. Pola K1 (08 §3 [D-111] butir 2): loop lebar memanggilnya dengan `$page = null` pada
 * lebar pertama (satu `visit`), lalu menyerahkan `$page` itu kembali pada lebar berikutnya: `resize` + `navigate` (pemuatan ulang
 * penuh; `$query` boleh berbeda per putaran).
 */
function assistantsLayoutPage(int $width, string $query = '', mixed $page = null): mixed
{
    $page = $page === null
        ? visit('/staff/assistants'.$query)->resize($width, 900)->refresh()
        : $page->resize($width, 900)->navigate('/staff/assistants'.$query);

    return $page->assertNoJavaScriptErrors()->assertPresent('@assistant-table')->assertPresent('@invite-table');
}

/** Letak dan bentuk dua tabel: posisi seksi, lebar kolom (container), bentuk (tabel/daftar), gulir bingkai dan halaman. */
const ASSISTANTS_LAYOUT_GEOMETRY = <<<'JS'
() => {
    const visible = (element) => element.offsetParent !== null && element.getBoundingClientRect().width > 0;
    const read = (name) => {
        const table = document.querySelector(`[data-test="${name}-table"]`);
        const section = table.closest('section');
        const root = table.closest('.\\@container');
        const frame = table.closest('[data-slot="table-frame"]');
        const box = section.getBoundingClientRect();
        const head = table.querySelector('thead');
        const row = table.querySelector('tbody tr');

        return {
            visible: visible(section),
            top: box.top, left: box.left, width: box.width,
            container: root.getBoundingClientRect().width,
            headerShown: head !== null && getComputedStyle(head).position !== 'absolute',
            rowDisplay: getComputedStyle(row).display,
            frameScrolls: frame.scrollWidth > frame.clientWidth,
            sortSelectShown: [...section.querySelectorAll('label')].some((label) => label.textContent === 'Urutkan menurut' && visible(label)),
        };
    };

    return {
        assistants: read('assistant'),
        invites: read('invite'),
        pageScrolls: document.documentElement.scrollWidth > window.innerWidth,
        segment: (() => { const group = document.querySelector('[data-test="assistants-view-switch"]'); return visible(group); })(),
    };
}
JS;

it('D-330: 1600px — Asisten kiri dan Undangan kanan, sejajar, sama lebar, tabel biasa (judul kolom terlihat), tanpa gulir', function () {
    assistantsLayoutDoctor();

    $page = assistantsLayoutPage(1600);
    $geometry = $page->script(ASSISTANTS_LAYOUT_GEOMETRY);
    $assistants = $geometry['assistants'];
    $invites = $geometry['invites'];

    expect($assistants['visible'] && $invites['visible'])->toBeTrue()
        ->and(abs($assistants['top'] - $invites['top']))->toBeLessThanOrEqual(1)
        ->and($assistants['left'])->toBeLessThan($invites['left'])
        ->and(abs($assistants['width'] - $invites['width']))->toBeLessThanOrEqual(1)
        ->and($assistants['container'])->toBeGreaterThanOrEqual(ASSISTANTS_LAYOUT_THRESHOLD)
        ->and($assistants['headerShown'] && $invites['headerShown'])->toBeTrue('judul kolom terlihat = bentuk tabel')
        ->and($assistants['rowDisplay'])->toBe('table-row')
        ->and($invites['rowDisplay'])->toBe('table-row')
        ->and($assistants['sortSelectShown'] || $invites['sortSelectShown'])->toBeFalse()
        ->and($assistants['frameScrolls'] || $invites['frameScrolls'])->toBeFalse('bingkai tabel tidak bergulir ke samping')
        ->and($geometry['pageScrolls'])->toBeFalse()
        ->and($geometry['segment'])->toBeFalse('segmen hanya di ponsel');
    $page->assertSeeIn('main h2:has-text("Asisten")', 'Asisten')->assertSeeIn('main h2:has-text("Undangan")', 'Undangan')
        ->assertSeeIn('[data-test="assistant-table-pagination"] [data-slot="pagination-range"]', '1–10 dari '.ASSISTANTS_LAYOUT_TOTAL)
        ->assertSeeIn('[data-test="invite-table-pagination"] [data-slot="pagination-range"]', '1–10 dari '.ASSISTANTS_LAYOUT_TOTAL)
        ->assertNoConsoleLogs();
    // Satu bar cari untuk dua daftar, di atas keduanya.
    expect($page->script('() => document.querySelectorAll(\'input[type="search"]\').length'))->toBe(1)
        ->and($page->script('() => document.querySelector("#assistant-search").getBoundingClientRect().bottom <= document.querySelector("[data-test=\"assistant-table\"]").getBoundingClientRect().top'))->toBeTrue();
});

it('D-330: 768px, 1024px, 1280px, dan 1440px — tetap berdampingan, tetapi bentuk daftar ringkas (judul kolom sr-only, baris grid, "Urutkan menurut"), tanpa gulir halaman maupun bingkai', function () {
    assistantsLayoutDoctor();

    $page = null;
    foreach ([768, 1024, 1280, 1440] as $width) {
        $page = assistantsLayoutPage($width, page: $page);
        $geometry = $page->script(ASSISTANTS_LAYOUT_GEOMETRY);
        $assistants = $geometry['assistants'];
        $invites = $geometry['invites'];

        expect($assistants['visible'] && $invites['visible'])->toBeTrue("lebar {$width}")
            ->and(abs($assistants['top'] - $invites['top']))->toBeLessThanOrEqual(1, "lebar {$width}")
            ->and($assistants['left'])->toBeLessThan($invites['left'])
            ->and(abs($assistants['width'] - $invites['width']))->toBeLessThanOrEqual(1, "lebar {$width}")
            ->and($assistants['container'])->toBeLessThan(ASSISTANTS_LAYOUT_THRESHOLD, "lebar {$width}")
            ->and($assistants['headerShown'] || $invites['headerShown'])->toBeFalse("lebar {$width}: judul kolom sr-only")
            ->and($assistants['rowDisplay'])->toBe('grid', "lebar {$width}")
            ->and($invites['rowDisplay'])->toBe('grid', "lebar {$width}")
            ->and($assistants['sortSelectShown'] && $invites['sortSelectShown'])->toBeTrue("lebar {$width}: pengganti tombol urut")
            ->and($assistants['frameScrolls'] || $invites['frameScrolls'])->toBeFalse("lebar {$width}: bingkai")
            ->and($geometry['pageScrolls'])->toBeFalse("lebar {$width}: halaman")
            ->and($geometry['segment'])->toBeFalse("lebar {$width}: segmen hanya di ponsel");
        // Baris bawah paginasi dalam kolom tidak meluap dan tombol « » (mulai 768px) terlihat.
        expect($page->script('() => [...document.querySelectorAll(\'[data-test$="-table-pagination"]\')].every((bar) => bar.scrollWidth <= bar.clientWidth + 1)'))->toBeTrue("lebar {$width}")
            ->and($page->script('() => document.querySelector(\'[data-test="assistant-table-pagination"] button[aria-label="Ke halaman pertama"]\').offsetParent !== null'))->toBeTrue("lebar {$width}");
        $page->assertNoConsoleLogs()->screenshot(filename: "d330-assistants-{$width}");
    }
});

it('D-330: bentuk mengikuti LEBAR KOLOM — tabel biasa tepat bila lebar kolom ≥ 560px (layar ≈1472px dengan sidebar 248px), daftar ringkas di bawahnya', function () {
    assistantsLayoutDoctor();

    $page = visit('/staff/assistants');
    foreach ([1024, 1280, 1440, 1472, 1536, 1600, 1920] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent('@assistant-table');
        $geometry = $page->script(ASSISTANTS_LAYOUT_GEOMETRY);

        foreach (['assistants', 'invites'] as $list) {
            expect($geometry[$list]['headerShown'])->toBe($geometry[$list]['container'] >= ASSISTANTS_LAYOUT_THRESHOLD, "lebar layar {$width}, daftar {$list}: bentuk = lebar kolom {$geometry[$list]['container']}px")
                ->and($geometry[$list]['frameScrolls'])->toBeFalse("lebar layar {$width}, daftar {$list}");
        }
        expect($geometry['pageScrolls'])->toBeFalse("lebar layar {$width}");
    }
});

it('D-330: 390px — segmen "Asisten (n) | Undangan (n)" di bawah bar cari, satu daftar terlihat; ketuk Undangan → daftar Undangan, kunci tab di URL, tanpa gulir', function () {
    assistantsLayoutDoctor();

    $page = assistantsLayoutPage(390);
    $page->assertSeeIn('@assistants-view-asisten', 'Asisten ('.ASSISTANTS_LAYOUT_TOTAL.')')
        ->assertSeeIn('@assistants-view-undangan', 'Undangan ('.ASSISTANTS_LAYOUT_TOTAL.')')
        ->assertAttribute('[data-test="assistants-view-switch"]', 'aria-label', 'Tampilkan daftar')
        ->assertAttribute('@assistants-view-asisten', 'aria-checked', 'true')
        ->assertAttribute('@assistants-view-undangan', 'aria-checked', 'false')
        ->assertQueryStringMissing('tab');
    $geometry = $page->script(ASSISTANTS_LAYOUT_GEOMETRY);

    expect($geometry['segment'])->toBeTrue()
        ->and($geometry['assistants']['visible'])->toBeTrue()
        ->and($geometry['invites']['visible'])->toBeFalse('daftar Undangan tidak terlihat dan tidak terbaca (display:none)')
        ->and($geometry['assistants']['rowDisplay'])->toBe('grid')
        ->and($geometry['pageScrolls'])->toBeFalse()
        // Segmen di bawah bar cari dan di atas daftar; item setinggi 44px; judul seksi sr-only (tidak menggandakan teks segmen).
        ->and($page->script('() => { const s = document.querySelector("#assistant-search").getBoundingClientRect(); const g = document.querySelector(\'[data-test="assistants-view-switch"]\').getBoundingClientRect(); const t = document.querySelector(\'[data-test="assistant-table"]\').getBoundingClientRect(); return s.bottom <= g.top && g.bottom <= t.top; }'))->toBeTrue()
        ->and($page->script('() => Math.round(document.querySelector(\'[data-test="assistants-view-undangan"]\').getBoundingClientRect().height)'))->toBeGreaterThanOrEqual(44)
        ->and($page->script('() => getComputedStyle(document.querySelector(\'[data-test="assistants-heading"]\')).position'))->toBe('absolute');

    $page->click('@assistants-view-undangan')->assertQueryStringHas('tab', 'undangan')
        ->assertAttribute('@assistants-view-undangan', 'aria-checked', 'true')
        ->assertAttribute('@assistants-view-asisten', 'aria-checked', 'false');
    $geometry = $page->script(ASSISTANTS_LAYOUT_GEOMETRY);

    expect($geometry['invites']['visible'])->toBeTrue()
        ->and($geometry['assistants']['visible'])->toBeFalse()
        ->and($geometry['invites']['rowDisplay'])->toBe('grid')
        ->and($geometry['pageScrolls'])->toBeFalse()
        ->and($page->script('() => getComputedStyle(document.querySelector(\'[data-test="invites-heading"]\')).position'))->toBe('absolute');

    // Kembali ke Asisten membuang kunci (bawaan tanpa kunci).
    $page->click('@assistants-view-asisten')->assertQueryStringMissing('tab')->assertAttribute('@assistants-view-asisten', 'aria-checked', 'true');
    $page->assertNoConsoleLogs();
});

it('D-330: 390px — segmen Undangan bertahan saat pindah halaman tabel, urut, cari, dan Reset; jumlah pada segmen mengikuti hasil cari', function () {
    assistantsLayoutDoctor();

    $page = assistantsLayoutPage(390, '?tab=undangan');
    $page->assertAttribute('@assistants-view-undangan', 'aria-checked', 'true');
    expect($page->script(ASSISTANTS_LAYOUT_GEOMETRY)['invites']['visible'])->toBeTrue();

    $page->click('[aria-label="Halaman daftar undangan"] button[aria-label="Ke halaman berikutnya"]')
        ->assertQueryStringHas('invites_page', '2')->assertQueryStringHas('tab', 'undangan')
        ->assertAttribute('@assistants-view-undangan', 'aria-checked', 'true')
        ->assertSeeIn('[data-test="invite-table-pagination"] [data-slot="pagination-range"]', '11–'.ASSISTANTS_LAYOUT_TOTAL.' dari '.ASSISTANTS_LAYOUT_TOTAL);
    expect($page->script(ASSISTANTS_LAYOUT_GEOMETRY)['invites']['visible'])->toBeTrue();

    // Cari: kunci halaman dibuang, `tab` terbawa, jumlah segmen = hasil cari (hanya satu asisten bernama "Asisten 01"; undangan dicari lewat cabang, jadi 0).
    $page->type('#assistant-search', 'Asisten 01')->assertQueryStringHas('q', 'Asisten 01')->assertQueryStringHas('tab', 'undangan')
        ->assertQueryStringMissing('invites_page')
        ->assertSeeIn('@assistants-view-asisten', 'Asisten (1)')
        ->assertSeeIn('@assistants-view-undangan', 'Undangan (0)')
        ->assertSee('Tidak ada undangan yang cocok. Periksa kata kunci.');
    expect($page->script(ASSISTANTS_LAYOUT_GEOMETRY)['invites']['visible'])->toBeTrue();

    $page->click('@data-table-toolbar-reset')->assertQueryStringMissing('q')->assertQueryStringHas('tab', 'undangan')
        ->assertAttribute('@assistants-view-undangan', 'aria-checked', 'true');
    expect($page->script(ASSISTANTS_LAYOUT_GEOMETRY)['invites']['visible'])->toBeTrue();
    $page->assertNoConsoleLogs();
});

it('D-330, design/07 §5: keyboard — Tab dari kolom cari ke segmen (item aktif), cincin fokus 2px; panah memindah fokus dan Enter memilih', function () {
    assistantsLayoutDoctor();

    $page = assistantsLayoutPage(390);
    $page->keys('#assistant-search', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'assistants-view-asisten')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    // Radix ToggleGroup tunggal: panah hanya memindah fokus (roving), Enter/Spasi memilih.
    $page->keys('@assistants-view-asisten', ['ArrowRight'])
        ->assertScript('document.activeElement.dataset.test', 'assistants-view-undangan')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->assertQueryStringMissing('tab');
    $page->keys('@assistants-view-undangan', ['Enter'])
        ->assertQueryStringHas('tab', 'undangan')
        ->assertAttribute('@assistants-view-undangan', 'aria-checked', 'true');
    $page->assertNoConsoleLogs();
});

it('D-330, R3: ≥768px judul seksi (h2) berjarak ≥12px dari isi kolomnya (space-y-3 tidak dikalahkan margin sr-only), di bentuk ringkas (768) dan tabel (1600); di ponsel tetap sr-only', function () {
    assistantsLayoutDoctor();

    $page = null;
    foreach ([768, 1600] as $width) {
        $page = assistantsLayoutPage($width, page: $page);
        $gaps = $page->script(<<<'JS'
() => ['assistants-heading', 'invites-heading'].map((id) => {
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

    $phone = assistantsLayoutPage(390, page: $page);
    foreach (['assistants-heading', 'invites-heading'] as $id) {
        expect($phone->script("() => getComputedStyle(document.querySelector('[data-test=\"{$id}\"]')).position"))->toBe('absolute', "390: {$id} sr-only");
    }
});

it('D-330: kunci tab tidak ditolak backend dan tidak mengubah tata letak ≥768px — ?tab=undangan di 1600px tetap menampilkan kedua daftar', function () {
    assistantsLayoutDoctor();

    $geometry = assistantsLayoutPage(1600, '?tab=undangan')->script(ASSISTANTS_LAYOUT_GEOMETRY);

    expect($geometry['assistants']['visible'] && $geometry['invites']['visible'])->toBeTrue()
        ->and($geometry['assistants']['rowDisplay'])->toBe('table-row')
        ->and($geometry['segment'])->toBeFalse();
});

it('D-330, D-87/D-249: dialog Batalkan dapat dibuka dan ditutup di 1440px dan di ponsel (segmen Undangan); fokus kembali ke pemicu', function () {
    assistantsLayoutDoctor();

    $page = null;
    foreach ([[1440, ''], [390, '?tab=undangan']] as [$width, $query]) {
        // URL berbeda per putaran (`?tab=undangan` di ponsel): navigate di helper.
        $page = assistantsLayoutPage($width, $query, $page);
        $id = DoctorAssistantInvite::query()->orderByDesc('id')->firstOrFail()->id;

        $page->click("@revoke-invite-{$id}")->assertPresent('[role="dialog"]')->click('@cancel-revoke-invite-button');
        $page->assertScript('document.activeElement.dataset.test', "revoke-invite-{$id}");
    }
});

it('D-330, R3: 390px — segmen Undangan bertahan saat mengurutkan lewat "Urutkan menurut" dan mengganti "Baris per halaman"; URL tetap memuat tab=undangan', function () {
    assistantsLayoutDoctor();

    $page = assistantsLayoutPage(390, '?tab=undangan');
    $page->click('[aria-labelledby="invites-h"] [data-slot="data-table-controls"] > :nth-child(1) [role="combobox"]')
        ->click('[role="option"]:has-text("Kedaluwarsa, menaik")')
        ->assertQueryStringHas('invites_sort', 'expires')->assertQueryStringHas('invites_direction', 'asc')->assertQueryStringHas('tab', 'undangan')
        ->assertAttribute('@assistants-view-undangan', 'aria-checked', 'true');
    expect($page->script(ASSISTANTS_LAYOUT_GEOMETRY)['invites']['visible'])->toBeTrue()
        ->and($page->script(ASSISTANTS_LAYOUT_GEOMETRY)['assistants']['visible'])->toBeFalse();

    $page->click('[aria-labelledby="invites-h"] [data-slot="data-table-per-page"] [role="combobox"]')
        ->click('[role="option"]:has-text("20")')
        ->assertQueryStringHas('invites_per_page', '20')->assertQueryStringHas('invites_sort', 'expires')->assertQueryStringHas('tab', 'undangan')
        ->assertAttribute('@assistants-view-undangan', 'aria-checked', 'true')
        ->assertSeeIn('[data-test="invite-table-pagination"] [data-slot="pagination-range"]', '1–'.ASSISTANTS_LAYOUT_TOTAL.' dari '.ASSISTANTS_LAYOUT_TOTAL);
    expect($page->script(ASSISTANTS_LAYOUT_GEOMETRY)['invites']['visible'])->toBeTrue();
    $page->assertNoConsoleLogs();
});

it('D-330, D-87/D-249: 390px — batal undangan sukses memindah fokus ke judul seksi Undangan (sr-only); cabut asisten sukses ke judul seksi Asisten (pemicu hilang)', function () {
    assistantsLayoutDoctor();

    $page = assistantsLayoutPage(390, '?tab=undangan');
    $trigger = $page->script('() => document.querySelector(\'[data-test^="revoke-invite-"]\').dataset.test');
    $page->click("@{$trigger}")->assertPresent('[role="dialog"]')
        ->press('@confirm-revoke-invite-button')
        ->assertSee('Undangan asisten berhasil dicabut.')
        ->assertMissing('[role="dialog"]')
        ->assertMissing("@{$trigger}")
        ->assertScript('document.activeElement.dataset.test', 'invites-heading')
        ->assertAttribute('@assistants-view-undangan', 'aria-checked', 'true')
        ->assertQueryStringHas('tab', 'undangan');
    expect($page->script('() => getComputedStyle(document.activeElement).position'))->toBe('absolute');

    $page = assistantsLayoutPage(390);
    $trigger = $page->script('() => document.querySelector(\'[data-test^="revoke-assignment-"]\').dataset.test');
    $page->click("@{$trigger}")->assertPresent('[role="dialog"]')
        ->press('@confirm-revoke-button')
        ->assertSee('Penugasan asisten berhasil dicabut.')
        ->assertMissing('[role="dialog"]')
        ->assertMissing("@{$trigger}")
        ->assertScript('document.activeElement.dataset.test', 'assistants-heading')
        ->assertAttribute('@assistants-view-asisten', 'aria-checked', 'true');
    expect($page->script('() => getComputedStyle(document.activeElement).position'))->toBe('absolute');
    $page->assertNoConsoleLogs();
});
