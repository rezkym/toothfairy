<?php

use App\Enums\DelegationRequestStatus;
use App\Enums\DelegationStatus;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalEditDelegationRequest;
use App\Models\User;

require_once __DIR__.'/ExpandableTextHelpers.php';

require_once __DIR__.'/DateFieldHelpers.php';

/**
 * ACCESS-10, domains/06-clinical-records/ui.md §2.6 Delegasi; halaman `staff/delegations/index` untuk dokter (MT-T6.3-02 bagian B):
 * domains/06-clinical-records/ui.md §2.6 (tabel asisten, field chip neutral, cabang, berlaku sampai, badge; "Beri delegasi" form di sheet;
 * cabut = dialog), design/04-components/02-cards-alerts-badges.md §8.2, design/04-components/05-overlays-feedback.md §1, §2, design/03-layout-navigation-sidebar.md §2.1 (item "Delegasi" grup Dokter), design/05-ux-writing.md §15.1, design/06-accessibility.md §Fokus keyboard,
 * kontrak D-169/D-170 (domains/06-clinical-records/backend.md §1, §5), teks dan bentuk D-171. Status/otorisasi sudah di Feature
 * (`DelegationIndexTest`, `MedicalEditDelegationTest`); di sini hanya alur ujung-ke-ujung, tampilan, keyboard (D-111).
 */
const DELEGATION_NAV = '[data-sidebar="sidebar"] [data-test="nav-doctor-delegations"]';
const DELEGATION_SHEET = '[role="dialog"]';

/** Sheet terbuka dan semua animasinya selesai — syarat sebelum membuka Select di dalamnya (D-111 butir 6: ganti `->wait()` tetap). */
const DELEGATION_SHEET_SETTLED = '() => { const dialog = document.querySelector(\'[role="dialog"]\'); return dialog !== null && dialog.getAttribute("data-state") === "open" && dialog.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running"); }';

