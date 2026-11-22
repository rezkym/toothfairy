<?php

use App\Models\Consent;
use App\Models\ConsentText;
use App\Models\User;

/**
 * OPS-09, TC-53 (tampilan), D-216 (kontrak), D-217 (tampilan); halaman `admin/consent-texts/{index,show}` (design/06 §5),
 * tabel/daftar design/04 §7.1 + design/03 §6, form design/04 §2.1, dialog design/04 §8.1, badge design/04 §5, fokus D-114,
 * menu design/03 §2.1. Hanya yang tak bisa dibuktikan Feature/Vitest (08 §3 D-111): alur ujung-ke-ujung, ukuran/posisi
 * terhitung, keyboard, perilaku setelah aktivasi (pelaku diarahkan ke /consent).
 */
/**
 * Tepi layar → isi di ponsel (<768px), per sisi [D-252, D-257]: jarak lembar inset `px-2` (8px, `layouts/app/app-sidebar-layout.tsx`)
 * + padding lembar `p-4` (16px). Sebelum D-252 hanya 16px (tanpa lembar inset).
 */
const CONSENT_PHONE_INSET = 8;

const CONSENT_PHONE_SHEET_PADDING = 16;

const CONSENT_SIDEBAR = '[data-sidebar="sidebar"]';
const CONSENT_NAV = '[data-sidebar="sidebar"] [data-test="nav-admin-consent-texts"]';
// D-262 [lama: [data-sidebar="menu-button"] — diubah atas izin D-254 c]: Teks persetujuan kini anak, bertombol menu-sub-button.
const CONSENT_ACTIVE_NAV = '[data-sidebar="sidebar"] [data-active="true"][data-test^="nav-"]';

/**
 * Tiga versi: v1 lama (pernah terbit, nonaktif), v2 aktif (terbit), v3 draf (belum pernah aktif). Admin = Superadmin yang
 * sudah menyetujui versi aktif (v2). Teks dibuat SEBELUM admin agar `withCurrentConsent()` memakai v2.
 *
 * @return array{v1: ConsentText, v2: ConsentText, v3: ConsentText, admin: User}
 */
function consentFixtures(): array
{
    $v1 = ConsentText::factory()->create([
        'version' => 1, 'title' => 'Judul Versi Satu', 'body' => "Isi versi satu.\n\n1. Butir lama", 'is_active' => false,
        'published_at' => '2026-11-01 02:00:00', 'created_at' => '2026-11-01 01:00:00',
    ]);
    $v2 = ConsentText::factory()->create([
        'version' => 2, 'title' => 'Judul Versi Dua', 'body' => "Isi **versi dua**.\n\n1. Butir satu\n2. Butir dua", 'is_active' => true,
        'published_at' => '2026-11-07 02:00:00', 'created_at' => '2026-11-06 02:00:00',
    ]);
    $v3 = ConsentText::factory()->create([
        'version' => 3, 'title' => 'Judul Draf Tiga', 'body' => "Isi draf tiga.\n\nParagraf kedua.", 'is_active' => false,
        'published_at' => null, 'created_at' => '2026-11-10 03:00:00',
    ]);
    $admin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    test()->actingAs($admin);

    return compact('v1', 'v2', 'v3', 'admin');
}

