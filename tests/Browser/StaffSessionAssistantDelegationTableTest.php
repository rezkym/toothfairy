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
 * scroll horizontal halaman, urut kolom (query dan aria-sort), pilihan urut ponsel, tanpa kotak pilih (D-271 (4)), fokus
 * keyboard, dan potret di tests/Browser/Screenshots (disalin ke storage/logs/orca/m13-e/shots). Isi props, urutan server, dan N+1 dibuktikan Feature; komponen oleh Vitest.
 */
const TABLE_E_TOTAL = ListPagination::PER_PAGE + 1;
const TABLE_E_WIDTHS = [390, 768, 1440];
const TABLE_E_DATE = '2036-11-10';
// D-286, D-291: bawaan 10 per halaman; rentang di baris bawah `{data-test tabel}-pagination` di baris bawah tabel.
const TABLE_E_FIRST_RANGE = '1–'.ListPagination::PER_PAGE.' dari '.TABLE_E_TOTAL;

function tableEHorizontalScroll(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

it('D-265, D-286, D-287, D-291, D-292, D-294: sesi — urut kolom, filter dan cari terbawa, pilih baris, responsif', function () {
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
        $page->assertSeeIn('[data-test="session-table-pagination"] [data-slot="pagination-range"]', TABLE_E_FIRST_RANGE)
            ->assertMissing('@session-table-selection')
            ->screenshot(filename: "m13e-sessions-{$width}");
    }

    $page->resize(1440, 900)->refresh()
        ->assertAttribute('[data-test="session-table"] th:has([aria-label="Urutkan Tanggal"])', 'aria-sort', 'descending');
    expect($page->script('() => document.querySelector(\'[data-test="session-table"] tbody tr\').dataset.test'))
        ->toBe('session-'.$sessions->last()->id, 'urut Tanggal menurun: sesi terakhir paling atas');

    $page->click('[aria-label="Urutkan Tanggal"]')->assertQueryStringMissing('sort')->assertQueryStringHas('date', TABLE_E_DATE)
        ->click('[aria-label="Urutkan Dokter"]')->assertQueryStringHas('sort', 'doctor')->assertQueryStringHas('direction', 'asc')
        ->type('#session-search', $owner->doctor->display_name)
        ->assertQueryStringHas('q', $owner->doctor->display_name)->assertQueryStringHas('sort', 'doctor')
        ->assertQueryStringHas('date', TABLE_E_DATE)
        ->click('[aria-label="Halaman daftar sesi"] button[aria-label="Ke halaman berikutnya"]')->assertQueryStringHas('page', '2')->assertQueryStringHas('sort', 'doctor')
        ->assertQueryStringHas('q', $owner->doctor->display_name)
        // D-292: tanggal dipilih lewat popover kalender (dibuka pada bulan tanggal yang berlaku).
        ->click('#filter-date')->click('[data-test="session-filter-date-popover"] td[data-day="2036-11-11"] button')
        ->assertQueryStringHas('date', '2036-11-11')->assertQueryStringHas('sort', 'doctor')
        ->assertQueryStringMissing('page');

    $page = visit('/staff/sessions?date='.TABLE_E_DATE)->resize(1440, 900);
    foreach (['[aria-label="Urutkan Tanggal"]', '[data-test^="edit-session-"]'] as $focusable) {
        $page->script("() => document.querySelector('[data-test=\"session-table\"] {$focusable}').focus()");
        $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    }

    $page->resize(390, 900)->refresh()->assertSee('Urutkan menurut');
    $page->assertMissing('[role="checkbox"]')->assertMissing('@session-table-selection')->assertNoJavaScriptErrors();
});

