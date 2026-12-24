<?php

use App\Models\SystemSetting;
use App\Models\User;

/**
 * Seksi "Masa simpan catatan aktivitas" di `admin/settings` (domains/11-admin-settings/ui.md §2.A, §4.A, D-605, D-826 baris ke-17 "Pengiriman WhatsApp"): tata letak tiga lebar,
 * target sentuh (design/02-design-tokens-ukuran.md §7.2) dan alur keyboard saja (design/06-accessibility.md §Fokus keyboard,
 * 06-testing-pola-browser.md §Keyboard saja). Teks seksi dan dialog dibuktikan Vitest (`audit-retention-section.test.tsx`,
 * `audit-retention-shorten-dialog.test.tsx`); di sini hanya pengukuran, fokus, dan hasil di server.
 */
const RETENTION_SECTION = '[data-test="settings-section-audit-retention"]';

/** @param array<string, int|null> $stored */
function retentionAdmin(array $stored = ['auth' => 5]): User
{
    $admin = User::factory()->withCurrentConsent()->create();
    $admin->assignRole('superadmin');
    SystemSetting::factory()->create(['key' => 'audit_retention', 'value' => $stored]);
    test()->actingAs($admin);

    return $admin;
}

function retentionPage(int $width = 1440): mixed
{
    return visit('/admin/settings')->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

/** Nilai masa simpan tersimpan untuk kelompok (null = Selamanya atau belum ada). */
function storedAuthRetention(): mixed
{
    return SystemSetting::query()->findOrFail('audit_retention')->value['auth'] ?? null;
}

/** Nilai masa simpan tersimpan untuk baris Pengiriman WhatsApp. */
function storedDeliveryRetention(): mixed
{
    return SystemSetting::query()->findOrFail('audit_retention')->value['whatsapp-deliveries'] ?? null;
}

/** Keadaan dialog perpendek saat ini (null = tidak ada di halaman); dibaca sekali, tanpa diulang. */
function retentionDialogState(mixed $page): ?string
{
    return $page->script('() => document.querySelector(\'[data-test="audit-retention-dialog"]\')?.dataset.state ?? null');
}

function retentionBox(string $selector, string $property): string
{
    return "() => Math.round(document.querySelector('{$selector}').getBoundingClientRect().{$property})";
}

it('D-605, D-826, domains/11-admin-settings/ui.md §2.A, §4.A, design/02-design-tokens-ukuran.md §7.2: tanpa scroll horizontal, satu h1, 17 baris (13 Select + 4 terkunci, baris terakhir Pengiriman WhatsApp), Select setinggi 44/40, label di kiri atau di atas kontrol (390/768/1440)', function () {
    retentionAdmin();

    $page = visit('/admin/settings');

    foreach ([[390, false], [768, true], [1440, true]] as [$width, $sideBySide]) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $heading = $width >= 1024 ? 'main h1' : '[data-test="app-top-bar"] h1';

        $page->assertScript("document.querySelector('{$heading}').textContent", 'Pengaturan sistem')
            ->assertSeeIn(RETENTION_SECTION, 'Masa simpan catatan aktivitas');

        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}")
            ->and($page->script('() => document.querySelectorAll(\'[data-test^="audit-retention-row-"]\').length'))->toBe(17, "lebar {$width}")
            ->and($page->script('() => document.querySelectorAll(\'[data-test^="audit-retention-select-"]\').length'))->toBe(13, "lebar {$width}")
            ->and($page->script('() => [...document.querySelectorAll(\'[data-test^="audit-retention-row-"]\')].at(-1).dataset.test'))->toBe('audit-retention-row-whatsapp-deliveries', "lebar {$width}")
            ->and($page->script('() => document.querySelector(\'[data-test="audit-retention-label-whatsapp-deliveries"]\').textContent.trim()'))->toBe('Pengiriman WhatsApp', "lebar {$width}")
            ->and($page->script('() => [...document.querySelectorAll(\'[data-test^="audit-retention-row-"]\')].filter((row) => row.textContent.includes("Terkunci")).length'))->toBe(4, "lebar {$width}")
            ->and($page->script(retentionBox('[data-test="audit-retention-select-auth"]', 'height')))->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($page->script(retentionBox('[data-test="audit-retention-select-whatsapp-deliveries"]', 'height')))->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}");

        // Baris Select (auth) dan baris terkunci (medical-records): label di kiri kontrol (≥768px) atau di atasnya (390px).
        foreach (['auth', 'medical-records', 'whatsapp-deliveries'] as $logName) {
            $labelRight = $page->script(retentionBox("[data-test=\"audit-retention-label-{$logName}\"]", 'right'));
            $labelBottom = $page->script(retentionBox("[data-test=\"audit-retention-label-{$logName}\"]", 'bottom'));
            $controlLeft = $page->script(retentionBox("[data-test=\"audit-retention-control-{$logName}\"]", 'left'));
            $controlTop = $page->script(retentionBox("[data-test=\"audit-retention-control-{$logName}\"]", 'top'));

            if ($sideBySide) {
                expect($controlLeft)->toBeGreaterThanOrEqual($labelRight, "{$logName} lebar {$width}");
            } else {
                expect($controlTop)->toBeGreaterThanOrEqual($labelBottom, "{$logName} lebar {$width}");
            }
        }

        if (! $sideBySide) {
            foreach (['auth', 'whatsapp-deliveries'] as $logName) {
                $rowWidth = $page->script(retentionBox("[data-test=\"audit-retention-row-{$logName}\"]", 'width'));
                $selectWidth = $page->script(retentionBox("[data-test=\"audit-retention-select-{$logName}\"]", 'width'));
                expect($selectWidth)->toBeGreaterThanOrEqual($rowWidth - 2, "ponsel: Select {$logName} selebar baris");
            }
        }
    }
});

