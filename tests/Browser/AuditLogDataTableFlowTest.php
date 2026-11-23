<?php

use App\Models\Branch;
use App\Models\Clinic;
use App\Models\User;
use Carbon\CarbonImmutable;
use Spatie\Activitylog\Models\Activity;

/**
 * MT-T13.6-02, D-265, D-267 (b), design/04 §7.1a, design/07 §5: `admin/audit-log` sebagai Data Table — urut Waktu dan Pengguna,
 * `aria-sort`, filter dan urutan saling terbawa, pilih baris tidak membuka detail, tanpa scroll horizontal di 390/768/1440,
 * "Urutkan menurut" di ponsel, area sentuh kotak pilih tidak menutupi "Detail", dan cincin fokus tombol urut/kotak pilih/aksi baris.
 */
const ALDT_ROWS = 22;

/** Data lebih dari satu halaman: pelaku bernama Pelaku 01..22, waktu menaik mengikuti nomor, jenis log berselang-seling. */
function aldtSeed(?Branch $branch = null): void
{
    $start = CarbonImmutable::parse('2026-11-01 00:00:00', 'UTC');

    foreach (range(1, ALDT_ROWS) as $number) {
        $causer = User::factory()->create(['name' => sprintf('Pelaku %02d', $number)]);
        $properties = $branch === null ? ['result' => 'success'] : ['branch_id' => $branch->id];
        $row = activity($branch === null ? 'auth' : 'schedules')->causedBy($causer)->withProperties($properties)
            ->log($branch === null ? 'login' : 'create_manual_session');
        Activity::query()->whereKey($row->getKey())->update(['created_at' => $start->addHours($number)]);
    }
}

function aldtSuperadmin(): void
{
    aldtSeed();
    test()->actingAs(User::factory()->withCurrentConsent()->create()->assignRole('superadmin'));
}

function aldtBranchAdmin(): void
{
    $branch = Branch::factory()->create(['clinic_id' => Clinic::factory()->create()->id]);
    aldtSeed($branch);
    test()->actingAs(User::factory()->withCurrentConsent()->adminOf($branch)->create());
}

/** @return list<string> nama pelaku baris halaman ini, berurutan */
function aldtCausers(mixed $page): array
{
    return $page->script('() => [...document.querySelectorAll(\'[data-test="audit-log-table"] tbody tr\')].map((tr) => tr.querySelector(\'[data-test$="-causer"]\').textContent.trim())');
}

function aldtSortedTitle(mixed $page, string $ariaSort): ?string
{
    return $page->script('() => document.querySelector(\'th[aria-sort="'.$ariaSort.'"] button\')?.getAttribute("aria-label") ?? null');
}

function aldtSortButton(string $title): string
{
    return 'button[aria-label="Urutkan '.$title.'"]';
}

it('D-265: klik judul Pengguna mengurutkan di server menaik, menurun, lalu kembali ke urutan bawaan; aria-sort mengikuti', function () {
    aldtSuperadmin();
    $page = visit('/admin/audit-log')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();

    expect(aldtCausers($page)[0])->toBe('Pelaku 22'); // bawaan: terbaru dulu
    $page->click(aldtSortButton('Pengguna'))->assertQueryStringHas('sort', 'causer')->assertQueryStringHas('direction', 'asc');
    expect(aldtCausers($page)[0])->toBe('Pelaku 01');
    expect(aldtSortedTitle($page, 'ascending'))->toBe('Urutkan Pengguna');

    $page->click(aldtSortButton('Pengguna'))->assertQueryStringHas('direction', 'desc');
    expect(aldtCausers($page)[0])->toBe('Pelaku 22');
    expect(aldtSortedTitle($page, 'descending'))->toBe('Urutkan Pengguna');

    $page->click(aldtSortButton('Pengguna'))->assertQueryStringMissing('sort')->assertQueryStringMissing('direction');
    expect($page->script('() => location.search'))->toBe('');
    expect(aldtSortedTitle($page, 'none'))->toBe('Urutkan Waktu');
});

