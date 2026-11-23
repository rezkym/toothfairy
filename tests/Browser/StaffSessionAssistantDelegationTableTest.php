<?php

use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorAssistantInvite;
use App\Models\DoctorBranch;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalEditDelegationRequest;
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
        ->assertQueryStringHas('assistants_direction', 'asc')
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

it('D-265: delegasi dokter — dua tabel, dua kumpulan kunci, satu kotak cari, responsif', function () {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    foreach (range(1, TABLE_E_TOTAL) as $number) {
        $assistant = User::factory()->assistantOf($owner->doctor, $branch)->withCurrentConsent()->create(['name' => sprintf('Asisten %02d', $number)]);
        $attributes = ['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'assistant_user_id' => $assistant->id];
        MedicalEditDelegation::factory()->create([...$attributes, 'valid_until' => now()->addDays($number)]);
        MedicalEditDelegationRequest::factory()->create([...$attributes, 'requested_valid_until' => now()->addDays($number)]);
    }
    $this->actingAs($owner);

    $page = visit('/staff/delegations');
    foreach (TABLE_E_WIDTHS as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        expect($page->script(tableEHorizontalScroll()))->toBeFalse("lebar {$width}");
        $page->assertSeeIn('[aria-label="Halaman daftar delegasi"] [data-slot="pagination-range"]', '1–20 dari 21')
            ->assertSeeIn('[aria-label="Halaman daftar permintaan delegasi"] [data-slot="pagination-range"]', '1–20 dari 21')
            ->assertSeeIn('@delegation-table-selection', '0 dari 20 baris dipilih')
            ->assertSeeIn('@delegation-request-table-selection', '0 dari 20 baris dipilih')
            ->screenshot(filename: "m13e-delegations-doctor-{$width}");
    }

    $page->resize(1440, 900)->refresh()
        ->click('[data-test="delegation-table"] [aria-label="Urutkan Asisten"]')
        ->assertQueryStringHas('delegations_direction', 'asc')
        ->click('[data-test="delegation-table"] [aria-label="Urutkan Asisten"]')
        ->assertQueryStringHas('delegations_sort', 'assistant')->assertQueryStringHas('delegations_direction', 'desc')
        ->assertAttribute('[data-test="delegation-table"] th:has([aria-label="Urutkan Asisten"])', 'aria-sort', 'descending')
        ->assertAttribute('[data-test="delegation-request-table"] th:has([aria-label="Urutkan Asisten"])', 'aria-sort', 'none');
    expect($page->script('() => document.querySelector(\'[data-test="delegation-table"] tbody tr\').textContent'))->toContain('Asisten 21');

    $page->click('[data-test="delegation-request-table"] [aria-label="Urutkan Berlaku sampai"]')
        ->assertQueryStringHas('requests_sort', 'valid_until')->assertQueryStringHas('delegations_sort', 'assistant')
        ->click('[aria-label="Halaman daftar delegasi"] a')->assertQueryStringHas('delegations_page', '2')
        ->assertQueryStringHas('requests_sort', 'valid_until')
        ->click('[aria-label="Halaman daftar permintaan delegasi"] a')->assertQueryStringHas('requests_page', '2')
        ->assertQueryStringHas('delegations_page', '2')
        ->type('#delegation-search', 'Cabang')->click('[role="search"] button[type="submit"]')
        ->assertQueryStringHas('q', 'Cabang')->assertQueryStringMissing('delegations_page')->assertQueryStringMissing('requests_page')
        ->assertQueryStringHas('delegations_sort', 'assistant')->assertQueryStringHas('requests_sort', 'valid_until');

    $page = visit('/staff/delegations')->resize(1440, 900);
    foreach ([
        '[data-test="delegation-table"] [aria-label="Urutkan Asisten"]',
        '[data-test="delegation-table"] [aria-label^="Pilih delegasi"]',
        '[data-test^="revoke-delegation-"]',
        '[data-test="delegation-request-table"] [aria-label="Urutkan Berlaku sampai"]',
        '[data-test="delegation-request-table"] [aria-label^="Pilih permintaan"]',
        '[data-test^="view-delegation-request-"]',
    ] as $focusable) {
        $page->script("() => document.querySelector('{$focusable}').focus()");
        $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    }

    $page->resize(390, 900)->refresh()->assertSee('Urutkan menurut');
    foreach ([
        ['delegation-table', 'Pilih delegasi', '[data-test^="revoke-delegation-"]'],
        ['delegation-request-table', 'Pilih permintaan', '[data-test^="view-delegation-request-"]'],
    ] as [$table, $label, $action]) {
        $box = $page->script(tableESelectBox($table, $label, $action));
        expect($box['apart'])->toBeTrue("{$table}: kotak pilih tidak menutupi tombol aksi")
            ->and($box['width'])->toBeGreaterThanOrEqual(44)->and($box['height'])->toBeGreaterThanOrEqual(44);
    }
    $page->click('[data-test="delegation-request-table"] tbody tr:first-child [aria-label^="Pilih permintaan"]')
        ->assertSeeIn('@delegation-request-table-selection', '1 dari 20 baris dipilih')
        ->assertMissing('[role="dialog"]')
        ->assertSeeIn('@delegation-table-selection', '0 dari 20 baris dipilih')->assertNoJavaScriptErrors();
});

it('D-265: delegasi asisten — delegasi dan permintaan saya, dua kumpulan kunci, responsif', function () {
    $doctor = User::factory()->doctor()->withCurrentConsent()->create()->doctor;
    $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $me = User::factory()->assistantOf($doctor, $branch)->withCurrentConsent()->create();
    foreach (range(1, TABLE_E_TOTAL) as $number) {
        $attributes = ['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'assistant_user_id' => $me->id];
        MedicalEditDelegation::factory()->create([...$attributes, 'valid_until' => now()->addDays($number)]);
        MedicalEditDelegationRequest::factory()->create([...$attributes, 'requested_valid_until' => now()->addDays($number)]);
    }
    $this->actingAs($me);

    $page = visit('/staff/delegations');
    foreach (TABLE_E_WIDTHS as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        expect($page->script(tableEHorizontalScroll()))->toBeFalse("lebar {$width}");
        $page->assertSeeIn('[aria-label="Halaman daftar delegasi"] [data-slot="pagination-range"]', '1–20 dari 21')
            ->assertSeeIn('[aria-label="Halaman daftar permintaan saya"] [data-slot="pagination-range"]', '1–20 dari 21')
            ->assertSeeIn('@delegation-table-selection', '0 dari 20 baris dipilih')
            ->assertSeeIn('@my-delegation-request-table-selection', '0 dari 20 baris dipilih')
            ->screenshot(filename: "m13e-delegations-assistant-{$width}");
    }

    $page->resize(1440, 900)->refresh()
        ->click('[data-test="delegation-table"] [aria-label="Urutkan Berlaku sampai"]')
        ->assertQueryStringHas('my_delegations_direction', 'asc')
        ->click('[data-test="delegation-table"] [aria-label="Urutkan Berlaku sampai"]')
        ->assertQueryStringHas('my_delegations_sort', 'valid_until')->assertQueryStringHas('my_delegations_direction', 'desc')
        ->assertAttribute('[data-test="delegation-table"] th:has([aria-label="Urutkan Berlaku sampai"])', 'aria-sort', 'descending')
        ->assertAttribute('[data-test="my-delegation-request-table"] th:has([aria-label="Urutkan Berlaku sampai"])', 'aria-sort', 'none')
        ->click('[data-test="my-delegation-request-table"] [aria-label="Urutkan Dokter"]')
        ->assertQueryStringHas('my_requests_sort', 'doctor')->assertQueryStringHas('my_delegations_sort', 'valid_until')
        ->click('[aria-label="Halaman daftar permintaan saya"] a')->assertQueryStringHas('my_requests_page', '2')
        ->assertQueryStringHas('my_requests_sort', 'doctor')
        ->type('#delegation-search', 'Cabang')->click('[role="search"] button[type="submit"]')
        ->assertQueryStringHas('q', 'Cabang')->assertQueryStringMissing('my_requests_page')->assertQueryStringMissing('my_delegations_page')
        ->assertQueryStringHas('my_delegations_sort', 'valid_until')->assertQueryStringHas('my_requests_sort', 'doctor');

    $page = visit('/staff/delegations')->resize(1440, 900);
    foreach ([
        '[data-test="delegation-table"] [aria-label="Urutkan Dokter"]',
        '[data-test="delegation-table"] [aria-label^="Pilih delegasi"]',
        '[data-test="my-delegation-request-table"] [aria-label="Urutkan Berlaku sampai"]',
        '[data-test="my-delegation-request-table"] [aria-label^="Pilih permintaan"]',
    ] as $focusable) {
        $page->script("() => document.querySelector('{$focusable}').focus()");
        $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    }

    $page->resize(390, 900)->refresh()->assertSee('Urutkan menurut')
        ->click('[data-test="delegation-table"] tbody tr:first-child [aria-label^="Pilih delegasi"]')
        ->assertSeeIn('@delegation-table-selection', '1 dari 20 baris dipilih')
        ->assertSeeIn('@my-delegation-request-table-selection', '0 dari 20 baris dipilih')->assertNoJavaScriptErrors();
});
