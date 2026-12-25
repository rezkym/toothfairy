<?php

use App\Enums\DelegationRequestStatus;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalEditDelegationRequest;
use App\Models\User;

require_once __DIR__.'/ExpandableTextHelpers.php';

require_once __DIR__.'/DateFieldHelpers.php';

/**
 * ACCESS-10, domains/06-clinical-records/ui.md §1 Delegasi, D-32; halaman `staff/delegations/index` untuk asisten (MT-T6.3a-02 bagian B): domains/06-clinical-records/ui.md §2.6
 * (tabel delegasi miliknya + daftar permintaannya — status, catatan penolakan; "Minta izin edit" → form di sheet: dokter + cabang
 * dari assignment aktif, field checklist tanpa Catatan internal, berlaku sampai wajib [D-38], centang "Boleh mengatur apa yang
 * dilihat pasien", alasan wajib), design/03-layout-navigation-sidebar.md §2.1 (item Delegasi juga untuk asisten), design/04-components/02-cards-alerts-badges.md §8.2, design/04-components/05-overlays-feedback.md §2, design/05-ux-writing.md §15.1, design/06-accessibility.md §Fokus keyboard, design/06-accessibility.md §Tabel, kontrol, dan pemilih tanggal,
 * kontrak D-172/D-173 (domains/06-clinical-records/backend.md §1 dan §5), teks dan bentuk D-174. Props/otorisasi sudah di Feature (`DelegationIndexTest`,
 * `MedicalEditDelegationRequestTest`); di sini hanya alur ujung-ke-ujung, tampilan dan keyboard (D-111).
 */
const ASSISTANT_DELEGATION_NAV = '[data-sidebar="sidebar"] [data-test="nav-doctor-delegations"]';
const REQUEST_SHEET = '[role="dialog"]';

/** @return array{0: User, 1: Branch, 2: User} dokter "drg. Rina" (Cabang Makassar, WITA), cabang, asisten aktif yang login */
function assistantDelegationSetup(bool $activeBranch = true): array
{
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $owner->doctor->update(['display_name' => 'drg. Rina']);
    $branch = Branch::factory()->create(['name' => 'Cabang Makassar', 'timezone' => 'Asia/Makassar']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'is_active' => $activeBranch]);
    $assistant = User::factory()->assistantOf($owner->doctor, $branch)->withCurrentConsent()->create(['name' => 'Sari Asisten']);
    test()->actingAs($assistant);

    return [$owner, $branch, $assistant];
}

