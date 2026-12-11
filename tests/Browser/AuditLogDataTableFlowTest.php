<?php

use App\Models\Branch;
use App\Models\Clinic;
use App\Models\User;
use Carbon\CarbonImmutable;
use Spatie\Activitylog\Models\Activity;

/**
 * MT-T13.6-02, D-265, D-267 (b), design/04-components/04-data-table.md §Urut kolom, design/06-accessibility.md §Tabel, kontrol, dan pemilih tanggal: `admin/audit-log` sebagai Data Table — urut Waktu dan Pengguna,
 * `aria-sort`, filter dan urutan saling terbawa, tanpa kotak pilih (D-271 (4)), tanpa scroll horizontal di 390/768/1440,
 * "Urutkan menurut" di ponsel, "Detail" terjangkau di layar, dan cincin fokus tombol urut/aksi baris.
 * [D-402] Siklus urut Pengguna, filter dan urutan saling terbawa, dan tanpa kotak pilih dipindah ke Vitest (`audit-log-table`,
 * `audit-log-filters`) dan Feature (`AuditLogSortTest`). Asersi hampa `... || true` dibuang (tidak ada harapan tertulis di
 * design/04-components/04-data-table.md §Urut kolom untuk `display` judul ber-aria-sort selain tombol urut yang sudah diperiksa).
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

function aldtSortButton(string $title): string
{
    return 'button[aria-label="Urutkan '.$title.'"]';
}

it('NFR-01, design/04-components/04-data-table.md §Urut kolom, design/06-accessibility.md §Tabel, kontrol, dan pemilih tanggal: tanpa scroll horizontal di 390/768/1440; urut dan Detail terjangkau', function (string $viewer) {
    $viewer === 'superadmin' ? aldtSuperadmin() : aldtBranchAdmin();
    $page = visit('/admin/audit-log?sort=causer&direction=desc');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        expect($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue("lebar {$width}");
        expect($page->script('() => getComputedStyle(document.querySelector(\'button[aria-label="Urutkan Pengguna"]\')).display !== "none"'))
            ->toBe($width >= 768, "tombol urut judul kolom, lebar {$width}");
        expect($page->script('() => !!document.querySelector(\'[role="combobox"][aria-label="Urutkan menurut"], button[role="combobox"]\')'))->toBeTrue("pilihan urut, lebar {$width}");
    }

    $page->resize(390, 900)->refresh();
    $detail = $page->script(<<<'JS'
        () => {
            const box = document.querySelector('[data-test="audit-log-table"] tbody tr button[data-test$="-detail"]').getBoundingClientRect();

            return { height: Math.round(box.height), inside: box.left >= 0 && box.right <= window.innerWidth };
        }
        JS);
    expect($detail)->toBe(['height' => 44, 'inside' => true]);
})->with(['superadmin' => ['superadmin'], 'admin cabang' => ['admin']]);

it('design/06-accessibility.md §Fokus keyboard: cincin fokus terlihat pada tombol urut dan Detail', function () {
    aldtSuperadmin();
    $page = visit('/admin/audit-log')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();

    foreach ([aldtSortButton('Waktu'), 'tbody tr:first-child button[data-test$="-detail"]'] as $selector) {
        $page->script('() => document.querySelector('.json_encode($selector).').focus()');
        $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    }
});