/** @return array{0: User, 1: Branch, 2: User} dokter (Cabang Makassar, WITA), cabang, asisten aktif "Sari Asisten" */
function delegationDoctor(): array
{
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create(['name' => 'Cabang Makassar', 'timezone' => 'Asia/Makassar']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    $assistant = User::factory()->assistantOf($owner->doctor, $branch)->withCurrentConsent()->create(['name' => 'Sari Asisten']);
    test()->actingAs($owner);

    return [$owner, $branch, $assistant];
}

/** @param  array<string, mixed>  $attributes */
function delegationFor(User $owner, Branch $branch, User $assistant, array $attributes = []): MedicalEditDelegation
{
    return MedicalEditDelegation::factory()->create([
        'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'assistant_user_id' => $assistant->id,
        'allowed_fields' => ['complaint', 'diagnosis'], 'valid_until' => '2036-11-20 09:00:00', ...$attributes,
    ]);
}

function delegationPage(int $width = 1440, string $tab = ''): mixed
{
    // D-333: Delegasi tanpa kunci; Permintaan = `?tab=permintaan`.
    return visit('/staff/delegations'.($tab === '' ? '' : "?tab={$tab}"))->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

function delegationHorizontalScroll(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

it('ACCESS-10, D-171, D-333: h1, judul halaman, tombol utama Beri delegasi, dua tab, dan header kolom lengkap (tabel bawaan tanpa tombol Detail; bentuk ringkas di ponsel tetap mengurutkan menurut Cabang)', function () {
    // D-265: tabel kosong digantikan kalimat kosong, jadi header diperiksa dengan satu delegasi.
    [$owner, $branch, $assistant] = delegationDoctor();
    $delegation = delegationFor($owner, $branch, $assistant);

    $page = delegationPage(1600);
    $page->assertTitleContains('Delegasi')
        ->assertScript('document.querySelector("main h1").textContent', 'Delegasi')
        ->assertSeeIn('@grant-delegation-button', 'Beri delegasi')
        ->assertSeeIn('@delegations-tab-delegasi', 'Delegasi')
        ->assertSeeIn('@delegations-tab-permintaan', 'Permintaan')
        ->assertSeeIn('[data-test="delegation-table"] thead [aria-label="Urutkan Asisten"]', 'Asisten')
        ->assertSeeIn('[data-test="delegation-table"] thead', 'Field')
        ->assertSeeIn('[data-test="delegation-table"] thead [aria-label="Urutkan Cabang"]', 'Cabang')
        ->assertSeeIn('[data-test="delegation-table"] thead [aria-label="Urutkan Berlaku sampai"]', 'Berlaku sampai')
        ->assertSeeIn('[data-test="delegation-table"] thead', 'Status')
        ->assertSeeIn('[data-test="delegation-table"] thead', 'Aksi')
        // D-333: Field dan Cabang kembali ke baris tabel; tombol dan dialog Detail dihapus.
        ->assertSeeIn("@delegation-{$delegation->id}-branch", 'Cabang Makassar')
        ->assertMissing("@view-delegation-detail-{$delegation->id}")
        ->assertMissing('[data-test="delegation-detail-list"]');
    // Bentuk ringkas (ponsel): urut Cabang tersedia lewat "Urutkan menurut".
    $page->resize(390, 900)->refresh()
        ->click('[data-slot="data-table-controls"] > :nth-child(1) [role="combobox"]')
        ->assertPresent('[role="option"]:has-text("Cabang")');
});

it('ACCESS-10, design/04-components/05-overlays-feedback.md §8, D-171: state kosong; tanpa asisten aktif tombol Beri delegasi nonaktif dengan alasan', function () {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    test()->actingAs($owner);

    delegationPage()
        ->assertSeeIn('@delegation-empty', 'Belum ada delegasi. Beri delegasi agar asisten dapat mengubah catatan medis tertentu.')
        ->assertScript('document.querySelectorAll(`[data-test="delegation-table"] tbody tr`).length', 1)
        ->assertSeeIn('@no-assistant-hint', 'Belum ada asisten aktif. Undang asisten di halaman Asisten.')
        ->assertAttribute('@grant-delegation-button', 'disabled', '');
});

it('ACCESS-10, D-25, D-36, D-38, D-169, D-171: Beri delegasi — sheet berisi pemilih asisten dan cabang, 8 field tanpa Catatan internal, izin tampilan, berlaku sampai; simpan → toast, baris baru, sheet tertutup, fokus kembali', function () {
    [$owner, $branch, $assistant] = delegationDoctor();
    $second = Branch::factory()->create(['name' => 'Cabang Cempaka', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $second->id]);
    User::factory()->assistantOf($owner->doctor, $second)->withCurrentConsent()->create(['name' => 'Budi Asisten']);
    // D-502: dalam batas 30 hari; jam setempat cabang (WITA) 17.00.
    $validUntil = now('Asia/Makassar')->addDays(10)->setTime(17, 0);

    $page = delegationPage();
    $page->click('@grant-delegation-button')
        ->assertSeeIn(DELEGATION_SHEET, 'Beri delegasi')
        ->assertSeeIn('label[for="assistant_option"]', 'Asisten dan cabang')
        ->assertSeeIn(DELEGATION_SHEET.' fieldset legend', 'Field yang boleh diubah')
        ->assertCount(DELEGATION_SHEET.' fieldset [role="checkbox"]', 8)
        ->assertDontSeeIn(DELEGATION_SHEET, 'Catatan internal')
        ->assertSeeIn('label[for="can_manage_visibility"]', 'Boleh mengatur apa yang dilihat pasien')
        ->assertScript('document.getElementById("valid_until").tagName', 'BUTTON')
        ->assertSeeIn('#valid_until', 'Pilih tanggal')
        ->assertAttribute('#valid_until-time', 'inputmode', 'numeric')
        ->assertValue('#valid_until-time', '')
        ->assertMissing('input[type="datetime-local"]')
        ->assertSeeIn('@save-delegation-button', 'Simpan')
        ->assertSeeIn('@cancel-delegation-button', 'Kembali');

    // Select dibuka setelah animasi buka sheet selesai (penantian kondisi, bukan jeda tetap).
    $page->assertScript(DELEGATION_SHEET_SETTLED)->click('#assistant_option')->click('[role="option"]:has-text("Sari Asisten · Cabang Makassar")')
        ->assertSeeIn('#valid_until-help', 'Waktu setempat cabang (WITA).')
        ->click('@field-option-diagnosis')
        ->click('@field-option-odontogram')
        ->click('#can_manage_visibility');
    pickDate($page, '#valid_until', $validUntil->format('Y-m-d'));
    $page->fill('#valid_until-time', $validUntil->format('H:i'))
        ->assertValue('#valid_until-time', $validUntil->format('H.i'))
        ->press('@save-delegation-button')
        ->assertSee('Delegasi edit untuk Sari Asisten berhasil diberikan.')
        ->assertMissing(DELEGATION_SHEET)
        ->assertNoJavaScriptErrors();

    $delegation = MedicalEditDelegation::query()->sole();
    expect($delegation->assistant_user_id)->toBe($assistant->id)
        ->and($delegation->branch_id)->toBe($branch->id)
        ->and($delegation->allowed_fields)->toBe(['diagnosis', 'odontogram'])
        ->and($delegation->can_manage_visibility)->toBeTrue()
        ->and($delegation->valid_until->equalTo($validUntil))->toBeTrue();
    $page->assertSeeIn("@delegation-{$delegation->id}-valid-until", (new IntlDateFormatter('id', IntlDateFormatter::NONE, IntlDateFormatter::NONE, 'Asia/Makassar', null, 'd MMM y'))->format($validUntil->getTimestamp()).', 17.00 WITA')
        ->assertSeeIn("@delegation-{$delegation->id}-status", 'Aktif')
        ->assertScript('document.activeElement.dataset.test', 'grant-delegation-button');
});

it('D-36, D-38, D-169, design/04-components/01-buttons-forms.md §5: galat 422 tampil di bawah field, fokus ke galat pertama, sheet tetap terbuka, tidak ada delegasi dibuat', function () {
    delegationDoctor();

    $page = delegationPage();
    $page->click('@grant-delegation-button')
        ->assertSeeIn('#assistant_option', 'Sari Asisten · Cabang Makassar');
    pickDate($page, '#valid_until', '2020-01-01');
    $page->fill('#valid_until-time', '08:00')
        ->press('@save-delegation-button')
        ->assertSeeIn('#allowed_fields-error', 'Pilih minimal satu field, atau izinkan mengatur apa yang dilihat pasien.')
        ->assertSeeIn('#valid_until-error', 'Berlaku sampai harus di masa depan.')
        ->assertAttribute('#valid_until', 'aria-invalid', 'true')
        ->assertPresent(DELEGATION_SHEET)
        ->assertScript('document.activeElement.id', 'allowed_fields')
        ->assertNoJavaScriptErrors();

    expect(MedicalEditDelegation::query()->count())->toBe(0);
});

it('ACCESS-10, D-169, D-171, design/04-components/05-overlays-feedback.md §1: Cabut → dialog bernama asisten, fokus awal Kembali; konfirmasi → toast, badge Dicabut, tombol hilang, fokus ke tab Delegasi', function () {
    [$owner, $branch, $assistant] = delegationDoctor();
    $delegation = delegationFor($owner, $branch, $assistant);

    $page = delegationPage();
    $page->click("@revoke-delegation-{$delegation->id}")
        ->assertSeeIn('[role="dialog"] h2', 'Cabut delegasi Sari Asisten?')
        ->assertSeeIn('[role="dialog"]', 'Sari Asisten tidak dapat lagi mengubah catatan medis lewat delegasi ini di Cabang Makassar.')
        ->assertSeeIn('@cancel-revoke-delegation-button', 'Kembali')
        ->assertSeeIn('@confirm-revoke-delegation-button', 'Cabut delegasi')
        ->assertScript('document.activeElement.dataset.test', 'cancel-revoke-delegation-button')
        ->press('@confirm-revoke-delegation-button')
        ->assertSee('Delegasi edit untuk Sari Asisten berhasil dicabut.')
        ->assertMissing('[role="dialog"]')
        ->assertSeeIn("@delegation-{$delegation->id}-status", 'Dicabut')
        ->assertMissing("@revoke-delegation-{$delegation->id}")
        ->assertScript('document.activeElement.dataset.test', 'delegations-tab-delegasi')
        ->assertNoJavaScriptErrors();

    expect($delegation->refresh()->status)->toBe(DelegationStatus::Revoked);
});

it('D-114, design/06-accessibility.md §Fokus keyboard: alur keyboard — Enter membuka sheet dan dialog, fokus terkurung, Esc menutup dan fokus kembali ke pemicu bercincin fokus', function () {
    [$owner, $branch, $assistant] = delegationDoctor();
    $delegation = delegationFor($owner, $branch, $assistant);

    $page = delegationPage();
    $page->script('() => document.querySelector(\'[data-test="grant-delegation-button"]\').focus()');
    $page->keys('@grant-delegation-button', ['Enter'])
        ->assertPresent(DELEGATION_SHEET)
        ->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true);

    for ($i = 0; $i < 14; $i++) {
        $page->keys(DELEGATION_SHEET, ['Tab']);
        $page->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true);
    }

    $page->keys(DELEGATION_SHEET, ['Escape'])
        ->assertMissing(DELEGATION_SHEET)
        ->assertScript('document.activeElement.dataset.test', 'grant-delegation-button')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    $page->script("() => document.querySelector('[data-test=\"revoke-delegation-{$delegation->id}\"]').focus()");
    $page->keys("@revoke-delegation-{$delegation->id}", ['Enter'])
        ->assertScript('document.activeElement.dataset.test', 'cancel-revoke-delegation-button')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('[role="dialog"]', ['Escape'])
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', "revoke-delegation-{$delegation->id}");
    expect($delegation->refresh()->status)->toBe(DelegationStatus::Active);
});

it('ACCESS-10, design/03-layout-navigation-sidebar.md §2.1, D-171: item Delegasi di grup Dokter sesudah Asisten, aktif di halamannya, dan membuka halaman dari dashboard', function () {
    delegationDoctor();

    $page = delegationPage();
    $page->assertSeeIn(DELEGATION_NAV, 'Delegasi')
        ->assertAttribute(DELEGATION_NAV, 'href', '/staff/delegations')
        ->assertAttribute('[data-sidebar="sidebar"] [data-active="true"][data-test^="nav-"]', 'data-test', 'nav-doctor-delegations');
    expect($page->script('() => { const a = document.querySelector(\'[data-test="nav-doctor-assistants"]\'); const d = document.querySelector(\'[data-test="nav-doctor-delegations"]\'); return Boolean(a.compareDocumentPosition(d) & Node.DOCUMENT_POSITION_FOLLOWING); }'))->toBeTrue();

    visit('/dashboard')->resize(1440, 900)->refresh()
        // D-262: anak muncul setelah induknya dibuka (lama: langsung diklik).
        ->click('[data-sidebar="sidebar"] [data-test="nav-doctor-assistants-toggle"]')
        ->click(DELEGATION_NAV)
        ->assertPathIs('/staff/delegations')
        ->assertNoJavaScriptErrors();
});

it('NFR-01, design/03-layout-navigation.md §6, design/04-components/01-buttons-forms.md §1, design/04-components/05-overlays-feedback.md §2, K1: tanpa scroll horizontal di 390/768/1440 dengan nama panjang, termasuk sheet terbuka; target sentuh ponsel', function () {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create(['name' => 'Cabang Dengan Nama Yang Sangat Panjang Sekali Untuk Menguji Tata Letak']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    $assistant = User::factory()->assistantOf($owner->doctor, $branch)->withCurrentConsent()
        ->create(['name' => 'Nama Asisten Yang Sangat Panjang Sekali Untuk Menguji Tata Letak Baris Daftar']);
    test()->actingAs($owner);
    $delegation = delegationFor($owner, $branch, $assistant, [
        'allowed_fields' => ['complaint', 'findings', 'diagnosis', 'treatment', 'medication', 'summary', 'recommendation', 'odontogram'],
        'can_manage_visibility' => true,
    ]);

    $page = visit('/staff/delegations');

    foreach ([390, 768, 1440] as $width) {
        // refresh() menutup sheet dari lebar sebelumnya; sheet dibuka ulang di tiap lebar.
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $trigger = "[data-test=\"revoke-delegation-{$delegation->id}\"]";
        $minTrigger = $width < 768 ? 44 : 32;

        expect($page->script(delegationHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script("() => Math.round(document.querySelector('{$trigger}').getBoundingClientRect().height)"))->toBeGreaterThanOrEqual($minTrigger, "lebar {$width}")
            ->and($page->script("() => { const b = document.querySelector('{$trigger}').getBoundingClientRect(); return b.left >= 0 && b.right <= window.innerWidth; }"))->toBeTrue("lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="grant-delegation-button"]\').getBoundingClientRect().height)'))->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}");

        // assertScript diulang otomatis sampai animasi masuk sheet selesai (06-testing-pola-browser.md §Penantian: tanpa jeda tetap).
        $page->click('@grant-delegation-button')->assertPresent(DELEGATION_SHEET)
            ->assertScript('(() => { const r = document.querySelector(\'[role="dialog"]\').getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth + 1; })()', true);
        expect($page->script(delegationHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => document.querySelector(\'[data-test="save-delegation-button"]\').offsetHeight'))->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="field-option-complaint"]\').closest("div").getBoundingClientRect().height)'))->toBeGreaterThanOrEqual(44, "lebar {$width}");
    }
});

/*
 * MT-T6.3a-02 bagian B (D-172, D-173, D-174): seksi "Permintaan" dokter (domains/06-clinical-records/ui.md §2.6: daftar baris asisten, field diminta chip
 * neutral, cabang, berlaku sampai, centang visibilitas, alasan, badge DelegationRequestStatus; detail di sheet dengan
 * "Setujui" apa adanya + "Tolak" → dialog catatan) dan hitungan "Delegasi N" di sidebar (design/03-layout-navigation-sidebar.md §2.1). Props/otorisasi
 * sudah di Feature `DelegationIndexTest`/`MedicalEditDelegationRequestTest`; di sini tampilan, alur dan keyboard (D-111).
 */
const DELEGATION_REQUEST_SHEET = '[data-test="delegation-request-sheet"]';

/** @param  array<string, mixed>  $attributes */
function delegationRequestFor(User $owner, Branch $branch, User $assistant, array $attributes = []): MedicalEditDelegationRequest
{
    return MedicalEditDelegationRequest::factory()->create([
        'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'assistant_user_id' => $assistant->id,
        'requested_fields' => ['complaint', 'odontogram'], 'requested_valid_until' => '2036-11-20 09:00:00',
        'can_manage_visibility' => true, 'reason' => 'Membantu melengkapi catatan kunjungan.', ...$attributes,
    ]);
}

it('ACCESS-10, domains/06-clinical-records/spec.md §4.8, D-32, D-172, D-174, D-333: detail di sheet → Setujui apa adanya → toast, baris hilang (tab tetap dengan kalimat kosong), delegasi baru Aktif di tabel, fokus ke tab Permintaan', function () {
    [$owner, $branch, $assistant] = delegationDoctor();
    $request = delegationRequestFor($owner, $branch, $assistant);

    $page = delegationPage(1440, 'permintaan');
    $page->click("@view-delegation-request-{$request->id}")
        ->assertSeeIn(DELEGATION_REQUEST_SHEET.' h2', 'Sari Asisten')
        ->assertSeeIn(DELEGATION_REQUEST_SHEET, 'Permintaan delegasi edit · Cabang Makassar')
        ->assertSeeIn(DELEGATION_REQUEST_SHEET, '20 Nov 2036, 17.00 WITA')
        ->assertSeeIn('@delegation-request-sheet-reason', 'Membantu melengkapi catatan kunjungan.')
        ->assertMissing(DELEGATION_REQUEST_SHEET.' input')
        ->press('@approve-delegation-request-button')
        ->assertSee('Permintaan delegasi edit untuk Sari Asisten berhasil disetujui.')
        ->assertMissing(DELEGATION_REQUEST_SHEET)
        ->assertSeeIn('@delegation-request-empty', 'Belum ada permintaan delegasi.')
        ->assertMissing('[data-test="nav-doctor-delegations-badge"]')
        ->assertScript('document.activeElement.dataset.test', 'delegations-tab-permintaan')
        ->assertNoJavaScriptErrors();

    $delegation = MedicalEditDelegation::query()->sole();
    expect($request->refresh()->status)->toBe(DelegationRequestStatus::Approved)
        ->and($delegation->allowed_fields)->toBe(['complaint', 'odontogram'])
        ->and($delegation->can_manage_visibility)->toBeTrue();
    $page->click('@delegations-tab-delegasi')
        ->assertSeeIn("@delegation-{$delegation->id}-status", 'Aktif')
        ->assertSeeIn("@delegation-{$delegation->id}-valid-until", '20 Nov 2036, 17.00 WITA');
});

it('domains/06-clinical-records/spec.md §4.8, D-172, D-174, D-333, design/04-components/05-overlays-feedback.md §1: Tolak → dialog bernama asisten, fokus awal Kembali, catatan wajib (galat + fokus) → toast, baris hilang (tab tetap dengan kalimat kosong), fokus ke tab Permintaan', function () {
    [$owner, $branch, $assistant] = delegationDoctor();
    $request = delegationRequestFor($owner, $branch, $assistant);

    $page = delegationPage(1440, 'permintaan');
    $page->click("@view-delegation-request-{$request->id}")
        ->assertScript(textColorIsDangerForeground('[data-test="reject-delegation-request-button"]'), true);
    $page->click('@reject-delegation-request-button')
        ->assertSeeIn('[data-test="reject-delegation-request-dialog"] h2', 'Tolak permintaan delegasi Sari Asisten?')
        ->assertSeeIn('[data-test="reject-delegation-request-dialog"]', 'Sari Asisten dapat membaca catatan ini di halaman Delegasi.')
        ->assertSeeIn('label[for="review_note"]', 'Catatan penolakan')
        ->assertScript('document.activeElement.dataset.test', 'cancel-reject-delegation-request-button')
        ->press('@confirm-reject-delegation-request-button')
        ->assertSeeIn('#review_note-error', 'Catatan penolakan wajib diisi.')
        ->assertScript('document.activeElement.id', 'review_note')
        ->fill('#review_note', 'Belum diperlukan untuk kunjungan ini.')
        ->press('@confirm-reject-delegation-request-button')
        ->assertSee('Permintaan delegasi edit untuk Sari Asisten berhasil ditolak.')
        ->assertMissing('[role="dialog"]')
        ->assertSeeIn('@delegation-request-empty', 'Belum ada permintaan delegasi.')
        ->assertScript('document.activeElement.dataset.test', 'delegations-tab-permintaan')
        ->assertNoJavaScriptErrors();

    expect($request->refresh()->status)->toBe(DelegationRequestStatus::Rejected)
        ->and($request->review_note)->toBe('Belum diperlukan untuk kunjungan ini.')
        ->and(MedicalEditDelegation::query()->count())->toBe(0);
});

it('D-114, design/06-accessibility.md §Fokus keyboard: keyboard — Enter membuka sheet permintaan, fokus terkurung, Tolak → dialog lalu Esc kembali ke sheet, Esc menutup sheet dan fokus kembali ke pemicu bercincin fokus', function () {
    [$owner, $branch, $assistant] = delegationDoctor();
    $request = delegationRequestFor($owner, $branch, $assistant);
    $trigger = "view-delegation-request-{$request->id}";

    $page = delegationPage(1440, 'permintaan');
    $page->script("() => document.querySelector('[data-test=\"{$trigger}\"]').focus()");
    $page->keys("@{$trigger}", ['Enter'])
        ->assertPresent(DELEGATION_REQUEST_SHEET)
        ->assertScript('document.querySelector(\'[data-test="delegation-request-sheet"]\').contains(document.activeElement)', true);

    for ($i = 0; $i < 6; $i++) {
        $page->keys(DELEGATION_REQUEST_SHEET, ['Tab']);
        $page->assertScript('document.querySelector(\'[data-test="delegation-request-sheet"]\').contains(document.activeElement)', true);
    }

    $page->script('() => document.querySelector(\'[data-test="reject-delegation-request-button"]\').focus()');
    $page->keys('@reject-delegation-request-button', ['Enter'])
        ->assertScript('document.activeElement.dataset.test', 'cancel-reject-delegation-request-button')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        // Escape yang ditekan saat dialog masih beranimasi tidak menutupnya (pola AppointmentApprovalFlowTest, D-111 b).
        ->assertScript('document.querySelector(\'[data-test="reject-delegation-request-dialog"]\').getAnimations().length === 0', true);
    $page->keys('[data-test="reject-delegation-request-dialog"]', ['Escape'])
        ->assertMissing('[data-test="reject-delegation-request-dialog"]')
        ->assertScript('document.activeElement.dataset.test', 'reject-delegation-request-button');
    $page->keys(DELEGATION_REQUEST_SHEET, ['Escape'])
        ->assertMissing(DELEGATION_REQUEST_SHEET)
        ->assertScript('document.activeElement.dataset.test', $trigger)
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    expect($request->refresh()->status)->toBe(DelegationRequestStatus::Pending);
});

it('NFR-01, design/03-layout-navigation.md §6, design/04-components/01-buttons-forms.md §1, design/04-components/05-overlays-feedback.md §2, K1: seksi Permintaan dan sheet detail tanpa scroll horizontal di 390/768/1440 dengan nama dan alasan panjang', function () {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create(['name' => 'Cabang Dengan Nama Yang Sangat Panjang Sekali Untuk Menguji Tata Letak']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    $assistant = User::factory()->assistantOf($owner->doctor, $branch)->withCurrentConsent()
        ->create(['name' => 'Nama Asisten Yang Sangat Panjang Sekali Untuk Menguji Tata Letak Baris Daftar']);
    test()->actingAs($owner);
    $request = delegationRequestFor($owner, $branch, $assistant, [
        'requested_fields' => ['complaint', 'findings', 'diagnosis', 'treatment', 'medication', 'summary', 'recommendation', 'odontogram'],
        'reason' => str_repeat('Alasan panjang untuk menguji pembungkusan teks di tabel dan sheet. ', 6),
    ]);
    $trigger = "[data-test=\"view-delegation-request-{$request->id}\"]";

    // D-333: Permintaan = tab kedua (`?tab=permintaan`); tanpa kunci hanya tab Delegasi yang terlihat.
    $page = visit('/staff/delegations?tab=permintaan');

    foreach ([390, 768, 1440] as $width) {
        // refresh() menutup sheet dari lebar sebelumnya; sheet dibuka ulang di tiap lebar.
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        expect($page->script(delegationHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script("() => Math.round(document.querySelector('{$trigger}').getBoundingClientRect().height)"))->toBeGreaterThanOrEqual($width < 768 ? 44 : 24, "lebar {$width}")
            ->and($page->script("() => { const b = document.querySelector('[data-test=\"delegation-request-{$request->id}\"]').getBoundingClientRect(); return b.left >= 0 && b.right <= window.innerWidth; }"))->toBeTrue("lebar {$width}");

        $page->click($trigger)->assertPresent(DELEGATION_REQUEST_SHEET)
            ->assertScript('(() => { const r = document.querySelector(\'[data-test="delegation-request-sheet"]\').getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth + 1; })()', true);
        expect($page->script(delegationHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => document.querySelector(\'[data-test="approve-delegation-request-button"]\').offsetHeight'))->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($page->script('() => document.querySelector(\'[data-test="reject-delegation-request-button"]\').offsetHeight'))->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}");
    }
});

/** Alasan permintaan delegasi di batas dua baris (tampilan dokter), per lebar layar. */
const DELEGATION_REQUEST_BOUNDARY_REASONS = [
    768 => 'Gigi geraham bawah',
    800 => 'geraham bawah kiri sudah',
    1024 => 'Gigi geraham bawah',
];

it('PK-64, design/04-components/03-tables-lists.md §Tampilkan selengkapnya, D-955: alasan permintaan delegasi (dokter) tidak menggoyang tombol buka di 768/800/1024', function () {
    [$owner, $branch, $assistant] = delegationDoctor();
    $request = delegationRequestFor($owner, $branch, $assistant, [
        'created_at' => '2036-11-10 03:00:00', 'reason' => DELEGATION_REQUEST_BOUNDARY_REASONS[768],
    ]);
    $open = "[data-test=\"view-delegation-request-{$request->id}\"]";

    $page = delegationPage(768, 'permintaan');

    foreach (DELEGATION_REQUEST_BOUNDARY_REASONS as $width => $text) {
        $request->update(['reason' => $text]);
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent("tr:has({$open}) button[aria-controls]");

        expect(expandableTextPositions($page, $open))->toHaveCount(1, "lebar {$width}: tombol buka permintaan bergoyang");
        expect(expandableTextLines($page, "tr:has({$open}) p.break-words"))->toBe([3, 2], "lebar {$width}: teks bukan di batas dua baris");
    }
});