function assistantDelegationPage(int $width = 1440, string $query = ''): mixed
{
    return visit('/staff/delegations'.$query)->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

it('ACCESS-10, domains/06-clinical-records/ui.md §2.6, D-174: h1, judul, tombol utama Minta izin edit, dua tab Delegasi lalu Permintaan dengan teks kosong per tab; tanpa tombol Beri delegasi', function () {
    assistantDelegationSetup();

    $page = assistantDelegationPage()
        ->assertTitleContains('Delegasi')
        ->assertScript('document.querySelector("main h1").textContent', 'Delegasi')
        ->assertSeeIn('@request-delegation-button', 'Minta izin edit')
        ->assertSeeIn('@delegations-tab-delegasi', 'Delegasi')
        ->assertSeeIn('@delegations-tab-permintaan', 'Permintaan')
        ->assertSeeIn('@delegation-empty', 'Belum ada delegasi. Minta izin edit bila Anda perlu mengubah catatan medis tertentu.')
        ->assertMissing('@grant-delegation-button')
        ->assertMissing('@no-doctor-option-hint')
        ->assertMissing('@delegations-tab-delegasi-pill')
        ->assertMissing('@delegations-tab-permintaan-pill');
    $page->click('@delegations-tab-permintaan')
        ->assertSeeIn('@my-delegation-request-empty', 'Belum ada permintaan delegasi.');
    expect($page->script('() => { const d = document.querySelector(\'[data-test="delegations-tab-delegasi"]\'); const r = document.querySelector(\'[data-test="delegations-tab-permintaan"]\'); return Boolean(d.compareDocumentPosition(r) & Node.DOCUMENT_POSITION_FOLLOWING); }'))->toBeTrue();
});

it('design/03-layout-navigation-sidebar.md §2.1, D-174: item Delegasi tampil untuk asisten di grup Dokter tanpa Asisten dan tanpa badge, aktif di halamannya', function () {
    [$owner, $branch, $assistant] = assistantDelegationSetup();
    MedicalEditDelegationRequest::factory()->create([
        'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'assistant_user_id' => $assistant->id,
    ]);

    assistantDelegationPage()
        ->assertSeeIn(ASSISTANT_DELEGATION_NAV, 'Delegasi')
        ->assertAttribute(ASSISTANT_DELEGATION_NAV, 'href', '/staff/delegations')
        ->assertMissing('[data-test="nav-doctor-assistants"]')
        ->assertMissing('[data-test="nav-doctor-delegations-badge"]')
        ->assertAttribute('[data-sidebar="sidebar"] [data-sidebar="menu-button"][data-active="true"]', 'data-test', 'nav-doctor-delegations');
});

it('D-173, D-174: tanpa pasangan dokter–cabang aktif tombol Minta izin edit nonaktif dengan alasan', function () {
    assistantDelegationSetup(activeBranch: false);

    assistantDelegationPage()
        ->assertAttribute('@request-delegation-button', 'disabled', '')
        ->assertSeeIn('@no-doctor-option-hint', 'Belum ada penugasan aktif dengan dokter.');
});

it('ACCESS-10, D-36, D-38, D-172, D-174: Minta izin edit — sheet berisi dokter dan cabang terpilih, 8 field tanpa Catatan internal, izin tampilan, berlaku sampai, alasan; ajukan → toast, baris Menunggu, sheet tertutup, fokus kembali', function () {
    [$owner, $branch, $assistant] = assistantDelegationSetup();
    // D-502: dalam batas 30 hari; jam setempat cabang (WITA) 17.00.
    $validUntil = now('Asia/Makassar')->addDays(10)->setTime(17, 0);

    $page = assistantDelegationPage();
    $page->click('@request-delegation-button')
        ->assertSeeIn(REQUEST_SHEET, 'Minta izin edit')
        ->assertSeeIn('label[for="doctor_option"]', 'Dokter dan cabang')
        ->assertSeeIn('#doctor_option', 'drg. Rina · Cabang Makassar')
        ->assertSeeIn(REQUEST_SHEET.' fieldset legend', 'Field yang ingin diubah')
        ->assertCount(REQUEST_SHEET.' fieldset [role="checkbox"]', 8)
        ->assertDontSeeIn(REQUEST_SHEET, 'Catatan internal')
        ->assertSeeIn('label[for="can_manage_visibility"]', 'Boleh mengatur apa yang dilihat pasien')
        ->assertScript('document.getElementById("requested_valid_until").tagName', 'BUTTON')
        ->assertSeeIn('#requested_valid_until', 'Pilih tanggal')
        ->assertAttribute('#requested_valid_until-time', 'inputmode', 'numeric')
        ->assertValue('#requested_valid_until-time', '')
        ->assertMissing('input[type="datetime-local"]')
        ->assertSeeIn('#requested_valid_until-help', 'Waktu setempat cabang (WITA).')
        ->assertSeeIn('label[for="reason"]', 'Alasan')
        ->assertSeeIn('@save-delegation-request-button', 'Ajukan permintaan')
        ->assertSeeIn('@cancel-delegation-request-button', 'Kembali')
        ->click('@field-option-diagnosis');
    pickDate($page, '#requested_valid_until', $validUntil->format('Y-m-d'));
    $page->fill('#requested_valid_until-time', $validUntil->format('H:i'))
        ->assertValue('#requested_valid_until-time', $validUntil->format('H.i'))
        ->fill('#reason', 'Membantu melengkapi diagnosis.')
        ->press('@save-delegation-request-button')
        ->assertSee('Permintaan delegasi edit berhasil diajukan.')
        ->assertMissing(REQUEST_SHEET)
        ->assertScript('document.activeElement.dataset.test', 'request-delegation-button')
        ->assertNoJavaScriptErrors();

    $request = MedicalEditDelegationRequest::query()->sole();
    expect($request->assistant_user_id)->toBe($assistant->id)
        ->and($request->doctor_id)->toBe($owner->doctor->id)
        ->and($request->branch_id)->toBe($branch->id)
        ->and($request->requested_fields)->toBe(['diagnosis'])
        ->and($request->can_manage_visibility)->toBeFalse()
        ->and($request->reason)->toBe('Membantu melengkapi diagnosis.')
        ->and($request->requested_valid_until->equalTo($validUntil))->toBeTrue();
    $page->assertSeeIn('@delegations-tab-permintaan-pill', '1')
        ->click('@delegations-tab-permintaan')
        ->assertSeeIn("@my-delegation-request-{$request->id}-status", 'Menunggu')
        ->assertSeeIn("@my-delegation-request-{$request->id}-fields", 'Diagnosis');
});

it('D-36, D-38, D-172, design/04-components/01-buttons-forms.md §5: galat 422 (field kosong tanpa izin tampilan, tanggal lampau, alasan kosong) di bawah field, fokus ke galat pertama, sheet tetap terbuka', function () {
    assistantDelegationSetup();

    $page = assistantDelegationPage();
    $page->click('@request-delegation-button')->assertPresent(REQUEST_SHEET);
    pickDate($page, '#requested_valid_until', '2020-01-01');
    $page->fill('#requested_valid_until-time', '08:00')
        ->press('@save-delegation-request-button')
        ->assertSeeIn('#requested_fields-error', 'Pilih minimal satu field, atau izinkan mengatur apa yang dilihat pasien.')
        ->assertSeeIn('#requested_valid_until-error', 'Berlaku sampai harus di masa depan.')
        ->assertSeeIn('#reason-error', 'Alasan wajib diisi.')
        ->assertAttribute('#reason', 'aria-invalid', 'true')
        ->assertPresent(REQUEST_SHEET)
        ->assertScript('document.activeElement.id', 'requested_fields')
        ->assertNoJavaScriptErrors();

    expect(MedicalEditDelegationRequest::query()->count())->toBe(0);
});

it('D-114, design/06-accessibility.md §Fokus keyboard: alur keyboard — Enter membuka sheet, fokus terkurung, Esc menutup dan fokus kembali ke pemicu bercincin fokus', function () {
    assistantDelegationSetup();

    $page = assistantDelegationPage();
    $page->script('() => document.querySelector(\'[data-test="request-delegation-button"]\').focus()');
    $page->keys('@request-delegation-button', ['Enter'])
        ->assertPresent(REQUEST_SHEET)
        ->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true);

    for ($i = 0; $i < 16; $i++) {
        $page->keys(REQUEST_SHEET, ['Tab']);
        $page->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true);
    }

    $page->keys(REQUEST_SHEET, ['Escape'])
        ->assertMissing(REQUEST_SHEET)
        ->assertScript('document.activeElement.dataset.test', 'request-delegation-button')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('NFR-01, design/03-layout-navigation.md §6, design/04-components/01-buttons-forms.md §1, design/04-components/05-overlays-feedback.md §2, K1: tanpa scroll horizontal di 390/768/1440 dengan nama panjang, termasuk sheet terbuka; target sentuh ponsel', function () {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $owner->doctor->update(['display_name' => 'drg. Nama Dokter Yang Sangat Panjang Sekali Untuk Menguji Tata Letak']);
    $branch = Branch::factory()->create(['name' => 'Cabang Dengan Nama Yang Sangat Panjang Sekali Untuk Menguji Tata Letak']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    $assistant = User::factory()->assistantOf($owner->doctor, $branch)->withCurrentConsent()->create();
    test()->actingAs($assistant);
    MedicalEditDelegation::factory()->create([
        'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'assistant_user_id' => $assistant->id,
        'allowed_fields' => ['complaint', 'findings', 'diagnosis', 'treatment', 'medication', 'summary', 'recommendation', 'odontogram'],
        'can_manage_visibility' => true,
    ]);
    MedicalEditDelegationRequest::factory()->create([
        'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'assistant_user_id' => $assistant->id,
        'status' => DelegationRequestStatus::Rejected, 'review_note' => str_repeat('Catatan penolakan yang panjang sekali. ', 8),
    ]);

    $page = visit('/staff/delegations');

    foreach ([390, 768, 1440] as $width) {
        // refresh() menutup sheet dari lebar sebelumnya; sheet dibuka ulang di tiap lebar.
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="request-delegation-button"]\').getBoundingClientRect().height)'))->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}");

        $page->click('@request-delegation-button')->assertPresent(REQUEST_SHEET)
            ->assertScript('(() => { const r = document.querySelector(\'[role="dialog"]\').getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth + 1; })()', true);
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}")
            ->and($page->script('() => document.querySelector(\'[data-test="save-delegation-request-button"]\').offsetHeight'))->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="field-option-complaint"]\').closest("div").getBoundingClientRect().height)'))->toBeGreaterThanOrEqual(44, "lebar {$width}");
    }

    // D-333: tab Permintaan (catatan penolakan panjang) juga tanpa scroll horizontal.
    $page = visit('/staff/delegations?tab=permintaan');
    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width} (Permintaan)");
    }
});

