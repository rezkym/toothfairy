<?php

use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalEditDelegationRequest;
use App\Models\User;
use App\Support\ListPagination;

/**
 * D-333 (keputusan user 2 Des 2026, mengganti D-332 butir 1–4): `staff/delegations` berupa dua tab bergaris (Delegasi, Permintaan)
 * di semua lebar layar untuk dokter dan asisten; pil merah berisi angka perhatian di sudut kanan atas tiap tab (hilang bila 0);
 * kata cari, urut, "Baris per halaman", dan paginasi per tab; tabel kembali ke layout bawaan dengan semua kolom, tanpa Detail;
 * tabel kosong memakai animasi Lottie (D-305). Kelas dan atribut dibuktikan Vitest (`ui/tabs.test.tsx`,
 * `pages/staff/delegations/index.test.tsx`); di sini hanya yang butuh peramban sungguhan (letak, ukuran, keterlihatan, fokus, URL,
 * keyboard). Fixture mandiri (file test lain tidak dimuat pada proses paralel).
 */
const DELEGATIONS_TABS_TOTAL = ListPagination::PER_PAGE + 1;

/** Lebar uji utama tab (ponsel, tablet, desktop, lebar). */
const DELEGATIONS_TABS_WIDTHS = [390, 768, 1440, 1600];

/**
 * Dokter dengan 11 asisten; tiap asisten punya satu delegasi (2036) dan satu permintaan Menunggu (dua halaman tiap daftar).
 * `$endingSoon` delegasi pertama berakhir 2 jam lagi (masuk pil Delegasi); pil Permintaan = 11 (semua Menunggu).
 */