function consentIndexPage(int $width = 1440): mixed
{
    return visit('/admin/consent-texts')->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

function consentShowPage(ConsentText $text, int $width = 1440): mixed
{
    return visit('/admin/consent-texts/'.$text->id)->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

function consentHorizontalScroll(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

it('OPS-09, D-217 a: h1, judul halaman, tombol utama, kolom, dan isi baris daftar versi urut terbesar dulu', function () {
    ['v1' => $v1, 'v2' => $v2, 'v3' => $v3] = consentFixtures();

    consentIndexPage()
        ->assertTitleContains('Teks persetujuan')
        ->assertScript('document.querySelector("main h1").textContent', 'Teks persetujuan')
        ->assertSeeIn('@new-consent-text-button', 'Buat versi baru')
        ->assertSee('Hanya satu versi yang aktif. Versi yang sudah tersimpan tidak dapat diubah; perubahan disimpan sebagai versi baru.')
        ->assertSeeIn('[data-test="consent-text-table"] thead', 'Versi')
        ->assertSeeIn('[data-test="consent-text-table"] thead', 'Judul')
        ->assertSeeIn('[data-test="consent-text-table"] thead', 'Dibuat')
        ->assertSeeIn('[data-test="consent-text-table"] thead', 'Diterbitkan')
        ->assertSeeIn('[data-test="consent-text-table"] thead', 'Status')
        ->assertSeeIn("@consent-text-{$v2->id}", 'Versi 2')
        ->assertSeeIn("@consent-text-{$v2->id}", 'Judul Versi Dua')
        ->assertSeeIn("@consent-text-{$v2->id}", '6 Nov 2026, 09.00')
        ->assertSeeIn("@consent-text-{$v2->id}", '7 Nov 2026, 09.00')
        ->assertSeeIn("[data-test=\"consent-text-{$v2->id}\"] [data-slot=\"badge\"]", 'Aktif')
        ->assertSeeIn("[data-test=\"consent-text-{$v1->id}\"] [data-slot=\"badge\"]", 'Nonaktif')
        ->assertSeeIn("[data-test=\"consent-text-{$v3->id}\"] [data-slot=\"badge\"]", 'Nonaktif')
        ->assertAttribute("@open-consent-text-{$v1->id}", 'aria-label', 'Buka versi 1')
        ->assertAttribute("@open-consent-text-{$v1->id}", 'href', "/admin/consent-texts/{$v1->id}")
        ->assertDontSee('Belum ada versi teks persetujuan.')
        ->assertScript('[...document.querySelectorAll(\'[data-test="consent-text-table"] tbody tr\')].map((row) => row.dataset.test).join(",")', "consent-text-{$v3->id},consent-text-{$v2->id},consent-text-{$v1->id}");

    // Draf yang belum pernah terbit: tanggal diterbitkan "—" (abu), bukan kosong; versi aktif tidak "—".
    $page = visit('/admin/consent-texts')->resize(1440, 900)->refresh();
    expect($page->script("() => (document.querySelector('[data-test=\"consent-text-{$v3->id}\"]').textContent.match(/—/g) || []).length"))->toBe(1)
        ->and($page->script("() => (document.querySelector('[data-test=\"consent-text-{$v2->id}\"]').textContent.match(/—/g) || []).length"))->toBe(0);
});

it('OPS-09, D-217 b: "Buat versi baru" membuka versi aktif dengan editor dan pratinjau terisi, tanpa tombol Aktifkan', function () {
    ['v2' => $v2] = consentFixtures();

    consentIndexPage()
        ->click('@new-consent-text-button')
        ->assertPathIs("/admin/consent-texts/{$v2->id}")
        ->assertTitleContains('Teks persetujuan versi 2')
        ->assertScript('document.querySelector("main h1").textContent', 'Teks persetujuan versi 2')
        ->assertSeeIn('[data-test="consent-text-header"] [data-slot="badge"]', 'Aktif')
        ->assertSeeIn('@consent-text-meta', 'Dibuat 6 Nov 2026, 09.00')
        ->assertSeeIn('@consent-text-meta', 'Diterbitkan 7 Nov 2026, 09.00')
        ->assertSee('Versi yang sudah tersimpan tidak dapat diubah. Perubahan di bawah disimpan sebagai versi baru dan berlaku setelah Anda mengaktifkannya.')
        ->assertValue('#title', 'Judul Versi Dua')
        ->assertValue('#body', "Isi **versi dua**.\n\n1. Butir satu\n2. Butir dua")
        ->assertSeeIn('label[for="title"]', 'Judul')
        ->assertSeeIn('label[for="body"]', 'Isi teks')
        ->assertSee('Format sederhana: pisahkan paragraf dengan baris kosong, awali baris dengan 1. untuk daftar bernomor, dan tulis **tebal** dengan dua tanda bintang.')
        ->assertSeeIn('@consent-preview-title', 'Judul Versi Dua')
        ->assertSeeIn('@consent-text-preview', 'Pratinjau')
        ->assertSeeIn('@consent-text-preview', 'Versi baru')
        ->assertSeeIn('@consent-preview-body', 'Isi versi dua.')
        ->assertSeeIn('@save-consent-text-button', 'Simpan sebagai versi baru')
        ->assertAttribute('@save-consent-text-button', 'disabled', '')
        ->assertSee('Ubah judul atau isi untuk menyimpan versi baru.')
        ->assertMissing('@activate-consent-text-button');
});

it('OPS-09, D-59, D-217 b: pratinjau berubah saat mengetik dan memakai format halaman pasien; HTML mentah tidak dijalankan', function () {
    ['v2' => $v2] = consentFixtures();

    $page = consentShowPage($v2)
        ->fill('#title', 'Judul Pratinjau Baru')
        ->fill('#body', "Paragraf **tebal** di sini.\n\n1. Butir satu\n2. Butir dua\n\n<b>mentah</b>")
        ->assertSeeIn('@consent-preview-title', 'Judul Pratinjau Baru')
        ->assertSeeIn('@consent-preview-body', 'Paragraf tebal di sini.')
        ->assertSeeIn('@consent-preview-body', '<b>mentah</b>')
        ->assertScript('document.querySelectorAll(\'[data-test="consent-preview-body"] strong\').length', 1)
        ->assertScript('document.querySelector(\'[data-test="consent-preview-body"] strong\').textContent', 'tebal')
        ->assertScript('document.querySelectorAll(\'[data-test="consent-preview-body"] ol > li\').length', 2)
        ->assertScript('document.querySelectorAll(\'[data-test="consent-preview-body"] b\').length', 0)
        ->assertScript('document.querySelector(\'[data-test="consent-preview-title"]\').tagName', 'H2')
        ->assertDontSee('Ubah judul atau isi untuk menyimpan versi baru.')
        ->assertAttributeMissing('@save-consent-text-button', 'disabled');

    // Bingkai sama dengan halaman pasien (auth/accept-consent): 16px, bergulir, max 20rem (max-h-80), dapat difokus.
    expect($page->script('() => { const el = document.querySelector(\'[data-test="consent-preview-body"]\'); const s = getComputedStyle(el); return [s.overflowY, s.fontSize, s.maxHeight, el.tabIndex]; }'))
        ->toBe(['auto', '16px', '320px', 0]);

    // Judul/isi dikosongkan: teks penjelas abu, bukan area kosong.
    $page->fill('#title', '')->fill('#body', '')
        ->assertSeeIn('@consent-preview-title', 'Judul belum diisi')
        ->assertSeeIn('@consent-preview-body', 'Isi teks belum diisi.');
});

it('OPS-09, D-216, D-217: simpan membuat versi baru nonaktif, toast, pindah ke detailnya; versi aktif lama tidak berubah', function () {
    ['v2' => $v2] = consentFixtures();

    $page = consentShowPage($v2)
        ->fill('#title', 'Judul Hasil Simpan')
        ->fill('#body', "Isi hasil **simpan**.\n\n1. Satu")
        ->press('@save-consent-text-button')
        ->assertSee('Versi 4 teks persetujuan berhasil disimpan. Aktifkan agar berlaku.')
        ->assertNoJavaScriptErrors();

    $new = ConsentText::query()->where('version', 4)->sole();
    expect($new->title)->toBe('Judul Hasil Simpan')->and($new->body)->toBe("Isi hasil **simpan**.\n\n1. Satu")
        ->and($new->is_active)->toBeFalse()->and($new->published_at)->toBeNull()
        ->and($v2->refresh()->is_active)->toBeTrue();

    $page->assertPathIs("/admin/consent-texts/{$new->id}")
        ->assertScript('document.querySelector("main h1").textContent', 'Teks persetujuan versi 4')
        ->assertSeeIn('[data-test="consent-text-header"] [data-slot="badge"]', 'Nonaktif')
        ->assertValue('#title', 'Judul Hasil Simpan')
        ->assertAttribute('@save-consent-text-button', 'disabled', '')
        ->assertPresent('@activate-consent-text-button')
        ->assertAttributeMissing('@activate-consent-text-button', 'disabled');
});

it('OPS-09, design/04 §2.1, D-217: galat validasi di bawah field dengan aria-describedby dan fokus ke field galat pertama', function () {
    ['v2' => $v2] = consentFixtures();

    consentShowPage($v2)
        ->fill('#title', '')
        ->fill('#body', '')
        ->press('@save-consent-text-button')
        ->assertSeeIn('#title-error', 'Judul wajib diisi.')
        ->assertSeeIn('#body-error', 'Isi teks wajib diisi.')
        ->assertAttribute('#title', 'aria-invalid', 'true')
        ->assertAttribute('#title', 'aria-describedby', 'title-error')
        ->assertAttribute('#body', 'aria-describedby', 'body-error')
        ->assertScript('document.activeElement.id', 'title')
        ->fill('#title', 'Judul Sah')
        ->fill('#body', str_repeat('a', 20001))
        ->press('@save-consent-text-button')
        ->assertSeeIn('#body-error', 'Isi teks tidak boleh lebih dari 20000 karakter.')
        ->assertScript('document.activeElement.id', 'body')
        ->assertPresent('@consent-text-preview')
        ->assertNoJavaScriptErrors();

    expect(ConsentText::query()->count())->toBe(3);
});

it('OPS-09, D-217 b: Aktifkan dinonaktifkan dengan alasan saat editor berubah dan hidup lagi saat kembali sama; Simpan sebaliknya', function () {
    ['v3' => $v3] = consentFixtures();

    consentShowPage($v3)
        ->assertAttributeMissing('@activate-consent-text-button', 'disabled')
        ->assertDontSee('Simpan perubahan sebagai versi baru dahulu.')
        ->assertSee('Ubah judul atau isi untuk menyimpan versi baru.')
        ->fill('#body', $v3->body.' tambahan')
        ->assertAttribute('@activate-consent-text-button', 'disabled', '')
        ->assertSee('Simpan perubahan sebagai versi baru dahulu. Yang diaktifkan hanya versi yang sudah tersimpan.')
        ->assertAttributeMissing('@save-consent-text-button', 'disabled')
        ->assertDontSee('Ubah judul atau isi untuk menyimpan versi baru.')
        ->fill('#body', $v3->body)
        ->assertAttributeMissing('@activate-consent-text-button', 'disabled')
        ->assertAttribute('@save-consent-text-button', 'disabled', '')
        ->assertSee('Ubah judul atau isi untuk menyimpan versi baru.');
});

it('OPS-09, TC-53, D-217 c: dialog Aktifkan berisi kalimat design/06, fokus awal Kembali, Esc mengembalikan fokus; konfirmasi mengganti versi aktif dan pelaku diminta setuju ulang', function () {
    ['v2' => $v2, 'v3' => $v3, 'admin' => $admin] = consentFixtures();

    $page = consentShowPage($v3)
        ->click('@activate-consent-text-button')
        ->assertSeeIn('[role="dialog"]', 'Aktifkan versi 3 teks persetujuan?')
        ->assertSeeIn('[role="dialog"]', 'Semua pengguna akan diminta menyetujui ulang.')
        ->assertSeeIn('[role="dialog"]', 'Anda juga akan diminta menyetujui ulang segera setelah ini.')
        ->assertSeeIn('@confirm-activate-button', 'Aktifkan versi 3')
        ->assertSeeIn('@cancel-activate-button', 'Kembali')
        ->assertScript('document.activeElement.dataset.test', 'cancel-activate-button')
        ->keys('[role="dialog"]', ['Escape'])
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', 'activate-consent-text-button');
    expect($v3->refresh()->is_active)->toBeFalse();

    $page->click('@activate-consent-text-button')
        ->press('@confirm-activate-button')
        ->assertPathIs('/consent')
        ->assertNoJavaScriptErrors();

    expect($v3->refresh()->is_active)->toBeTrue()->and($v3->published_by_user_id)->toBe($admin->id)
        ->and($v3->published_at)->not->toBeNull()->and($v2->refresh()->is_active)->toBeFalse()
        ->and(ConsentText::query()->where('is_active', true)->count())->toBe(1);
});

it('OPS-09, D-216, D-217: rollback — versi lama dapat diaktifkan kembali; pelaku yang sudah menyetujuinya tetap di daftar dengan toast server', function () {
    ['v1' => $v1, 'v2' => $v2, 'admin' => $admin] = consentFixtures();
    Consent::factory()->create(['user_id' => $admin->id, 'consent_text_id' => $v1->id]);

    consentShowPage($v1)
        ->assertSeeIn('[data-test="consent-text-header"] [data-slot="badge"]', 'Nonaktif')
        ->click('@activate-consent-text-button')
        ->assertSeeIn('[role="dialog"]', 'Aktifkan versi 1 teks persetujuan?')
        ->assertSeeIn('[role="dialog"]', 'Pengguna yang belum pernah menyetujui versi ini akan diminta menyetujuinya.')
        ->assertDontSee('Anda juga akan diminta menyetujui ulang segera setelah ini.')
        ->assertScript('document.activeElement.dataset.test', 'cancel-activate-button')
        ->press('@confirm-activate-button')
        ->assertPathIs('/admin/consent-texts')
        ->assertSee('Versi 1 teks persetujuan diaktifkan. Pengguna yang belum pernah menyetujui versi ini akan diminta menyetujuinya.')
        ->assertSeeIn("[data-test=\"consent-text-{$v1->id}\"] [data-slot=\"badge\"]", 'Aktif')
        ->assertSeeIn("[data-test=\"consent-text-{$v2->id}\"] [data-slot=\"badge\"]", 'Nonaktif')
        ->assertNoJavaScriptErrors();

    expect($v1->refresh()->is_active)->toBeTrue()->and($v2->refresh()->is_active)->toBeFalse();
});

it('08-testing §5A, D-114: keyboard — Tab dari Judul ke Isi teks lalu Simpan, Enter menyimpan; Enter membuka dialog; cincin fokus', function () {
    ['v3' => $v3] = consentFixtures();

    $page = consentShowPage($v3);
    $page->script('() => document.querySelector("#title").focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->fill('#title', 'Judul Papan Ketik')
        ->keys('#title', ['Tab'])
        ->assertScript('document.activeElement.id', 'body')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->fill('#body', 'Isi papan ketik.')
        ->keys('#body', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'save-consent-text-button')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys('@save-consent-text-button', ['Enter'])
        ->assertSee('Versi 4 teks persetujuan berhasil disimpan. Aktifkan agar berlaku.');

    expect(ConsentText::query()->where('version', 4)->value('title'))->toBe('Judul Papan Ketik');

    $page->script('() => document.querySelector(\'[data-test="activate-consent-text-button"]\').focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys('@activate-consent-text-button', ['Enter'])
        ->assertPresent('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', 'cancel-activate-button')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys('[role="dialog"]', ['Escape'])
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', 'activate-consent-text-button')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('NFR-01, design/03 §6, design/04 §1: daftar versi tanpa scroll horizontal, satu h1, target sentuh, daftar dua baris di ponsel', function () {
    ['v3' => $v3] = consentFixtures();
    $v3->update(['title' => 'Judul Draf Yang Cukup Panjang Sekali Untuk Menguji Tata Letak Halaman Pada Layar Kecil']);

    $page = visit('/admin/consent-texts');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $heading = $width >= 1024 ? 'main h1' : '[data-test="app-top-bar"] h1';

        $page->assertScript("document.querySelector('{$heading}').textContent", 'Teks persetujuan')
            ->assertSeeIn("@consent-text-{$v3->id}", 'Judul Draf Yang Cukup Panjang');
        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script(consentHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="new-consent-text-button"]\').getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($page->script("() => Math.round(document.querySelector('[data-test=\"open-consent-text-{$v3->id}\"]').getBoundingClientRect().height)"))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 32, "lebar {$width}");

        if ($width < 768) {
            expect($page->script('() => getComputedStyle(document.querySelector("main table thead")).position'))->toBe('absolute', "lebar {$width}")
                ->and($page->script("() => document.querySelector('[data-test=\"consent-text-{$v3->id}\"]').getBoundingClientRect().height"))
                ->toBeGreaterThanOrEqual(64, "lebar {$width}")
                ->and($page->script('() => Math.round(document.querySelector(\'[data-test="new-consent-text-button"]\').getBoundingClientRect().width)'))
                ->toBeGreaterThanOrEqual(390 - 2 * (CONSENT_PHONE_INSET + CONSENT_PHONE_SHEET_PADDING) - 2, "lebar {$width}");
        }
    }
});

it('NFR-01, design/03 §6, D-217 b: detail versi — dua kolom mulai 1280px, bertumpuk di bawahnya; tanpa scroll horizontal; kontrol 44/40px; dialog muat', function () {
    ['v3' => $v3] = consentFixtures();
    $v3->update(['body' => str_repeat('Kalimat panjang untuk menguji pemenggalan baris pada pratinjau dan editor. ', 30)]);

    $page = visit('/admin/consent-texts/'.$v3->id);

    foreach ([390, 768, 1280, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $heading = $width >= 1024 ? 'main h1' : '[data-test="app-top-bar"] h1';
        $expected = $width >= 1024 ? 'Teks persetujuan versi 3' : 'Versi 3';
        $rect = fn (string $test) => $page->script("() => { const r = document.querySelector('[data-test=\"{$test}\"]').getBoundingClientRect(); return {top: Math.round(r.top + scrollY), bottom: Math.round(r.bottom + scrollY), left: Math.round(r.left), right: Math.round(r.right), width: Math.round(r.width), height: Math.round(r.height)}; }");

        $page->assertScript("document.querySelector('{$heading}').textContent", $expected);
        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script(consentHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => getComputedStyle(document.querySelector("#body")).fontSize'))->toBe('16px', "lebar {$width}");

        $editor = $rect('consent-editor-column');
        $preview = $rect('consent-preview-column');
        $box = $rect('consent-text-preview');
        $save = $rect('save-consent-text-button');
        $activate = $rect('activate-consent-text-button');

        if ($width >= 1280) {
            expect($preview['left'])->toBeGreaterThanOrEqual($editor['right'], "lebar {$width}")
                ->and(abs($preview['top'] - $editor['top']))->toBeLessThanOrEqual(1, "lebar {$width}");
        } else {
            expect($preview['top'])->toBeGreaterThanOrEqual($editor['bottom'], "lebar {$width}")
                ->and(abs($preview['left'] - $editor['left']))->toBeLessThanOrEqual(1, "lebar {$width}");
        }

        expect($box['width'])->toBeLessThanOrEqual(441, "lebar {$width}")
            ->and($save['height'])->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($activate['height'])->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}");

        if ($width < 768) {
            $contentWidth = $width - 2 * (CONSENT_PHONE_INSET + CONSENT_PHONE_SHEET_PADDING);

            expect($save['width'])->toBeGreaterThanOrEqual($contentWidth - 2, "lebar {$width}")
                ->and($activate['width'])->toBeGreaterThanOrEqual($contentWidth - 2, "lebar {$width}");
        }

        // Ukuran diukur setelah animasi zoom dialog selesai (saat berjalan, skala 95% membuat 44px terbaca 42px).
        $page->click('@activate-consent-text-button')->assertPresent('[role="dialog"]')
            ->assertScript('document.querySelector(\'[role="dialog"]\').getAnimations().length', 0);
        expect($page->script(consentHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="confirm-activate-button"]\').getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}");
        $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');
    }
});

it('NFR-01, D-220 (2), D-223: dialog rollback (versi pernah terbit) muat di 390/768/1440px, teks tidak terpotong, fokus awal Kembali', function () {
    ['v1' => $v1] = consentFixtures();

    $page = visit('/admin/consent-texts/'.$v1->id);

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->click('@activate-consent-text-button')
            ->assertSeeIn('[role="dialog"]', 'Pengguna yang belum pernah menyetujui versi ini akan diminta menyetujuinya.')
            ->assertScript('document.querySelector(\'[role="dialog"]\').getAnimations().length', 0)
            ->assertScript('document.activeElement.dataset.test', 'cancel-activate-button');
        expect($page->script(consentHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => { const d = document.querySelector(\'[role="dialog"]\'); const r = d.getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth && d.scrollWidth <= d.clientWidth; }'))
            ->toBeTrue("lebar {$width}");
        $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');
    }
});

it('OPS-09, design/03 §2.1, D-217: grup Administrasi memuat Teks persetujuan sesudah Kondisi gigi dan sebelum WhatsApp, aktif di daftar dan detail', function () {
    ['v2' => $v2] = consentFixtures();

    consentIndexPage()
        ->assertSeeIn(CONSENT_SIDEBAR, 'Administrasi')
        ->assertSeeIn(CONSENT_NAV, 'Teks persetujuan')
        ->assertCount(CONSENT_NAV, 1)
        ->assertAttribute(CONSENT_NAV, 'href', '/admin/consent-texts')
        ->assertAttribute(CONSENT_ACTIVE_NAV, 'data-test', 'nav-admin-consent-texts')
        ->assertSeeIn(CONSENT_SIDEBAR, 'Audit log');

    // D-262 [lama: urutan datar ..., nav-admin-audit-log, nav-admin-whatsapp — diubah atas izin D-254 c]: Dokter anak Cabang;
    // Kondisi gigi, Teks persetujuan, WhatsApp anak Pengaturan sistem; Audit log item tingkat atas terakhir. Induk yang tertutup dibuka dulu.
    $adminPage = visit('/admin/consent-texts')->resize(1440, 900)->refresh();
    $adminPage->script('() => document.querySelectorAll(\'[data-sidebar="sidebar"] [data-test$="-toggle"][aria-expanded="false"]\').forEach((button) => button.click())');
    $order = $adminPage->script('() => [...document.querySelectorAll(\'[data-sidebar="sidebar"] [data-test^="nav-admin-"]\')].map((el) => el.dataset.test).filter((id) => !id.endsWith("-toggle"))');
    expect($order)->toBe(['nav-admin-users', 'nav-admin-branches', 'nav-admin-doctors', 'nav-admin-settings', 'nav-admin-tooth-conditions', 'nav-admin-consent-texts', 'nav-admin-whatsapp', 'nav-admin-audit-log']);

    consentShowPage($v2)->assertAttribute(CONSENT_ACTIVE_NAV, 'data-test', 'nav-admin-consent-texts');
});

it('OPS-09: menu Teks persetujuan di sidebar membuka daftar versi', function () {
    consentFixtures();

    visit('/dashboard')->resize(1440, 900)->refresh()
        // D-262: anak muncul setelah induknya dibuka (lama: langsung diklik).
        ->click('[data-sidebar="sidebar"] [data-test="nav-admin-settings-toggle"]')
        ->click(CONSENT_NAV)
        ->assertPathIs('/admin/consent-texts')
        ->assertNoJavaScriptErrors();
});

it('ACCESS-09, D-217: menu Teks persetujuan tampil hanya bila izin consent-texts.manage dimiliki', function (string $role, bool $explicitPermission, bool $visible) {
    ConsentText::factory()->create(['version' => 1, 'is_active' => true]);
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole($role);

    if ($explicitPermission) {
        $user->givePermissionTo('consent-texts.manage');
    }

    $this->actingAs($user);
    $page = visit('/dashboard')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();

    if ($visible) {
        $page->assertSeeIn(CONSENT_NAV, 'Teks persetujuan')->assertSeeIn(CONSENT_SIDEBAR, 'Administrasi');
    } else {
        $page->assertMissing(CONSENT_NAV);
    }
})->with([
    'pasien' => ['patient', false, false],
    'dokter' => ['doctor', false, false],
    'admin tanpa izin' => ['admin', false, false],
    // D-244 (3): Admin tanpa cabang ditolak gerbang, izin props kosong → menu tidak tampil walau diberi izin eksplisit.
    'admin berizin eksplisit' => ['admin', true, false],
]);
