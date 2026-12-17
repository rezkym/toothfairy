<?php

use App\Models\Branch;
use App\Models\BranchOpeningException;
use App\Models\BranchOpeningHour;
use App\Models\Clinic;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/DateFieldHelpers.php';

/**
 * PK-15, D-621 (domains/02-access-organization/ui.md §2.7; pola K1 di 06-testing-pola-browser.md): sheet "Jam buka {cabang}" di
 * `admin/branches` — simpan jam mingguan dengan keyboard, tambah dan hapus pengecualian lewat dialog, Admin cabang hanya cabangnya, dan
 * layout 390/768/1440 tanpa scroll horizontal (halaman dan sheet) dengan kontrol setinggi 44/40 px dan cincin fokus token.
 */
const OPENING_SHEET_SETTLED = '() => { const dialog = document.querySelector(\'[role="dialog"]\'); return dialog !== null && dialog.getAttribute("data-state") === "open" && dialog.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running"); }';

const OPENING_EXCEPTION_DIALOG_SETTLED = '() => { const dialog = document.querySelector(\'[data-test="opening-exception-dialog"]\'); return dialog !== null && dialog.getAttribute("data-state") === "open" && dialog.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running"); }';

/** @return array{0: Branch, 1: Branch, 2: User} */
function openingHoursFixture(string $actor = 'superadmin'): array
{
    $clinic = Clinic::factory()->create();
    $a = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Alpha', 'timezone' => 'Asia/Makassar']);
    $b = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Beta']);
    foreach ([1, 2, 3, 4, 5] as $day) {
        BranchOpeningHour::factory()->create(['branch_id' => $a->id, 'day_of_week' => $day, 'opens_at' => '08:00', 'closes_at' => '16:00']);
    }
    $user = $actor === 'admin'
        ? User::factory()->withCurrentConsent()->adminOf($a)->create()
        : User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    test()->actingAs($user);

    return [$a, $b, $user];
}

function openingBox(string $selector, string $property): string
{
    return "() => Math.round(document.querySelector('{$selector}').getBoundingClientRect().{$property})";
}

it('D-621, D-619: Superadmin membuka sheet, mengubah jam Senin, lalu menyimpan dengan keyboard; toast, baris, dan audit tersimpan', function () {
    [$a] = openingHoursFixture();

    $page = visit('/admin/branches')->resize(1440, 900)->refresh()
        ->click("@branch-{$a->id}-menu")->click("@opening-hours-branch-{$a->id}")
        ->assertSeeIn('[role="dialog"]', 'Jam buka Cabang Alpha')
        ->assertSeeIn('[role="dialog"]', 'WITA')
        ->assertScript(OPENING_SHEET_SETTLED)
        ->assertPresent('#opens_at-1')
        ->assertMissing('[data-test="opening-hours-unset"]')
        ->fill('#closes_at-1', '17:00');

    tabUntilFocused($page, 'save-opening-hours-button', 120);
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys('html > body', ['Enter'])
        ->assertSee('Jam buka Cabang Alpha berhasil disimpan.')
        ->assertNoJavaScriptErrors();

    expect(BranchOpeningHour::query()->where('branch_id', $a->id)->where('day_of_week', 1)->sole()->closes_at)->toBe('17:00')
        ->and(Activity::query()->where('description', 'update_branch_opening_hours')->count())->toBe(1);
});

it('D-621: cabang tanpa jam buka menampilkan "Jam buka belum diatur." lalu menyimpan hari buka pertama', function () {
    [, $b] = openingHoursFixture();

    visit('/admin/branches')->resize(1440, 900)->refresh()
        ->click("@branch-{$b->id}-menu")->click("@opening-hours-branch-{$b->id}")
        ->assertSeeIn('[role="dialog"]', 'Jam buka belum diatur.')
        ->assertScript(OPENING_SHEET_SETTLED)
        ->click('#opening-day-6')
        ->fill('#opens_at-6', '09:00')->fill('#closes_at-6', '13:00')
        ->press('@save-opening-hours-button')
        ->assertSee('Jam buka Cabang Beta berhasil disimpan.')
        ->assertDontSeeIn('[role="dialog"]', 'Jam buka belum diatur.')
        ->assertNoJavaScriptErrors();

    expect(BranchOpeningHour::query()->where('branch_id', $b->id)->sole()->day_of_week)->toBe(6);
});

