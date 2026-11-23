<?php

use App\Enums\FamilyRelationship;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;

/**
 * AUTH-18, PRD §5.2 butir 2, PRD §11.2 (Catatan); halaman `staff/patients/index` (design/06 §4) — kolom cari, tabel →
 * daftar dua baris, tabel langsung tampil dan berpaginasi (D-255, menggantikan "belum mencari" D-133 butir 3), tidak ditemukan; D-132 (cari seluruh klinik, identitas saja; baris tanpa
 * `can_view_detail` tidak bisa dibuka); teks dan pola D-133 butir 1–7. Kontrak HTTP (props, whitelist, batas 20, 422,
 * `can_view_detail`) sudah dibuktikan `tests/Feature/Patients/StaffPatientSearchTest.php`, komponen tabel di Vitest
 * `patient-table.test.tsx`: tidak diulang di sini (08 §3 [D-111]).
 */

/** Dokter di Cabang Utama; "Siti Aminah" pasien praktiknya (akun Budi), "Siti Rahma" pasien praktik lain (tanpa detail). */
function patientIndexFixture(): array
{
    $staff = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Rina Wijaya']);
    $branch = Branch::factory()->create(['name' => 'Cabang Utama']);
    $practice = DoctorBranch::factory()->create(['doctor_id' => $staff->doctor->id, 'branch_id' => $branch->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $staff->doctor->id, 'branch_id' => $branch->id]);
    $owner = User::factory()->create(['name' => 'Budi Pemilik Akun', 'phone' => '6281399990000']);
    $own = Patient::factory()->create([
        'name' => 'Siti Aminah', 'phone' => '6281234567890', 'medical_record_number' => 'RM-2036-00001',
        'account_user_id' => $owner->id, 'relationship_to_account' => FamilyRelationship::Child,
    ]);
    Appointment::factory()->create(['patient_id' => $own->id, 'appointment_session_id' => $session->id]);
    $foreign = Patient::factory()->create(['name' => 'Siti Rahma', 'phone' => null, 'medical_record_number' => 'RM-2036-00002']);
    Appointment::factory()->create(['patient_id' => $foreign->id, 'appointment_session_id' => AppointmentSession::factory()->create()->id]);
    test()->actingAs($staff);

    return [$staff, $own, $foreign];
}

/** Asisten dokter fixture (D-266: tombol dan tautan walk-in hanya untuk yang boleh mendaftarkan walk-in, bukan dokter). */
function patientIndexAssistantOf(User $doctorUser): User
{
    return User::factory()->assistantOf($doctorUser->doctor, $doctorUser->doctor->branches()->sole())->withCurrentConsent()->create();
}