it('D-265, D-286, D-287, D-291, D-294: asisten dan undangan — dua tabel, dua kumpulan kunci, satu kotak cari, responsif', function () {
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
        $page->assertSeeIn('[data-test="assistant-table-pagination"] [data-slot="pagination-range"]', TABLE_E_FIRST_RANGE);
        // D-330 [lama: rentang Undangan diperiksa di 390/768/1440 — diubah atas izin user D-330]: di 390 daftar Undangan hanya terlihat
        // lewat segmen Undangan (dicek setelah loop); mulai 768px kedua daftar tampil.
        if ($width >= 768) {
            $page->assertSeeIn('[data-test="invite-table-pagination"] [data-slot="pagination-range"]', TABLE_E_FIRST_RANGE);
        }
        $page->assertMissing('@assistant-table-selection')
            ->assertMissing('@invite-table-selection')
            ->screenshot(filename: "m13e-assistants-{$width}");
    }

    visit('/staff/assistants?tab=undangan')->resize(390, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertSeeIn('[data-test="invite-table-pagination"] [data-slot="pagination-range"]', TABLE_E_FIRST_RANGE)
        ->assertMissing('@invite-table-selection');

    // D-330 [lama: 1440px — hanya lebar layar yang diubah, harapan sama]: tombol urut di judul kolom ada di bentuk tabel (kolom ≥35rem ≈ layar 1472px).
    $page->resize(1600, 900)->refresh()
        ->click('[data-test="assistant-table"] [aria-label="Urutkan Nama"]')
        ->assertQueryStringHas('assistants_direction', 'asc')
        ->click('[data-test="assistant-table"] [aria-label="Urutkan Nama"]')
        ->assertQueryStringHas('assistants_sort', 'name')->assertQueryStringHas('assistants_direction', 'desc')
        ->assertAttribute('[data-test="assistant-table"] th:has([aria-label="Urutkan Nama"])', 'aria-sort', 'descending')
        ->assertAttribute('[data-test="invite-table"] th:has([aria-label="Urutkan Cabang"])', 'aria-sort', 'none');
    expect($page->script('() => document.querySelector(\'[data-test="assistant-table"] tbody tr\').textContent'))->toContain(sprintf('Asisten %02d', TABLE_E_TOTAL)); // D-286: nama terakhir = PER_PAGE + 1

    $page->click('[data-test="invite-table"] [aria-label="Urutkan Kedaluwarsa"]')
        ->assertQueryStringHas('invites_sort', 'expires')->assertQueryStringHas('assistants_sort', 'name')
        ->assertQueryStringHas('assistants_direction', 'desc')
        ->click('[aria-label="Halaman daftar asisten"] button[aria-label="Ke halaman berikutnya"]')->assertQueryStringHas('assistants_page', '2')
        ->assertQueryStringHas('invites_sort', 'expires')
        ->click('[aria-label="Halaman daftar undangan"] button[aria-label="Ke halaman berikutnya"]')->assertQueryStringHas('invites_page', '2')
        ->assertQueryStringHas('assistants_page', '2')
        ->type('#assistant-search', 'Cabang')
        ->assertQueryStringHas('q', 'Cabang')->assertQueryStringMissing('assistants_page')->assertQueryStringMissing('invites_page')
        ->assertQueryStringHas('assistants_sort', 'name')->assertQueryStringHas('invites_sort', 'expires');

    $page = visit('/staff/assistants')->resize(1600, 900);
    foreach ([
        '[data-test="assistant-table"] [aria-label="Urutkan Nama"]',
        '[data-test^="revoke-assignment-"]',
        '[data-test="invite-table"] [aria-label="Urutkan Kedaluwarsa"]',
        '[data-test^="revoke-invite-"]',
    ] as $focusable) {
        $page->script("() => document.querySelector('{$focusable}').focus()");
        $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    }

    $page->resize(390, 900)->refresh()->assertSee('Urutkan menurut');
    $page->assertMissing('[role="checkbox"]')->assertMissing('@assistant-table-selection')
        ->assertMissing('@invite-table-selection')->assertNoJavaScriptErrors();
});