it('D-621, D-622: tambah pengecualian lewat dialog lalu hapus lewat dialog konfirmasi; tanggal lewat tanpa aksi', function () {
    [$a, , $user] = openingHoursFixture();
    BranchOpeningException::factory()->create(['branch_id' => $a->id, 'date' => '2020-01-01', 'reason' => 'Arsip', 'created_by_user_id' => $user->id]);

    $page = visit('/admin/branches')->resize(1440, 900)->refresh()
        ->click("@branch-{$a->id}-menu")->click("@opening-hours-branch-{$a->id}")
        ->assertScript(OPENING_SHEET_SETTLED)
        ->assertSeeIn('[role="dialog"]', 'Sudah lewat')
        ->assertCount('[role="dialog"] [data-test^="edit-opening-exception-"]', 0)
        ->click('@add-opening-exception-button')
        ->assertSee('Simpan pengecualian')
        ->assertScript(OPENING_EXCEPTION_DIALOG_SETTLED);
    pickDate($page, '#date', '2099-01-01');
    $page->fill('#reason', 'Libur panjang')
        ->press('@save-opening-exception-button')
        ->assertSee('Pengecualian jam buka 1 Jan 2099 disimpan.')
        ->assertSeeIn('[role="dialog"]', 'Libur panjang')
        ->assertNoJavaScriptErrors();

    $exception = BranchOpeningException::query()->where('date', '2099-01-01')->sole();
    expect($exception->is_closed)->toBeTrue();

    $page->assertCount('[role="dialog"] table', 0)
        ->click("@opening-exception-{$exception->id}-menu")->click("@delete-opening-exception-{$exception->id}")
        ->assertSee('Hapus pengecualian 1 Jan 2099?')
        ->assertSee('Jam buka tanggal itu kembali mengikuti jam buka mingguan.')
        ->press('@confirm-delete-opening-exception-button')
        ->assertSee('Pengecualian jam buka 1 Jan 2099 dihapus.')
        ->assertDontSeeIn('[role="dialog"]', 'Libur panjang')
        ->assertNoJavaScriptErrors();

    $this->assertDatabaseMissing('branch_opening_exceptions', ['id' => $exception->id]);
});

it('D-621: galat validasi dialog pengecualian tampil di bawah isian tanpa menutup dialog', function () {
    [$a] = openingHoursFixture();

    $page = visit('/admin/branches')->resize(1440, 900)->refresh()
        ->click("@branch-{$a->id}-menu")->click("@opening-hours-branch-{$a->id}")->assertScript(OPENING_SHEET_SETTLED)
        ->click('@add-opening-exception-button')
        ->assertScript(OPENING_EXCEPTION_DIALOG_SETTLED);
    pickDate($page, '#date', '2020-01-02');
    $page->press('@save-opening-exception-button')
        ->assertSee('Tanggal pengecualian tidak boleh sebelum hari ini.')
        ->assertScript('document.activeElement.id', 'date')
        ->assertNoJavaScriptErrors();

    $this->assertDatabaseCount('branch_opening_exceptions', 0);
});

it('D-244, D-621: Admin cabang hanya melihat butir "Jam buka" di menu baris cabangnya', function () {
    [$a] = openingHoursFixture('admin');

    visit('/admin/branches')->resize(1440, 900)->refresh()
        ->assertCount('[data-test^="branch-"][data-test$="-menu"]', 1)
        ->click("@branch-{$a->id}-menu")
        ->assertPresent("@edit-branch-{$a->id}")
        ->assertPresent("@opening-hours-branch-{$a->id}")
        ->assertCount('[data-test^="opening-hours-branch-"]', 1)
        ->assertNoJavaScriptErrors();
});