/** Catatan penolakan di batas dua baris kolom Dokter (tampilan asisten), per lebar layar. */
const MY_DELEGATION_REQUEST_BOUNDARY_NOTES = [
    768 => 'Gigi geraham bawah kiri sudah ditambal',
    800 => 'Gigi geraham bawah kiri sudah ditambal dengan bahan',
    1024 => 'Gigi geraham bawah kiri sudah ditambal',
];

it('PK-64, design/04-components/03-tables-lists.md §Tampilkan selengkapnya, D-955: catatan penolakan di kolom Dokter permintaan delegasi (asisten) tidak bergoyang di 768/800/1024', function () {
    [$owner, $branch, $assistant] = assistantDelegationSetup();
    $request = MedicalEditDelegationRequest::factory()->create([
        'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'assistant_user_id' => $assistant->id,
        'requested_fields' => ['complaint', 'odontogram'], 'requested_valid_until' => '2036-11-20 09:00:00',
        'created_at' => '2036-11-10 03:00:00', 'status' => DelegationRequestStatus::Rejected,
        'review_note' => MY_DELEGATION_REQUEST_BOUNDARY_NOTES[768],
    ]);
    $cell = "td:has([data-test=\"my-delegation-request-{$request->id}-review-note\"])";

    $page = assistantDelegationPage(768, '?tab=permintaan');

    foreach (MY_DELEGATION_REQUEST_BOUNDARY_NOTES as $width => $text) {
        $request->update(['review_note' => $text]);
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent("{$cell} button[aria-controls]");

        expect(expandableTextPositions($page, $cell))->toHaveCount(1, "lebar {$width}: kolom Dokter bergoyang");
        expect(expandableTextLines($page, "[data-test=\"my-delegation-request-{$request->id}-review-note\"] p.break-words"))->toBe([3, 2], "lebar {$width}: teks bukan di batas dua baris");
    }
});