it('D-265, D-286, D-287, D-291, D-294: delegasi dokter — dua tabel, dua kumpulan kunci, satu kotak cari, responsif', function () {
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
        $page->navigate('/staff/delegations')->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        expect($page->script(tableEHorizontalScroll()))->toBeFalse("lebar {$width}");
        $page->assertSeeIn('[data-test="delegation-table-pagination"] [data-slot="pagination-range"]', TABLE_E_FIRST_RANGE)
            ->assertMissing('@delegation-table-selection')
            ->assertMissing('@delegation-request-table');
        // D-333: dua tab di semua lebar; panel tab tidak aktif tidak berisi tabel.
        $page->click('@delegations-tab-permintaan')->assertQueryStringHas('tab', 'permintaan')
            ->assertSeeIn('[data-test="delegation-request-table-pagination"] [data-slot="pagination-range"]', TABLE_E_FIRST_RANGE)
            ->assertMissing('@delegation-request-table-selection')
            ->assertMissing('@delegation-table')
            ->screenshot(filename: "m13e-delegations-doctor-{$width}");
        expect($page->script(tableEHorizontalScroll()))->toBeFalse("lebar {$width} (Permintaan)");
    }

    // D-333: tombol urut judul kolom ada di bentuk tabel (layar ≥768px): dibaca di 1600px.
    $page->navigate('/staff/delegations')->resize(1600, 900)->refresh()
        ->click('[data-test="delegation-table"] [aria-label="Urutkan Asisten"]')
        ->assertQueryStringHas('delegations_direction', 'asc')
        ->click('[data-test="delegation-table"] [aria-label="Urutkan Asisten"]')
        ->assertQueryStringHas('delegations_sort', 'assistant')->assertQueryStringHas('delegations_direction', 'desc')
        ->assertAttribute('[data-test="delegation-table"] th:has([aria-label="Urutkan Asisten"])', 'aria-sort', 'descending');
    expect($page->script('() => document.querySelector(\'[data-test="delegation-table"] tbody tr\').textContent'))->toContain(sprintf('Asisten %02d', TABLE_E_TOTAL)); // D-286: nama terakhir = PER_PAGE + 1

    // Pindah tab membawa kunci tab Delegasi; tiap tab punya cari, halaman, dan urutan sendiri.
    $page->click('@delegations-tab-permintaan')->assertQueryStringHas('tab', 'permintaan')->assertQueryStringHas('delegations_sort', 'assistant')
        ->click('[data-test="delegation-request-table"] [aria-label="Urutkan Berlaku sampai"]')
        ->assertQueryStringHas('requests_sort', 'valid_until')->assertQueryStringHas('delegations_sort', 'assistant')
        ->assertAttribute('[data-test="delegation-request-table"] th:has([aria-label="Urutkan Berlaku sampai"])', 'aria-sort', 'ascending')
        ->click('[aria-label="Halaman daftar permintaan delegasi"] button[aria-label="Ke halaman berikutnya"]')->assertQueryStringHas('requests_page', '2')
        ->assertQueryStringHas('requests_sort', 'valid_until')
        ->type('#delegation-request-search', 'Cabang')
        ->assertQueryStringHas('requests_q', 'Cabang')->assertQueryStringMissing('requests_page')->assertQueryStringMissing('q')
        ->assertQueryStringHas('requests_sort', 'valid_until')->assertQueryStringHas('delegations_sort', 'assistant');

    $page->click('@delegations-tab-delegasi')->assertQueryStringMissing('tab')
        ->assertQueryStringHas('requests_q', 'Cabang')
        ->click('[aria-label="Halaman daftar delegasi"] button[aria-label="Ke halaman berikutnya"]')->assertQueryStringHas('delegations_page', '2')
        ->assertQueryStringHas('delegations_sort', 'assistant')
        ->type('#delegation-search', 'Cabang')
        ->assertQueryStringHas('delegations_q', 'Cabang')->assertQueryStringMissing('delegations_page')
        ->assertQueryStringHas('requests_q', 'Cabang')->assertQueryStringHas('delegations_sort', 'assistant');

    $page = visit('/staff/delegations')->resize(1600, 900);
    foreach ([
        '[data-test="delegation-table"] [aria-label="Urutkan Asisten"]',
        '[data-test^="revoke-delegation-"]',
    ] as $focusable) {
        $page->script("() => document.querySelector('{$focusable}').focus()");
        $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    }
    $page = visit('/staff/delegations?tab=permintaan')->resize(1600, 900);
    foreach ([
        '[data-test="delegation-request-table"] [aria-label="Urutkan Berlaku sampai"]',
        '[data-test^="view-delegation-request-"]',
    ] as $focusable) {
        $page->script("() => document.querySelector('{$focusable}').focus()");
        $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    }

    $page->resize(390, 900)->refresh()->assertSee('Urutkan menurut');
    $page->assertMissing('[role="checkbox"]')->assertMissing('@delegation-request-table-selection')->assertNoJavaScriptErrors();
});