function patientIndexPage(string $query = '', int $width = 1440): mixed
{
    return visit('/staff/patients'.$query)->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

it('design/06 §4, AUTH-18 [D-133 butir 1, 2, 4], D-255: h1 "Pasien", kolom cari, tabel langsung tampil tanpa kata kunci, tidak ditemukan + link "Daftarkan walk-in", galat <2 huruf di bawah kolom', function () {
    [$doctorUser] = patientIndexFixture();
    test()->actingAs(patientIndexAssistantOf($doctorUser));

    $page = patientIndexPage()
        ->assertTitleContains('Pasien')
        ->assertScript("document.querySelector('main h1').textContent", 'Pasien')
        ->assertSeeIn('label[for="patient-search"]', 'Cari pasien')
        ->assertAttribute('#patient-search', 'placeholder', 'Nama, nomor HP, No. RM, atau NIK')
        ->assertSeeIn('@patient-walk-in-button', 'Daftar walk-in')
        ->assertPresent('@patient-table')
        ->assertSeeIn('@patient-count', '2 pasien')
        ->assertMissing('@patient-prompt');

    // Satu huruf: server menolak (errors.q), pesan di bawah kolom dengan aria-describedby, fokus kembali ke kolom.
    $page->type('#patient-search', 'S')->click('form[role=search] button[type=submit]')
        ->assertSeeIn('#patient-search-error', 'Ketik minimal 2 huruf.')
        ->assertAttribute('#patient-search', 'aria-invalid', 'true')
        ->assertAttribute('#patient-search', 'aria-describedby', 'patient-search-error')
        ->assertScript('document.activeElement.id', 'patient-search');

    $page->fill('#patient-search', 'Zulkarnain')->click('form[role=search] button[type=submit]')
        ->assertSeeIn('@patient-empty', 'Pasien tidak ditemukan. Periksa ejaan atau Daftarkan walk-in')
        ->assertAttribute('@patient-empty-walk-in-link', 'href', '/staff/walk-in/create')
        ->assertNoJavaScriptErrors();
});

it('D-266: dokter tidak melihat tombol "Daftar walk-in" maupun tautan "Daftarkan walk-in" di halaman Pasien', function () {
    patientIndexFixture();

    patientIndexPage()->assertPresent('@patient-table')->assertMissing('@patient-walk-in-button')
        ->fill('#patient-search', 'Zulkarnain')->click('form[role=search] button[type=submit]')
        ->assertSeeIn('@patient-empty', 'Pasien tidak ditemukan. Periksa ejaan kata kunci.')
        ->assertMissing('@patient-empty-walk-in-link')
        ->assertNoJavaScriptErrors();
});

it('AUTH-18, D-132 [D-133 butir 5–7]: hasil cari seluruh klinik — baris praktik sendiri bisa dibuka, baris lain tanpa tautan', function () {
    [, $own, $foreign] = patientIndexFixture();

    $page = patientIndexPage()->type('#patient-search', 'Siti')->click('form[role=search] button[type=submit]')
        ->assertSeeIn('@patient-count', '2 pasien')
        ->assertValue('#patient-search', 'Siti');
    expect($page->script('() => new URL(location.href).searchParams.get("q")'))->toBe('Siti');

    // Pasien praktik sendiri: nama + No. RM, HP berkelompok (design/07 §3), akun + hubungan + HP akun, tombol "Lihat".
    $page->assertSeeIn("@patient-{$own->id}", 'Siti Aminah')
        ->assertSeeIn("@patient-{$own->id}", 'RM-2036-00001')
        ->assertSeeIn("@patient-{$own->id}", '0812 3456 7890')
        ->assertSeeIn("@patient-{$own->id}", 'Budi Pemilik Akun (Anak)')
        ->assertSeeIn("@patient-{$own->id}", '0813 9999 0000')
        ->assertSeeIn("@view-patient-{$own->id}", 'Lihat');

    // Pasien praktik lain: ikut ditemukan (cari global) tetapi tidak bisa dibuka; HP kosong "—", tanpa akun.
    $page->assertSeeIn("@patient-{$foreign->id}", 'Siti Rahma')
        ->assertSeeIn("@patient-{$foreign->id}", 'RM-2036-00002')
        ->assertSeeIn("@patient-{$foreign->id}", 'Tanpa akun')
        ->assertSeeIn("@patient-no-detail-{$foreign->id}", 'Detail tidak tersedia')
        ->assertMissing("@view-patient-{$foreign->id}")
        ->assertMissing("@patient-name-link-{$foreign->id}")
        ->assertSeeIn('@patient-no-detail-note', 'Detail hanya tersedia untuk pasien dari praktik Anda atau yang Anda daftarkan.')
        ->assertSee('Kunjungan terakhir');

    $page->click("@view-patient-{$own->id}")->assertPathIs("/staff/patients/{$own->id}");
});

it('08-testing §5A, design/07 §5, D-114: alur keyboard saja — cari dengan Enter, Tab ke tautan nama lalu "Lihat", Enter membuka detail', function () {
    [, $own] = patientIndexFixture();

    $page = patientIndexPage();

    $page->script("() => document.getElementById('patient-search').focus()");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->type('#patient-search', 'Siti')->keys('#patient-search', ['Enter'])
        ->assertSeeIn('@patient-count', '2 pasien');

    // Hasil memuat ulang halaman Inertia: fokus awal di kolom cari, lalu Tab: "Cari" → nama → "Lihat" (satu per satu).
    $page->script("() => document.getElementById('patient-search').focus()");
    $page->keys('#patient-search', ['Tab'])->assertScript('document.activeElement.textContent.trim()', 'Cari')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    // D-265 (D-267 b): Data Table menambah tiga perhentian Tab sebelum tautan nama, urut DOM: kotak "Pilih semua", tombol urut
    // "Pasien", dan kotak pilih baris pertama; tiap perhentian tetap punya cincin fokus. Perhentian sesudahnya tidak berubah.
    $page->keys('form[role=search] button[type=submit]', ['Tab'])
        ->assertScript('document.activeElement.getAttribute("aria-label")', 'Pilih semua baris di halaman ini')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('[aria-label="Pilih semua baris di halaman ini"]', ['Tab'])
        ->assertScript('document.activeElement.getAttribute("aria-label")', 'Urutkan Pasien')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('button[aria-label="Urutkan Pasien"]', ['Tab'])
        ->assertScript('document.activeElement.getAttribute("aria-label")', 'Pilih Siti Aminah')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('[aria-label="Pilih Siti Aminah"]', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', "patient-name-link-{$own->id}")
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys("@patient-name-link-{$own->id}", ['Tab'])
        ->assertScript('document.activeElement.dataset.test', "view-patient-{$own->id}")
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys("@view-patient-{$own->id}", ['Enter'])->assertPathIs("/staff/patients/{$own->id}");
});

it('NFR-01, design/03 §6, design/04 §7: tabel ≥768px, daftar dua baris <768px, tanpa scroll horizontal, kontrol 44/40px', function () {
    patientIndexFixture();

    $page = visit('/staff/patients?q=Siti');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent('@patient-table');

        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}")
            ->and($page->script("() => getComputedStyle(document.querySelector('[data-test=\"patient-table\"]')).display"))
            ->toBe($width < 768 ? 'block' : 'table', "lebar {$width}")
            ->and($page->script("() => Math.round(document.querySelector('form[role=search] button[type=submit]').getBoundingClientRect().height)"))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($page->script("() => Math.round(document.querySelector('[data-test^=\"view-patient-\"]').getBoundingClientRect().height)"))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 32, "lebar {$width}");
    }
});

it('D-255, design/04 §7.1: lebih dari 20 hasil berpaginasi — rentang, Berikutnya membawa kata kunci, tanpa scroll horizontal di 390/768/1440', function () {
    patientIndexFixture();
    foreach (range(1, 22) as $number) {
        Patient::factory()->create(['name' => 'Daftar Panjang '.str_pad((string) $number, 2, '0', STR_PAD_LEFT)]);
    }

    $page = visit('/staff/patients?q=Daftar+Panjang');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertSeeIn('@patient-count', '22 pasien')
            ->assertSeeIn('nav[aria-label="Halaman daftar pasien"]', '1–20 dari 22');

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
    }

    $page->click('nav[aria-label="Halaman daftar pasien"] a')
        ->assertSeeIn('nav[aria-label="Halaman daftar pasien"]', '21–22 dari 22')
        ->assertValue('#patient-search', 'Daftar Panjang');
    expect($page->script('() => new URL(location.href).searchParams.get("page")'))->toBe('2')
        ->and($page->script('() => new URL(location.href).searchParams.get("q")'))->toBe('Daftar Panjang');
});