it('D-605, design/06-accessibility.md §Fokus keyboard: keyboard saja — Tab ke Select, memperpendek membuka dialog berfokus di "Kembali", Esc membatalkan dan fokus kembali ke Select tanpa mengubah data; ulangi dan konfirmasi dengan Enter menyimpan', function () {
    retentionAdmin();

    $page = retentionPage();
    $page->script('() => document.activeElement.blur()');
    tabUntilFocused($page, 'audit-retention-select-auth', 80);
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    // Buka daftar: fokus mendarat di pilihan terpilih (5 tahun); panah atas sekali = 3 tahun; Enter memilih.
    $page->keys('html > body', ['Enter']);
    $page->assertScript('document.activeElement.textContent', '5 tahun');
    $page->keys('html > body', ['ArrowUp']);
    $page->assertScript('document.activeElement.textContent', '3 tahun');
    $page->keys('html > body', ['Enter']);

    $page->assertScript('document.activeElement.dataset.test', 'audit-retention-dialog-back');
    expect(retentionDialogState($page))->toBe('open');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    expect(retentionDialogState($page))->toBe('open');
    $page->keys('html > body', ['Escape']);
    $page->assertMissing('[data-test="audit-retention-dialog"]');
    $page->assertScript('document.activeElement.dataset.test', 'audit-retention-select-auth');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    expect(storedAuthRetention())->toBe(5);

    // Ulangi dan konfirmasi: Tab dari "Kembali" ke "Perpendek masa simpan", Enter.
    $page->keys('html > body', ['Enter']);
    $page->assertScript('document.activeElement.textContent', '5 tahun');
    $page->keys('html > body', ['ArrowUp']);
    $page->assertScript('document.activeElement.textContent', '3 tahun');
    $page->keys('html > body', ['Enter']);
    $page->assertScript('document.activeElement.dataset.test', 'audit-retention-dialog-back');
    expect(retentionDialogState($page))->toBe('open');
    $page->keys('html > body', ['Tab']);
    $page->assertScript('document.activeElement.dataset.test', 'audit-retention-dialog-confirm');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('html > body', ['Enter']);

    $page->assertSee('Masa simpan Akun & login disimpan.')->assertNoJavaScriptErrors();
    expect(storedAuthRetention())->toBe(3);
});

it('D-605: memperpanjang lewat keyboard langsung tersimpan tanpa dialog', function () {
    retentionAdmin();

    $page = retentionPage();
    $page->script('() => document.activeElement.blur()');
    tabUntilFocused($page, 'audit-retention-select-auth', 80);
    $page->keys('html > body', ['Enter']);
    $page->assertScript('document.activeElement.textContent', '5 tahun');
    $page->keys('html > body', ['ArrowDown']);
    $page->assertScript('document.activeElement.textContent', '10 tahun');
    $page->keys('html > body', ['Enter']);

    $page->assertSee('Masa simpan Akun & login disimpan.')->assertNoJavaScriptErrors();
    expect(storedAuthRetention())->toBe(10);
});

it('D-826, D-605, PK-44.13, design/06-accessibility.md §Fokus keyboard: baris Pengiriman WhatsApp dengan keyboard saja — Tab ke Select, memperpendek 2 → 1 tahun membuka dialog berfokus di "Kembali", Esc membatalkan dan fokus kembali ke Select tanpa mengubah data; ulangi dan konfirmasi dengan Enter menyimpan dan toast dari server muncul', function () {
    retentionAdmin(['whatsapp-deliveries' => 2]);

    $page = retentionPage();
    $page->script('() => document.activeElement.blur()');
    tabUntilFocused($page, 'audit-retention-select-whatsapp-deliveries', 80);
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    // Buka daftar: fokus mendarat di pilihan terpilih (2 tahun); panah atas sekali = 1 tahun; Enter memilih.
    $page->keys('html > body', ['Enter']);
    $page->assertScript('document.activeElement.textContent', '2 tahun');
    $page->keys('html > body', ['ArrowUp']);
    $page->assertScript('document.activeElement.textContent', '1 tahun');
    $page->keys('html > body', ['Enter']);

    $page->assertScript('document.activeElement.dataset.test', 'audit-retention-dialog-back');
    expect(retentionDialogState($page))->toBe('open');
    $page->assertSee('Perpendek masa simpan Pengiriman WhatsApp?');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    expect(retentionDialogState($page))->toBe('open');
    $page->keys('html > body', ['Escape']);
    $page->assertMissing('[data-test="audit-retention-dialog"]');
    $page->assertScript('document.activeElement.dataset.test', 'audit-retention-select-whatsapp-deliveries');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    expect(storedDeliveryRetention())->toBe(2);

    // Ulangi dan konfirmasi: Tab dari "Kembali" ke "Perpendek masa simpan", Enter.
    $page->keys('html > body', ['Enter']);
    $page->assertScript('document.activeElement.textContent', '2 tahun');
    $page->keys('html > body', ['ArrowUp']);
    $page->assertScript('document.activeElement.textContent', '1 tahun');
    $page->keys('html > body', ['Enter']);
    $page->assertScript('document.activeElement.dataset.test', 'audit-retention-dialog-back');
    expect(retentionDialogState($page))->toBe('open');
    $page->keys('html > body', ['Tab']);
    $page->assertScript('document.activeElement.dataset.test', 'audit-retention-dialog-confirm');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('html > body', ['Enter']);

    $page->assertSee('Masa simpan Pengiriman WhatsApp disimpan.')->assertNoJavaScriptErrors();
    expect(storedDeliveryRetention())->toBe(1);
});