it('D-265, D-286, D-287, D-291, D-294: delegasi asisten — delegasi dan permintaan saya, dua kumpulan kunci, responsif', function () {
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
        $page->navigate('/staff/delegations')->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        expect($page->script(tableEHorizontalScroll()))->toBeFalse("lebar {$width}");
        $page->assertSeeIn('[data-test="delegation-table-pagination"] [data-slot="pagination-range"]', TABLE_E_FIRST_RANGE)
            ->assertMissing('@delegation-table-selection')
            ->assertMissing('@my-delegation-request-table');
        // D-333: dua tab di semua lebar; panel tab tidak aktif tidak berisi tabel.
        $page->click('@delegations-tab-permintaan')->assertQueryStringHas('tab', 'permintaan')
            ->assertSeeIn('[data-test="my-delegation-request-table-pagination"] [data-slot="pagination-range"]', TABLE_E_FIRST_RANGE)
            ->assertMissing('@my-delegation-request-table-selection')
            ->assertMissing('@delegation-table')
            ->screenshot(filename: "m13e-delegations-assistant-{$width}");
        expect($page->script(tableEHorizontalScroll()))->toBeFalse("lebar {$width} (Permintaan)");
    }

    // D-333: tombol urut judul kolom ada di bentuk tabel (layar ≥768px): dibaca di 1600px.
    $page->navigate('/staff/delegations')->resize(1600, 900)->refresh()
        ->click('[data-test="delegation-table"] [aria-label="Urutkan Berlaku sampai"]')
        ->assertQueryStringHas('my_delegations_direction', 'asc')
        ->click('[data-test="delegation-table"] [aria-label="Urutkan Berlaku sampai"]')
        ->assertQueryStringHas('my_delegations_sort', 'valid_until')->assertQueryStringHas('my_delegations_direction', 'desc')
        ->assertAttribute('[data-test="delegation-table"] th:has([aria-label="Urutkan Berlaku sampai"])', 'aria-sort', 'descending');

    $page->click('@delegations-tab-permintaan')->assertQueryStringHas('tab', 'permintaan')->assertQueryStringHas('my_delegations_sort', 'valid_until')
        ->click('[data-test="my-delegation-request-table"] [aria-label="Urutkan Dokter"]')
        ->assertQueryStringHas('my_requests_sort', 'doctor')->assertQueryStringHas('my_delegations_sort', 'valid_until')
        ->click('[aria-label="Halaman daftar permintaan saya"] button[aria-label="Ke halaman berikutnya"]')->assertQueryStringHas('my_requests_page', '2')
        ->assertQueryStringHas('my_requests_sort', 'doctor')
        ->type('#delegation-request-search', 'Cabang')
        ->assertQueryStringHas('my_requests_q', 'Cabang')->assertQueryStringMissing('my_requests_page')->assertQueryStringMissing('q')
        ->assertQueryStringHas('my_delegations_sort', 'valid_until')->assertQueryStringHas('my_requests_sort', 'doctor');

    $page->click('@delegations-tab-delegasi')->assertQueryStringMissing('tab')
        ->type('#delegation-search', 'Cabang')
        ->assertQueryStringHas('my_delegations_q', 'Cabang')->assertQueryStringMissing('my_delegations_page')
        ->assertQueryStringHas('my_requests_q', 'Cabang')->assertQueryStringHas('my_delegations_sort', 'valid_until');

    $page = visit('/staff/delegations')->resize(1600, 900);
    $page->script('() => document.querySelector(\'[data-test="delegation-table"] [aria-label="Urutkan Dokter"]\').focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page = visit('/staff/delegations?tab=permintaan')->resize(1600, 900);
    $page->script('() => document.querySelector(\'[data-test="my-delegation-request-table"] [aria-label="Urutkan Berlaku sampai"]\').focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    $page->resize(390, 900)->refresh()->assertSee('Urutkan menurut')
        ->assertMissing('[role="checkbox"]')->assertMissing('@my-delegation-request-table-selection')->assertNoJavaScriptErrors();
});
