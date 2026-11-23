<?php

use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorAssistantInvite;
use App\Models\DoctorBranch;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\ListPagination;

/**
 * D-265 (T13.5, jalur E): tabel sesi, asisten, dan delegasi memakai Data Table. Pola K1 (08 §3 butir 2): 390/768/1440 tanpa
 * scroll horizontal halaman, urut kolom (query dan aria-sort), pilihan urut ponsel, kotak pilih (area sentuh, tidak
 * menghalangi aksi, klik tidak membuka baris), fokus keyboard, dan potret di tests/Browser/Screenshots (disalin ke
 * storage/logs/orca/m13-e/shots). Isi props, urutan server, dan N+1 dibuktikan Feature; komponen oleh Vitest.
 */
const TABLE_E_TOTAL = ListPagination::PER_PAGE + 1;
const TABLE_E_WIDTHS = [390, 768, 1440];
const TABLE_E_DATE = '2036-11-10';

function tableEHorizontalScroll(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

/** Kotak pilih pertama dan tombol aksi di barisnya tidak saling menutupi, dan area sentuh kotak ≥ 44px di ponsel. */
function tableESelectBox(string $table, string $checkboxLabelStart, string $actionSelector): string
{
    return <<<JS
        () => {
            const row = document.querySelector('[data-test="{$table}"] tbody tr');
            const box = row.querySelector('[aria-label^="{$checkboxLabelStart}"]').closest('label').getBoundingClientRect();
            const action = row.querySelector('{$actionSelector}').getBoundingClientRect();
            const apart = box.right <= action.left || action.right <= box.left || box.bottom <= action.top || action.bottom <= box.top;

            return { apart, width: box.width, height: box.height };
        }
        JS;
}

it('D-265: sesi — urut kolom, filter dan cari terbawa, pilih baris, responsif', function () {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    SystemSetting::factory()->create(['key' => 'default_session_capacity', 'value' => 9]);
    $sessions = collect(range(0, TABLE_E_TOTAL - 1))->map(fn (int $index) => AppointmentSession::factory()->create([
        'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id,
        'starts_at' => now('UTC')->setDate(2036, 11, 10)->setTime(0, 0)->addMinutes($index * 10),
        'ends_at' => now('UTC')->setDate(2036, 11, 10)->setTime(0, 0)->addMinutes($index * 10 + 10),
    ]));
    $this->actingAs($owner);

    $page = visit('/staff/sessions?date='.TABLE_E_DATE.'&sort=date&direction=desc');
    foreach (TABLE_E_WIDTHS as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        expect($page->script(tableEHorizontalScroll()))->toBeFalse("lebar {$width}");
        $page->assertSeeIn('[aria-label="Halaman daftar sesi"] [data-slot="pagination-range"]', '1–20 dari 21')
            ->assertSeeIn('@session-table-selection', '0 dari 20 baris dipilih')
            ->screenshot(filename: "m13e-sessions-{$width}");
    }

    $page->resize(1440, 900)->refresh()
        ->assertAttribute('[data-test="session-table"] th:has([aria-label="Urutkan Tanggal"])', 'aria-sort', 'descending');
    expect($page->script('() => document.querySelector(\'[data-test="session-table"] tbody tr\').dataset.test'))
        ->toBe('session-'.$sessions->last()->id, 'urut Tanggal menurun: sesi terakhir paling atas');

    $page->click('[aria-label="Urutkan Tanggal"]')->assertQueryStringMissing('sort')->assertQueryStringHas('date', TABLE_E_DATE)
        ->click('[aria-label="Urutkan Dokter"]')->assertQueryStringHas('sort', 'doctor')->assertQueryStringHas('direction', 'asc')
        ->type('#session-search', $owner->doctor->display_name)->click('[role="search"] button[type="submit"]')
        ->assertQueryStringHas('q', $owner->doctor->display_name)->assertQueryStringHas('sort', 'doctor')
        ->assertQueryStringHas('date', TABLE_E_DATE)
        ->click('[aria-label="Halaman daftar sesi"] a')->assertQueryStringHas('page', '2')->assertQueryStringHas('sort', 'doctor')
        ->assertQueryStringHas('q', $owner->doctor->display_name)
        ->fill('#filter-date', '2036-11-11')->assertQueryStringHas('date', '2036-11-11')->assertQueryStringHas('sort', 'doctor')
        ->assertQueryStringMissing('page');

    $page = visit('/staff/sessions?date='.TABLE_E_DATE)->resize(1440, 900);
    foreach (['[aria-label="Urutkan Tanggal"]', '[aria-label^="Pilih sesi"]', '[data-test^="edit-session-"]'] as $focusable) {
        $page->script("() => document.querySelector('[data-test=\"session-table\"] {$focusable}').focus()");
        $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    }

    $page->resize(390, 900)->refresh()->assertSee('Urutkan menurut');
    $box = $page->script(tableESelectBox('session-table', 'Pilih sesi', '[data-test^="edit-session-"]'));
    expect($box['apart'])->toBeTrue('kotak pilih tidak menutupi tombol Ubah')
        ->and($box['width'])->toBeGreaterThanOrEqual(44)->and($box['height'])->toBeGreaterThanOrEqual(44);
    $page->click('[data-test="session-'.$sessions->first()->id.'"] [aria-label^="Pilih sesi"]')
        ->assertSeeIn('@session-table-selection', '1 dari 20 baris dipilih')->assertNoJavaScriptErrors();
});

it('D-265: asisten dan undangan — dua tabel, dua kumpulan kunci, satu kotak cari, responsif', function () {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    foreach (range(1, TABLE_E_TOTAL) as $number) {
        DoctorAssistantAssignment::factory()->create([
            'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id,
            'assistant_user_id' => User::factory()->create(['name' => sprintf('Asisten %02d', $number)])->id,
        ]);
        DoctorAssistantInvite::factory()->create([
            'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'expires_at' => now()->addDays($number),
        ]);
    }
    $this->actingAs($owner);

    $page = visit('/staff/assistants');
    foreach (TABLE_E_WIDTHS as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        expect($page->script(tableEHorizontalScroll()))->toBeFalse("lebar {$width}");
        $page->assertSeeIn('[aria-label="Halaman daftar asisten"] [data-slot="pagination-range"]', '1–20 dari 21')
            ->assertSeeIn('[aria-label="Halaman daftar undangan"] [data-slot="pagination-range"]', '1–20 dari 21')
            ->assertSeeIn('@assistant-table-selection', '0 dari 20 baris dipilih')
            ->assertSeeIn('@invite-table-selection', '0 dari 20 baris dipilih')
            ->screenshot(filename: "m13e-assistants-{$width}");
    }

    $page->resize(1440, 900)->refresh()
        ->click('[data-test="assistant-table"] [aria-label="Urutkan Nama"]')
        ->click('[data-test="assistant-table"] [aria-label="Urutkan Nama"]')
        ->assertQueryStringHas('assistants_sort', 'name')->assertQueryStringHas('assistants_direction', 'desc')
        ->assertAttribute('[data-test="assistant-table"] th:has([aria-label="Urutkan Nama"])', 'aria-sort', 'descending')
        ->assertAttribute('[data-test="invite-table"] th:has([aria-label="Urutkan Cabang"])', 'aria-sort', 'none');
    expect($page->script('() => document.querySelector(\'[data-test="assistant-table"] tbody tr\').textContent'))->toContain('Asisten 21');

    $page->click('[data-test="invite-table"] [aria-label="Urutkan Kedaluwarsa"]')
        ->assertQueryStringHas('invites_sort', 'expires')->assertQueryStringHas('assistants_sort', 'name')
        ->assertQueryStringHas('assistants_direction', 'desc')
        ->click('[aria-label="Halaman daftar asisten"] a')->assertQueryStringHas('assistants_page', '2')
        ->assertQueryStringHas('invites_sort', 'expires')
        ->click('[aria-label="Halaman daftar undangan"] a')->assertQueryStringHas('invites_page', '2')
        ->assertQueryStringHas('assistants_page', '2')
        ->type('#assistant-search', 'Cabang')->click('[role="search"] button[type="submit"]')
        ->assertQueryStringHas('q', 'Cabang')->assertQueryStringMissing('assistants_page')->assertQueryStringMissing('invites_page')
        ->assertQueryStringHas('assistants_sort', 'name')->assertQueryStringHas('invites_sort', 'expires');

    $page = visit('/staff/assistants')->resize(1440, 900);
    foreach ([
        '[data-test="assistant-table"] [aria-label="Urutkan Nama"]',
        '[data-test="assistant-table"] [aria-label^="Pilih Asisten"]',
        '[data-test^="revoke-assignment-"]',
        '[data-test="invite-table"] [aria-label="Urutkan Kedaluwarsa"]',
        '[data-test="invite-table"] [aria-label^="Pilih undangan"]',
        '[data-test^="revoke-invite-"]',
    ] as $focusable) {
        $page->script("() => document.querySelector('{$focusable}').focus()");
        $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    }

    $page->resize(390, 900)->refresh()->assertSee('Urutkan menurut');
    foreach ([
        ['assistant-table', 'Pilih Asisten', '[data-test^="revoke-assignment-"]'],
        ['invite-table', 'Pilih undangan', '[data-test^="revoke-invite-"]'],
    ] as [$table, $label, $action]) {
        $box = $page->script(tableESelectBox($table, $label, $action));
        expect($box['apart'])->toBeTrue("{$table}: kotak pilih tidak menutupi tombol aksi")
            ->and($box['width'])->toBeGreaterThanOrEqual(44)->and($box['height'])->toBeGreaterThanOrEqual(44);
    }
    $page->click('[data-test="assistant-table"] tbody tr:first-child [aria-label^="Pilih Asisten"]')
        ->assertSeeIn('@assistant-table-selection', '1 dari 20 baris dipilih')
        ->assertSeeIn('@invite-table-selection', '0 dari 20 baris dipilih')->assertNoJavaScriptErrors();
});