function delegationsTabsDoctor(int $endingSoon = 2): User
{
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create(['name' => 'Cabang Cempaka Putih', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    foreach (range(1, DELEGATIONS_TABS_TOTAL) as $number) {
        $assistant = User::factory()->assistantOf($owner->doctor, $branch)->withCurrentConsent()
            ->create(['name' => sprintf('Asisten %02d Dengan Nama Panjang', $number)]);
        MedicalEditDelegation::factory()->create([
            'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'assistant_user_id' => $assistant->id,
            'allowed_fields' => ['complaint', 'diagnosis', 'odontogram'],
            'valid_until' => $number <= $endingSoon ? now()->addHours(2) : '2036-11-20 09:00:00',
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

/** Asisten dengan 11 delegasi dan 11 permintaan Menunggu (satu cabang berbeda tiap pasangan; satu dokter); `$endingSoon` seperti dokter. */
function delegationsTabsAssistant(int $endingSoon = 2): User
{
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $owner->doctor->update(['display_name' => 'drg. Rina']);
    $assistant = null;
    foreach (range(1, DELEGATIONS_TABS_TOTAL) as $number) {
        $branch = Branch::factory()->create(['name' => sprintf('Cabang %02d Dengan Nama Panjang', $number), 'timezone' => 'Asia/Makassar']);
        DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
        $assistant ??= User::factory()->assistantOf($owner->doctor, $branch)->withCurrentConsent()->create(['name' => 'Sari Asisten']);
        MedicalEditDelegation::factory()->create([
            'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'assistant_user_id' => $assistant->id,
            'allowed_fields' => ['complaint', 'diagnosis'], 'valid_until' => $number <= $endingSoon ? now()->addHours(2) : '2036-11-20 09:00:00',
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

function delegationsTabsFixture(string $audience, int $endingSoon = 2): User
{
    return $audience === 'dokter' ? delegationsTabsDoctor($endingSoon) : delegationsTabsAssistant($endingSoon);
}

/** `data-test` tabel Permintaan menurut audiens. */
function delegationsTabsRequestTable(string $audience): string
{
    return $audience === 'dokter' ? 'delegation-request-table' : 'my-delegation-request-table';
}

/**
 * Halaman `staff/delegations` di `$width`. Pola K1 (08 §3 [D-111] butir 2): test yang memeriksa beberapa lebar memanggilnya
 * dengan `$page = null` pada lebar pertama (satu `visit`), lalu menyerahkan `$page` itu kembali pada lebar berikutnya:
 * `resize` + `navigate` (pemuatan ulang penuh di lebar baru dan kembali ke URL awal `$query`, sehingga keadaan tab/URL dari
 * putaran sebelumnya tidak terbawa).
 */
function delegationsTabsPage(int $width, string $query = '', string $marker = '@delegations-tab-delegasi', mixed $page = null): mixed
{
    $page = $page === null
        ? visit('/staff/delegations'.$query)->resize($width, 900)->refresh()
        : $page->resize($width, 900)->navigate('/staff/delegations'.$query);

    return $page->assertNoJavaScriptErrors()->assertPresent($marker);
}

/** Judul kolom memuat teks sr-only dan tombol urut (teks ganda), jadi dicocokkan dari awalnya. */
function delegationsTabsHasHead(array $heads, string $title): bool
{
    return collect($heads)->contains(fn (string $head): bool => str_starts_with($head, $title));
}

/** Tab, pil, garis bawah, dan tabel yang terlihat (hanya panel aktif dirender). */
const DELEGATIONS_TABS_GEOMETRY = <<<'JS'
() => {
    const visible = (element) => element !== null && element.offsetParent !== null && element.getBoundingClientRect().width > 0;
    const box = (element) => {
        const rect = element.getBoundingClientRect();

        return { top: rect.top, bottom: rect.bottom, left: rect.left, right: rect.right, width: rect.width, height: rect.height };
    };
    const tabs = [...document.querySelectorAll('[role="tab"]')].map((tab) => {
        const label = [...tab.querySelectorAll('span')].find((span) => !span.dataset.test);
        const pill = tab.querySelector('[data-test$="-pill"]');
        const next = tab.nextElementSibling;
        const underline = getComputedStyle(tab, '::after');

        return {
            name: tab.dataset.test, selected: tab.getAttribute('aria-selected') === 'true', ariaLabel: tab.getAttribute('aria-label'),
            text: tab.textContent, tab: box(tab), label: box(label), pill: pill ? box(pill) : null, next: next ? box(next) : null,
            fontWeight: getComputedStyle(tab).fontWeight, fontSize: parseFloat(getComputedStyle(tab).fontSize),
            pillBackground: pill ? getComputedStyle(pill).backgroundColor : null, pillText: pill ? pill.textContent : null,
            pillFont: pill ? parseFloat(getComputedStyle(pill).fontSize) : null,
            color: getComputedStyle(tab).color, background: getComputedStyle(tab).backgroundColor,
            underlineHeight: underline.height, underlineColor: underline.backgroundColor,
        };
    });
    const list = document.querySelector('[role="tablist"]');
    const table = document.querySelector('[data-test="delegation-table"], [data-test="delegation-request-table"], [data-test="my-delegation-request-table"]');
    const frame = document.querySelector('[data-slot="table-frame"]');

    return {
        tabs, list: box(list), listBorder: getComputedStyle(list).borderBottomWidth, listBackground: getComputedStyle(list).backgroundColor,
        radiogroup: document.querySelector('[role="radiogroup"]') !== null,
        panelCount: document.querySelectorAll('[role="tabpanel"]:not([hidden])').length, headings2: document.querySelectorAll('main h2').length,
        pageScrolls: document.documentElement.scrollWidth > window.innerWidth,
        frameScrolls: frame !== null && frame.scrollWidth > frame.clientWidth,
        tableShown: visible(table), innerWidth: window.innerWidth,
        heads: table ? [...table.querySelectorAll('thead th')].filter((th) => visible(th) && getComputedStyle(th).display !== 'none').map((th) => th.textContent.trim()) : [],
        detail: document.querySelector('[data-test^="view-"][data-test*="-detail-"]') !== null,
    };
}
JS;

it('D-333: tab bergaris tampil, satu aktif (aria-selected), tanpa latar, garis bawah tebal di tab aktif; tanpa segmen dan judul h2 (dokter dan asisten; 390, 768, 1440, 1600)', function (string $audience) {
    delegationsTabsFixture($audience);

    $page = null;
    foreach (DELEGATIONS_TABS_WIDTHS as $width) {
        $page = delegationsTabsPage($width, page: $page);
        $g = $page->script(DELEGATIONS_TABS_GEOMETRY);
        [$delegasi, $permintaan] = $g['tabs'];

        expect(count($g['tabs']))->toBe(2, "lebar {$width}: dua tab")
            ->and($delegasi['selected'])->toBeTrue("lebar {$width}: Delegasi aktif")
            ->and($permintaan['selected'])->toBeFalse("lebar {$width}: Permintaan tidak aktif")
            ->and($g['listBorder'])->toBe('1px', "lebar {$width}: garis daftar tab")
            ->and($g['listBackground'])->toBe('rgba(0, 0, 0, 0)', "lebar {$width}: daftar tab tanpa latar")
            ->and($delegasi['background'])->toBe('rgba(0, 0, 0, 0)', "lebar {$width}: tab tanpa latar")
            ->and($delegasi['underlineHeight'])->toBe('3px', "lebar {$width}: garis bawah tab aktif 3px")
            ->and($delegasi['fontSize'])->toEqual(16, "lebar {$width}: huruf tab 16px")
            ->and($delegasi['fontWeight'])->toBe($permintaan['fontWeight'], "lebar {$width}: berat huruf sama di kedua keadaan")
            ->and($delegasi['underlineColor'])->not->toBe('rgba(0, 0, 0, 0)', "lebar {$width}: garis bawah aktif berwarna")
            ->and($permintaan['underlineColor'])->toBe('rgba(0, 0, 0, 0)', "lebar {$width}: tab tidak aktif tanpa garis bawah")
            ->and($delegasi['color'])->not->toBe($permintaan['color'], "lebar {$width}: aktif hitam, tidak aktif abu-abu")
            ->and($g['radiogroup'])->toBeFalse("lebar {$width}: tanpa segmen")
            ->and($g['headings2'])->toBe(0, "lebar {$width}: tanpa judul h2")
            ->and($g['panelCount'])->toBe(1, "lebar {$width}: satu panel terlihat")
            ->and($g['pageScrolls'])->toBeFalse("tanpa gulir samping di {$width}px")
            ->and($g['frameScrolls'])->toBeFalse("lebar {$width}: bingkai tanpa gulir");
        // Target sentuh 44px di ponsel, 40px mulai 768px (R6).
        expect(round($delegasi['tab']['height']))->toBe($width < 768 ? 44.0 : 40.0, "lebar {$width}: tinggi tab");
        $page->assertNoConsoleLogs();
    }
})->with(['dokter', 'asisten']);

it('D-333: panah kanan/kiri berpindah tab (URL tab=permintaan lalu tanpa kunci), Tab menuju isi panel (dokter dan asisten)', function (string $audience) {
    delegationsTabsFixture($audience);

    $page = delegationsTabsPage(1440);
    $page->keys('@delegations-tab-delegasi', ['ArrowRight'])
        ->assertQueryStringHas('tab', 'permintaan')
        ->assertAttribute('@delegations-tab-permintaan', 'aria-selected', 'true')
        ->assertScript('document.activeElement.dataset.test', 'delegations-tab-permintaan')
        ->assertPresent('@'.delegationsTabsRequestTable($audience));
    $page->keys('@delegations-tab-permintaan', ['ArrowLeft'])
        ->assertQueryStringMissing('tab')
        ->assertAttribute('@delegations-tab-delegasi', 'aria-selected', 'true')
        ->assertScript('document.activeElement.dataset.test', 'delegations-tab-delegasi')
        ->assertPresent('@delegation-table')
        ->assertNoConsoleLogs();
})->with(['dokter', 'asisten']);

it('D-333: ?tab=permintaan membuka Permintaan langsung (tautan notifikasi); klik tab memperbarui URL dan memuat daftarnya (390, 768, 1440, 1600)', function (string $audience) {
    delegationsTabsFixture($audience);

    $page = null;
    foreach (DELEGATIONS_TABS_WIDTHS as $width) {
        // Klik tab mengubah URL: tiap lebar dibuka lagi dari URL awal `?tab=permintaan` (navigate di helper).
        $page = delegationsTabsPage($width, '?tab=permintaan', '@delegations-tab-permintaan', $page);
        $page->assertAttribute('@delegations-tab-permintaan', 'aria-selected', 'true')
            ->assertPresent('@'.delegationsTabsRequestTable($audience))
            ->assertMissing('@delegation-table');
        $page->click('@delegations-tab-delegasi')
            ->assertQueryStringMissing('tab')
            ->assertAttribute('@delegations-tab-delegasi', 'aria-selected', 'true')
            ->assertPresent('@delegation-table');
        $page->click('@delegations-tab-permintaan')
            ->assertQueryStringHas('tab', 'permintaan')
            ->assertPresent('@'.delegationsTabsRequestTable($audience))
            ->assertNoConsoleLogs();
    }
})->with(['dokter', 'asisten']);

it('D-333 (R6): pil merah di DALAM pemicu tab, di kanan label dan naik ke sudut kanan atas (Delegasi 2 segera berakhir, Permintaan 11 menunggu); jarak ≥8px ke tab sebelahnya; tidak terpotong; nama tab memuat angkanya (390, 768, 1440, 1600)', function (string $audience) {
    delegationsTabsFixture($audience, 2);

    $page = null;
    foreach (DELEGATIONS_TABS_WIDTHS as $width) {
        // Akhir putaran mengklik pil (pindah tab): putaran berikutnya dimulai lagi dari URL awal (navigate di helper).
        $page = delegationsTabsPage($width, page: $page);
        $g = $page->script(DELEGATIONS_TABS_GEOMETRY);

        foreach ([[0, '2', 'Delegasi, 2 segera berakhir'], [1, '11', 'Permintaan, 11 menunggu']] as [$index, $count, $name]) {
            $tab = $g['tabs'][$index];
            $where = "lebar {$width}, {$name}";

            expect($tab['pillText'])->toBe($count, "{$where}: angka pil")
                ->and($tab['ariaLabel'])->toBe($name, "{$where}: nama tab")
                // Merah (token destructive).
                ->and($tab['pillBackground'])->not->toBe('rgba(0, 0, 0, 0)', "{$where}: pil berlatar")
                // Di dalam kotak pemicu (area klik dan cincin fokus mencakup pil), di kanan label, di sudut kanan atas label.
                ->and($tab['pill']['left'])->toBeGreaterThanOrEqual($tab['tab']['left'] - 0.5, "{$where}: pil di dalam pemicu (kiri)")
                ->and($tab['pill']['right'])->toBeLessThanOrEqual($tab['tab']['right'] + 0.5, "{$where}: pil di dalam pemicu (kanan)")
                ->and($tab['pill']['top'])->toBeGreaterThanOrEqual($tab['tab']['top'] - 0.5, "{$where}: pil di dalam pemicu (atas)")
                ->and($tab['pill']['bottom'])->toBeLessThanOrEqual($tab['tab']['bottom'] + 0.5, "{$where}: pil di dalam pemicu (bawah)")
                ->and($tab['pill']['left'])->toBeGreaterThanOrEqual($tab['label']['right'] - 1, "{$where}: pil di kanan label")
                ->and($tab['pill']['top'] + $tab['pill']['height'] / 2)->toBeLessThan($tab['label']['top'] + $tab['label']['height'] / 2, "{$where}: pil di sudut kanan atas")
                // Tidak terpotong: seluruh pil di dalam layar dan di dalam tinggi daftar tab.
                ->and($tab['pill']['right'])->toBeLessThanOrEqual($g['innerWidth'], "{$where}: pil di dalam layar")
                ->and($tab['pill']['top'])->toBeGreaterThanOrEqual($g['list']['top'] - 1, "{$where}: pil di dalam tinggi daftar tab")
                ->and($tab['pillFont'])->toEqual(12, "{$where}: huruf pil 12px");
            if ($tab['next'] !== null) {
                expect($tab['pill']['right'])->toBeLessThanOrEqual($tab['next']['left'] - 8, "{$where}: jarak pil ke tab sebelahnya");
            }
        }
        expect($g['pageScrolls'])->toBeFalse("pil tidak memicu gulir samping di {$width}px");
        // Klik pada pil = klik pada tab (pil di dalam pemicu): pindah ke tab Permintaan.
        $page->click('@delegations-tab-permintaan-pill')->assertQueryStringHas('tab', 'permintaan')
            ->assertAttribute('@delegations-tab-permintaan', 'aria-selected', 'true')
            ->assertNoConsoleLogs();
    }
})->with(['dokter', 'asisten']);

it('D-333: pil tidak ikut hasil cari (sama dengan angka menu); cari di Delegasi tidak mengubah Permintaan dan sebaliknya; pindah tab mempertahankan cari tab lain', function (string $audience) {
    delegationsTabsFixture($audience);
    $term = $audience === 'dokter' ? 'Asisten 03' : 'Cabang 03';
    $keys = $audience === 'dokter' ? ['delegations_q', 'requests_q'] : ['my_delegations_q', 'my_requests_q'];
    $table = delegationsTabsRequestTable($audience);

    $page = delegationsTabsPage(1440);
    $page->type('#delegation-search', $term)
        ->assertQueryStringHas($keys[0], $term)
        ->assertQueryStringMissing($keys[1])
        ->assertQueryStringMissing('q')
        ->assertAttribute('@delegations-tab-delegasi', 'aria-label', 'Delegasi, 2 segera berakhir')
        ->assertAttribute('@delegations-tab-permintaan', 'aria-label', 'Permintaan, 11 menunggu');
    expect($page->script('() => document.querySelectorAll(\'[data-test="delegation-table"] tbody tr[data-test^="delegation-"]\').length'))->toBe(1);

    // Permintaan tidak tersaring oleh cari Delegasi dan kolom carinya kosong; pil tetap.
    $page->click('@delegations-tab-permintaan')
        ->assertQueryStringHas('tab', 'permintaan')
        ->assertQueryStringHas($keys[0], $term)
        ->assertPresent('@'.$table)
        ->assertScript('document.querySelector("#delegation-request-search").value', '')
        ->assertScript('document.querySelector("#delegation-search")', null)
        ->assertAttribute('@delegations-tab-permintaan', 'aria-label', 'Permintaan, 11 menunggu');
    expect($page->script("() => document.querySelectorAll('[data-test=\"{$table}\"] tbody tr').length"))->toBe(ListPagination::PER_PAGE);

    // Cari di Permintaan menambah kunci daftarnya; kunci Delegasi tetap dan kembali ke Delegasi masih tersaring.
    $page->type('#delegation-request-search', $term)
        ->assertQueryStringHas($keys[1], $term)
        ->assertQueryStringHas($keys[0], $term)
        ->assertQueryStringHas('tab', 'permintaan');
    expect($page->script("() => document.querySelectorAll('[data-test=\"{$table}\"] tbody tr').length"))->toBe(1);
    $page->click('@delegations-tab-delegasi')
        ->assertQueryStringHas($keys[1], $term)
        ->assertScript('document.querySelector("#delegation-search").value', $term);
    expect($page->script('() => document.querySelectorAll(\'[data-test="delegation-table"] tbody tr[data-test^="delegation-"]\').length'))->toBe(1);
    $page->assertNoConsoleLogs();
})->with(['dokter', 'asisten']);

it('D-333: "Baris per halaman" dan paginasi per tab — kembali ke halaman 1, tab terpertahankan, halaman dan cari tab lain tidak berubah (390 dan 1440)', function (string $audience) {
    delegationsTabsFixture($audience);
    $keys = $audience === 'dokter'
        ? ['delegations_page', 'requests_page', 'delegations_per_page', 'requests_per_page']
        : ['my_delegations_page', 'my_requests_page', 'my_delegations_per_page', 'my_requests_per_page'];

    $page = null;
    foreach ([390, 1440] as $width) {
        // Permintaan di halaman 2, Delegasi di halaman 2: mengganti per-page Permintaan membuang hanya halaman Permintaan.
        // Keadaan ada di URL: tiap lebar dibuka lagi dari URL awal ini (navigate di helper).
        $page = delegationsTabsPage($width, "?tab=permintaan&{$keys[1]}=2&{$keys[0]}=2", '@delegations-tab-permintaan', $page);
        $page->click('[data-slot="data-table-per-page"] [role="combobox"]')
            ->click('[role="option"]:has-text("20")')
            ->assertQueryStringHas($keys[3], '20')
            ->assertQueryStringHas('tab', 'permintaan')
            ->assertQueryStringHas($keys[0], '2')
            ->assertQueryStringMissing($keys[1])
            ->assertQueryStringMissing($keys[2]);

        // Halaman berikutnya di Delegasi membawa kunci tab Permintaan-nya (halaman 1 = tanpa kunci) dan per-page Permintaan.
        $page->click('@delegations-tab-delegasi')->assertQueryStringHas($keys[3], '20')->assertQueryStringHas($keys[0], '2');
        $page->click('[aria-label="Ke halaman sebelumnya"]')
            ->assertQueryStringMissing($keys[0])
            ->assertQueryStringHas($keys[3], '20')
            ->assertQueryStringMissing('tab')
            ->assertAttribute('@delegations-tab-delegasi', 'aria-selected', 'true')
            ->assertNoConsoleLogs();
    }
})->with(['dokter', 'asisten']);

it('D-333: mulai 768px kolom Field dan Cabang (dan Alasan di permintaan dokter) tampil; tidak ada tombol Detail; tanpa gulir di 768/1024/1440/1600/1920', function (string $audience) {
    delegationsTabsFixture($audience);

    $page = null;
    foreach ([768, 1024, 1440, 1600, 1920] as $width) {
        // Akhir putaran berada di tab Permintaan: putaran berikutnya dimulai lagi dari Delegasi (navigate di helper).
        $page = delegationsTabsPage($width, page: $page);
        $delegasi = $page->script(DELEGATIONS_TABS_GEOMETRY);
        $page->click('@delegations-tab-permintaan')->assertPresent('@'.delegationsTabsRequestTable($audience));
        $permintaan = $page->script(DELEGATIONS_TABS_GEOMETRY);

        foreach ([$delegasi, $permintaan] as $g) {
            expect($g['pageScrolls'])->toBeFalse("tanpa gulir halaman di {$width}px")
                ->and($g['frameScrolls'])->toBeFalse("tanpa gulir bingkai di {$width}px")
                ->and($g['detail'])->toBeFalse("lebar {$width}: tanpa tombol Detail")
                ->and($g['tableShown'])->toBeTrue("lebar {$width}: tabel tampil");
            expect(delegationsTabsHasHead($g['heads'], 'Field'))->toBeTrue("lebar {$width}: kolom Field tampil")
                ->and(delegationsTabsHasHead($g['heads'], 'Cabang'))->toBeTrue("lebar {$width}: kolom Cabang tampil");
        }
        foreach ([$audience === 'dokter' ? 'Asisten' : 'Dokter', 'Berlaku sampai', 'Status'] as $title) {
            expect(delegationsTabsHasHead($delegasi['heads'], $title))->toBeTrue("lebar {$width}: kolom {$title} tampil");
        }
        if ($audience === 'dokter') {
            expect(delegationsTabsHasHead($permintaan['heads'], 'Alasan'))->toBeTrue("lebar {$width}: kolom Alasan tampil")
                ->and(delegationsTabsHasHead($delegasi['heads'], 'Aksi'))->toBeTrue("lebar {$width}: kolom Aksi tampil");
        }
        $page->assertNoConsoleLogs();
    }
})->with(['dokter', 'asisten']);

it('D-333, D-305: tabel kosong menampilkan Lottie; cari tanpa hasil di kedua tab juga (kalimat kosong lama tidak berubah)', function (string $audience) {
    // Tanpa baris sama sekali; dokter tetap punya asisten aktif.
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create(['name' => 'Cabang Cempaka Putih', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    $assistant = User::factory()->assistantOf($owner->doctor, $branch)->withCurrentConsent()->create(['name' => 'Sari Asisten']);
    test()->actingAs($audience === 'dokter' ? $owner : $assistant);

    $page = visit('/staff/delegations')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertPresent('[data-slot="table-empty-animation"] svg')
        ->assertAttribute('[data-slot="table-empty-animation"]', 'aria-hidden', 'true')
        ->assertSeeIn('@delegation-empty', $audience === 'dokter'
            ? 'Belum ada delegasi. Beri delegasi agar asisten dapat mengubah catatan medis tertentu.'
            : 'Belum ada delegasi. Minta izin edit bila Anda perlu mengubah catatan medis tertentu.');
    $page->click('@delegations-tab-permintaan')
        ->assertPresent('[data-slot="table-empty-animation"] svg')
        ->assertSeeIn($audience === 'dokter' ? '@delegation-request-empty' : '@my-delegation-request-empty', 'Belum ada permintaan delegasi.');
    $page->type('#delegation-request-search', 'tidak-ada-yang-cocok')
        ->assertPresent('[data-slot="table-empty-animation"] svg')
        ->assertSee('Tidak ada permintaan yang cocok. Periksa kata kunci.');
    $page->click('@delegations-tab-delegasi')
        ->assertPresent('[data-slot="table-empty-animation"] svg')
        ->assertSeeIn('@delegation-empty', 'Belum ada delegasi.')
        ->assertNoConsoleLogs();
    // Tanpa perhatian: tidak ada pil.
    $page->assertMissing('[data-test$="-pill"]');
})->with(['dokter', 'asisten']);

it('D-333, D-87/D-174: Setujui dari sheet pada tab Permintaan: toast, tab tetap Permintaan, fokus ke pemicu tab Permintaan; pil berkurang satu (390 lalu 1440: 10 lalu 9)', function () {
    delegationsTabsDoctor();

    $page = null;
    foreach ([390, 1440] as $index => $width) {
        // Setujui mengubah data: daftar Permintaan hanya memuat yang Menunggu, jadi tiap lebar menyetujui permintaan yang berbeda
        // (baris pertama yang tersisa) dan pil turun 11 → 10 di 390, lalu 10 → 9 di 1440 (navigate di helper memuat ulang).
        $page = delegationsTabsPage($width, '?tab=permintaan', '@delegations-tab-permintaan', $page);
        $id = (int) $page->script('() => document.querySelector(\'[data-test^="view-delegation-request-"]\').dataset.test.replace("view-delegation-request-", "")');

        $page->click("@view-delegation-request-{$id}")
            ->assertPresent('[data-test="delegation-request-sheet"]')
            ->press('@approve-delegation-request-button')
            ->assertSee('berhasil disetujui.')
            ->assertMissing('[data-test="delegation-request-sheet"]')
            ->assertQueryStringHas('tab', 'permintaan')
            ->assertAttribute('@delegations-tab-permintaan', 'aria-selected', 'true')
            ->assertAttribute('@delegations-tab-permintaan', 'aria-label', 'Permintaan, '.(DELEGATIONS_TABS_TOTAL - 1 - $index).' menunggu')
            ->assertScript('document.activeElement.dataset.test', 'delegations-tab-permintaan')
            ->assertNoConsoleLogs();
    }
});

it('D-333, D-87/D-174: Tolak dari sheet pada tab Permintaan: toast, tab tetap Permintaan, fokus ke pemicu tab Permintaan', function () {
    delegationsTabsDoctor();

    $page = delegationsTabsPage(390, '?tab=permintaan', '@delegations-tab-permintaan');
    $id = (int) $page->script('() => document.querySelector(\'[data-test^="view-delegation-request-"]\').dataset.test.replace("view-delegation-request-", "")');

    $page->click("@view-delegation-request-{$id}")
        ->click('@reject-delegation-request-button')
        ->fill('#review_note', 'Belum diperlukan untuk kunjungan ini.')
        ->press('@confirm-reject-delegation-request-button')
        ->assertSee('berhasil ditolak.')
        ->assertMissing('[role="dialog"]')
        ->assertQueryStringHas('tab', 'permintaan')
        ->assertAttribute('@delegations-tab-permintaan', 'aria-selected', 'true')
        ->assertAttribute('@delegations-tab-permintaan', 'aria-label', 'Permintaan, 10 menunggu')
        ->assertScript('document.activeElement.dataset.test', 'delegations-tab-permintaan')
        ->assertNoConsoleLogs();
});

it('D-333: Cabut dari tab Delegasi: toast, tab tetap Delegasi tanpa kunci tab, fokus ke pemicu tab Delegasi; pil Delegasi dan nama tabnya berkurang satu (delegasi yang segera berakhir dicabut)', function () {
    delegationsTabsDoctor(2);
    // Delegasi yang segera berakhir dengan id terbesar (ada di halaman 1; urut id turun).
    $ending = MedicalEditDelegation::query()->where('valid_until', '<', now()->addDay())->orderByDesc('id')->firstOrFail();

    $page = delegationsTabsPage(390);
    $page->assertSeeIn('@delegations-tab-delegasi-pill', '2')
        ->assertAttribute('@delegations-tab-delegasi', 'aria-label', 'Delegasi, 2 segera berakhir');
    $page->click("@revoke-delegation-{$ending->id}")->assertPresent('[role="dialog"]')
        ->press('@confirm-revoke-delegation-button')
        ->assertSee('berhasil dicabut.')
        ->assertMissing('[role="dialog"]')
        ->assertQueryStringMissing('tab')
        ->assertAttribute('@delegations-tab-delegasi', 'aria-selected', 'true')
        ->assertSeeIn('@delegations-tab-delegasi-pill', '1')
        ->assertAttribute('@delegations-tab-delegasi', 'aria-label', 'Delegasi, 1 segera berakhir')
        ->assertScript('document.activeElement.dataset.test', 'delegations-tab-delegasi')
        ->assertNoConsoleLogs();
});

it('D-333 (R6): satu klik tab = satu kunjungan Inertia; klik Permintaan lalu langsung Delegasi sebelum server menjawab → akhirnya Delegasi aktif dan URL tanpa tab (state optimistis)', function (string $audience) {
    delegationsTabsFixture($audience);

    $page = delegationsTabsPage(1440);
    $page->script("() => { window.__visits = 0; document.addEventListener('inertia:start', () => { window.__visits += 1; }); }");
    $page->click('@delegations-tab-permintaan')->assertQueryStringHas('tab', 'permintaan')
        ->assertAttribute('@delegations-tab-permintaan', 'aria-selected', 'true')
        ->assertPresent('@'.delegationsTabsRequestTable($audience))
        ->assertScript('window.__visits', 1);

    // Dua mouseDown beruntun dalam satu giliran skrip: tab kedua dipilih sebelum jawaban server untuk yang pertama.
    $page->script("() => { window.__visits = 0; for (const name of ['delegasi', 'permintaan', 'delegasi']) { document.querySelector('[data-test=\"delegations-tab-' + name + '\"]').dispatchEvent(new MouseEvent('mousedown', { bubbles: true, cancelable: true, button: 0 })); } }");
    $page->assertQueryStringMissing('tab')
        ->assertAttribute('@delegations-tab-delegasi', 'aria-selected', 'true')
        ->assertAttribute('@delegations-tab-permintaan', 'aria-selected', 'false')
        ->assertPresent('@delegation-table')
        ->assertMissing('@'.delegationsTabsRequestTable($audience))
        ->assertNoConsoleLogs();
})->with(['dokter', 'asisten']);

it('D-333 (B3): kunci tab=permintaan bertahan setelah Beri delegasi dari tab Permintaan (390px) dan setelah Ajukan permintaan asisten', function () {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create(['name' => 'Cabang Cempaka Putih', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    $assistant = User::factory()->assistantOf($owner->doctor, $branch)->withCurrentConsent()->create(['name' => 'Budi Asisten']);
    MedicalEditDelegationRequest::factory()->create([
        'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'assistant_user_id' => $assistant->id,
        'requested_fields' => ['complaint'], 'requested_valid_until' => '2036-11-20 09:00:00',
    ]);
    test()->actingAs($owner);

    $page = delegationsTabsPage(390, '?tab=permintaan', '@delegations-tab-permintaan');
    // Jeda 0,3 dtk agar animasi buka sheet selesai sebelum Select dibuka (pola StaffDelegationsIndexTest).
    $page->click('@grant-delegation-button')->wait(0.3)
        ->click('#assistant_option')->click('[role="option"]:has-text("Budi Asisten")')
        ->click('@field-option-diagnosis')
        ->fill('#valid_until', '2036-11-20T17:00')
        ->press('@save-delegation-button')
        ->assertSee('Delegasi edit untuk Budi Asisten berhasil diberikan.')
        ->assertMissing('[role="dialog"]')
        ->assertQueryStringHas('tab', 'permintaan')
        ->assertAttribute('@delegations-tab-permintaan', 'aria-selected', 'true')
        ->assertNoConsoleLogs();

    delegationsTabsAssistant();
    $page = delegationsTabsPage(390, '?tab=permintaan', '@delegations-tab-permintaan');
    $page->assertAttribute('@delegations-tab-permintaan', 'aria-selected', 'true')
        ->click('@request-delegation-button')->assertPresent('[role="dialog"]')
        ->click('@field-option-diagnosis')
        ->fill('#requested_valid_until', '2036-11-20T17:00')
        ->fill('#reason', 'Membantu melengkapi diagnosis.')
        ->press('@save-delegation-request-button')
        ->assertSee('Permintaan delegasi edit berhasil diajukan.')
        ->assertMissing('[role="dialog"]')
        ->assertQueryStringHas('tab', 'permintaan')
        ->assertAttribute('@delegations-tab-permintaan', 'aria-selected', 'true')
        ->assertNoConsoleLogs();
});

it('D-333, design/07 §5: keyboard — Tab dari tab aktif menuju kolom cari panelnya (panel tanpa tabindex; id kolom cari tepat); cincin fokus 2px pada tab', function (string $audience) {
    delegationsTabsFixture($audience);

    $page = delegationsTabsPage(1440);
    $page->script("() => document.querySelector('[data-test=\"delegations-tab-delegasi\"]').focus()");
    $page->assertScript('(() => { const style = getComputedStyle(document.activeElement); return style.outlineStyle === "solid" ? style.outlineWidth : "none"; })()', '2px');
    // R6: panel tidak ikut urutan Tab (tabIndex -1): perhentian sesudah tab aktif adalah kontrol pertama di dalam panel, bukan panel.
    // ≥768px (D-331): "Baris per halaman" lalu kolom cari.
    $page->keys('@delegations-tab-delegasi', ['Tab'])
        ->assertScript('document.activeElement.getAttribute("role") === "tabpanel"', false)
        ->assertScript('document.querySelector(`label[for="${document.activeElement.id}"]`)?.textContent', 'Baris per halaman');
    $page->keys('[data-slot="tabs-content"][data-state="active"] [data-slot="data-table-per-page"] [role="combobox"]', ['Tab'])
        ->assertScript('document.activeElement.id', 'delegation-search');
    $page->keys('@delegations-tab-delegasi', ['ArrowRight'])
        ->assertAttribute('@delegations-tab-permintaan', 'aria-selected', 'true')
        ->assertScript('document.activeElement.dataset.test', 'delegations-tab-permintaan');
    $page->keys('@delegations-tab-permintaan', ['Tab'])
        ->assertScript('document.querySelector(`label[for="${document.activeElement.id}"]`)?.textContent', 'Baris per halaman');
    $page->keys('[data-slot="tabs-content"][data-state="active"] [data-slot="data-table-per-page"] [role="combobox"]', ['Tab'])
        ->assertScript('document.activeElement.id', 'delegation-request-search');

    // Ponsel (390px): kolom cari lebih dulu; id tepat, dua tab.
    $phone = delegationsTabsPage(390);
    $phone->keys('@delegations-tab-delegasi', ['Tab'])->assertScript('document.activeElement.id', 'delegation-search');
    $phone = delegationsTabsPage(390, '?tab=permintaan', '@delegations-tab-permintaan');
    $phone->keys('@delegations-tab-permintaan', ['Tab'])->assertScript('document.activeElement.id', 'delegation-request-search');
})->with(['dokter', 'asisten']);

it('D-333 (R5 temuan 4, dipertahankan): 1600px ?delegations_sort=branch — urutan baris mengikuti Cabang, kolom Cabang tampil, tanpa galat konsol', function () {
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
    $geometry = $page->script(DELEGATIONS_TABS_GEOMETRY);

    expect(delegationsTabsHasHead($geometry['heads'], 'Cabang'))->toBeTrue()
        ->and($page->script('() => [...document.querySelectorAll(\'[data-test="delegation-table"] tbody [data-test$="-branch"]\')].map((cell) => cell.textContent.trim())'))
        ->toBe(['Cabang A', 'Cabang B', 'Cabang C']);
    $page->assertNoConsoleLogs();
});