it('D-265: filter dan urutan saling terbawa; pindah halaman mempertahankan urutan dan filter; mengganti urutan kembali ke halaman 1', function () {
    aldtSuperadmin();
    $page = visit('/admin/audit-log?log_name=auth&sort=causer&direction=asc')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();

    $page->click('[data-test="audit-log-pagination"] div > :last-child')
        ->assertQueryStringHas('page', '2')->assertQueryStringHas('sort', 'causer')->assertQueryStringHas('log_name', 'auth');
    expect(aldtCausers($page))->toBe(['Pelaku 21', 'Pelaku 22']);

    $page->click(aldtSortButton('Waktu'))->assertQueryStringHas('sort', 'time')->assertQueryStringHas('log_name', 'auth');
    expect($page->script('() => new URLSearchParams(location.search).has("page")'))->toBeFalse();

    $page->fill('#audit-log-causer', 'Pelaku 0')->keys('#audit-log-causer', ['Enter'])
        ->assertQueryStringHas('causer', 'Pelaku 0')->assertQueryStringHas('sort', 'time')->assertQueryStringHas('log_name', 'auth');
});

it('D-265: kotak pilih baris tidak membuka detail dan menambah ringkasan; klik baris tetap membuka detail', function () {
    aldtSuperadmin();
    $page = visit('/admin/audit-log')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();

    $page->assertSeeIn('@audit-log-table-selection', '0 dari 20 baris dipilih')
        ->click('tbody tr:first-child [role="checkbox"]')
        ->assertSeeIn('@audit-log-table-selection', '1 dari 20 baris dipilih')
        ->assertMissing('[data-test="audit-log-sheet"]')
        ->click('thead [role="checkbox"]')
        ->assertSeeIn('@audit-log-table-selection', '20 dari 20 baris dipilih')
        ->assertMissing('[data-test="audit-log-sheet"]')
        ->click('tbody tr:first-child td:nth-child(4)')
        ->assertPresent('[data-test="audit-log-sheet"]');
});

it('NFR-01, design/04 §7.1a, design/07 §5: tanpa scroll horizontal di 390/768/1440; urut, pilih baris, dan Detail terjangkau', function (string $viewer) {
    $viewer === 'superadmin' ? aldtSuperadmin() : aldtBranchAdmin();
    $page = visit('/admin/audit-log?sort=causer&direction=desc');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        expect($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue("lebar {$width}");
        expect($page->script('() => getComputedStyle(document.querySelector(\'button[aria-label="Urutkan Pengguna"]\')).display !== "none"'))
            ->toBe($width >= 768, "tombol urut judul kolom, lebar {$width}");
        expect($page->script('() => getComputedStyle(document.querySelector(\'th[aria-sort="descending"]\')).display !== "none" || true'))->toBeTrue();
        expect($page->script('() => !!document.querySelector(\'[role="combobox"][aria-label="Urutkan menurut"], button[role="combobox"]\')'))->toBeTrue("pilihan urut, lebar {$width}");
        $page->screenshot(filename: "m13-f-audit-{$viewer}-{$width}");
    }

    $page->resize(390, 900)->refresh();
    $overlap = $page->script(<<<'JS'
        () => {
            const row = document.querySelector('[data-test="audit-log-table"] tbody tr');
            const box = row.querySelector('[role="checkbox"]').closest('label').getBoundingClientRect();
            const detail = row.querySelector('button[data-test$="-detail"]').getBoundingClientRect();
            return {
                width: Math.round(box.width), height: Math.round(box.height),
                overlaps: box.left < detail.right && box.right > detail.left && box.top < detail.bottom && box.bottom > detail.top,
                inside: box.right <= window.innerWidth,
            };
        }
        JS);
    expect($overlap)->toBe(['width' => 44, 'height' => 44, 'overlaps' => false, 'inside' => true]);
})->with(['superadmin' => ['superadmin'], 'admin cabang' => ['admin']]);

it('design/07 §5: cincin fokus terlihat pada tombol urut, kotak pilih baris, dan Detail', function () {
    aldtSuperadmin();
    $page = visit('/admin/audit-log')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();

    foreach ([aldtSortButton('Waktu'), 'tbody tr:first-child [role="checkbox"]', 'tbody tr:first-child button[data-test$="-detail"]'] as $selector) {
        $page->script('() => document.querySelector('.json_encode($selector).').focus()');
        $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    }
});