it('NFR-01, design/03-layout-navigation.md §6, design/06-accessibility.md §Keterbacaan, reflow, dan target sentuh: sheet jam buka dan dialog pengecualian tanpa scroll horizontal di 390/768/1440; kontrol 44 px di ponsel dan 40 px mulai tablet; fokus kembali ke pemicu', function () {
    [$a, , $user] = openingHoursFixture();
    BranchOpeningException::factory()->open('07:00', '20:00')->create(['branch_id' => $a->id, 'date' => '2099-02-02', 'reason' => str_repeat('Keterangan panjang ', 6), 'created_by_user_id' => $user->id]);
    $page = visit('/admin/branches');

    foreach ([390, 768, 1440] as $width) {
        $control = $width < 768 ? 44 : 40;
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width} halaman");

        $page->click("@branch-{$a->id}-menu")->click("@opening-hours-branch-{$a->id}")->assertScript(OPENING_SHEET_SETTLED)->assertPresent('#opens_at-1');
        expect($page->script('() => { const s = document.querySelector(\'[role="dialog"]\'); return s.scrollWidth > s.clientWidth || document.documentElement.scrollWidth > window.innerWidth; }'))->toBeFalse("lebar {$width} sheet")
            ->and($page->script('() => { const r = document.querySelector(\'[role="dialog"]\').getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth; }'))->toBeTrue("lebar {$width} sheet muat layar")
            ->and($page->script('() => { const box = document.querySelector("#opening-day-1").getBoundingClientRect(); const text = document.createRange(); text.selectNodeContents(document.querySelector(\'label[for="opening-day-1"]\')); const label = text.getBoundingClientRect(); return Math.abs((box.top + box.bottom) / 2 - (label.top + label.bottom) / 2) <= 2; }'))->toBeTrue("lebar {$width} label hari sejajar dengan kotak centangnya")
            ->and($page->script(openingBox('#opens_at-1', 'height')))->toBeGreaterThanOrEqual($control, "lebar {$width} jam buka")
            ->and($page->script(openingBox('[data-test="save-opening-hours-button"]', 'height')))->toBeGreaterThanOrEqual($control, "lebar {$width} simpan")
            ->and($page->script(openingBox('[data-test="add-opening-exception-button"]', 'height')))->toBeGreaterThanOrEqual($control, "lebar {$width} tambah");

        // Footer SheetActions (design/04-components/01-buttons-forms.md §11): ponsel bertumpuk dengan tombol utama di atas; mulai 768 px sebaris rata kanan, "Kembali" di kiri tombol utama.
        $footer = $page->script('() => { const save = document.querySelector(\'[data-test="save-opening-hours-button"]\').getBoundingClientRect(); const back = document.querySelector(\'[data-test="cancel-opening-hours-button"]\').getBoundingClientRect(); const sheet = document.querySelector(\'[role="dialog"]\').getBoundingClientRect(); return { sameRow: Math.abs(save.top - back.top) < 2, saveAbove: save.bottom <= back.top, backLeftOfSave: back.right <= save.left, saveAtRight: Math.round(sheet.right - save.right), saveBottomInSheet: save.bottom <= sheet.bottom }; }');
        expect($footer['saveBottomInSheet'])->toBeTrue("lebar {$width} footer di dalam sheet");
        if ($width < 768) {
            expect($footer['saveAbove'])->toBeTrue("lebar {$width} tombol utama di atas")->and($footer['sameRow'])->toBeFalse("lebar {$width} tombol bertumpuk");
        } else {
            expect($footer['sameRow'])->toBeTrue("lebar {$width} tombol sebaris")->and($footer['backLeftOfSave'])->toBeTrue("lebar {$width} Kembali di kiri")
                ->and($footer['saveAtRight'])->toBeLessThanOrEqual(24, "lebar {$width} rata kanan");
        }

        $page->click('@add-opening-exception-button')->assertScript(OPENING_EXCEPTION_DIALOG_SETTLED);
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width} dialog")
            ->and($page->script('() => { const r = document.querySelector(\'[role="dialog"][data-test="opening-exception-dialog"]\').getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth; }'))->toBeTrue("lebar {$width} dialog muat layar");
        $page->keys('[data-test="opening-exception-dialog"]', ['Escape'])
            ->assertScript('() => document.querySelector(\'[data-test="opening-exception-dialog"]\') === null', true)
            ->assertScript('document.activeElement.dataset.test', 'add-opening-exception-button');
        $page->keys('[role="dialog"]', ['Escape'])
            ->assertScript('() => document.querySelector(\'[role="dialog"]\') === null', true)
            ->assertScript('document.activeElement.dataset.test', "branch-{$a->id}-menu");
    }
});
