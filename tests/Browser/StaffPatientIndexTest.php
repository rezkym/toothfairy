<?php

use App\Enums\FamilyRelationship;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;

/**
 * AUTH-18, domains/04-booking/spec.md §4.8, domains/01-auth-account/ui.md §1 (Catatan); halaman `staff/patients/index` (domains/01-auth-account/ui.md §2) — kolom cari, tabel →
 * daftar dua baris, tabel langsung tampil dan berpaginasi (D-255, menggantikan "belum mencari" D-133 butir 3), tidak ditemukan; D-132 (cari seluruh klinik, identitas saja; baris tanpa
 * `can_view_detail` tidak bisa dibuka); teks dan pola D-133 butir 1–7. Kontrak HTTP (props, whitelist, batas 20, 422,
 * `can_view_detail`) sudah dibuktikan `tests/Feature/Patients/StaffPatientSearchTest.php`, komponen tabel di Vitest
 * `patient-table.test.tsx`: tidak diulang di sini (06-testing-pola-browser.md §Kapan Browser dipakai [D-111]).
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

// D-291: rentang "1–10 dari N" di baris bawah tabel; D-294: paginasi di nav "Halaman daftar pasien".
const PATIENT_INDEX_RANGE = '[data-test="patient-table-pagination"] [data-slot="pagination-range"]';
const PATIENT_INDEX_PAGINATION = 'nav[aria-label="Halaman daftar pasien"]';

function patientIndexPage(string $query = '', int $width = 1440): mixed
{
    return visit('/staff/patients'.$query)->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

it('AUTH-18, D-132 [D-133 butir 5–7], D-287, D-288: hasil cari seluruh klinik — baris praktik sendiri bisa dibuka, baris lain tanpa tautan', function () {
    [, $own, $foreign] = patientIndexFixture();

    $page = patientIndexPage()->type('#patient-search', 'Siti')
        ->assertQueryStringHas('q', 'Siti')
        ->assertSeeIn(PATIENT_INDEX_RANGE, '1–2 dari 2')
        ->assertValue('#patient-search', 'Siti');
    expect($page->script('() => new URL(location.href).searchParams.get("q")'))->toBe('Siti');

    // Isi sel (nama, No. RM, HP, akun, "Detail tidak tersedia", catatan) dibuktikan Vitest `patient-table.test.tsx` dan
    // `pages/staff/patients/index.test.tsx` [D-402]; di sini hanya alur: cari → kedua baris → hanya baris praktik sendiri bisa dibuka.
    $page->assertPresent("@patient-{$foreign->id}")
        ->assertMissing("@view-patient-{$foreign->id}")
        ->assertMissing("@patient-name-link-{$foreign->id}");

    $page->click("@view-patient-{$own->id}")->assertPathIs("/staff/patients/{$own->id}");
});

it('06-testing-pola-browser.md §Keyboard saja, design/06-accessibility.md §Fokus keyboard, D-114, D-287, D-304: alur keyboard saja — cari dengan Enter, Tab dari "Baris per halaman" lewat Reset dan kolom cari ke tombol urut, tautan nama, dan "Lihat"; Enter membuka detail', function () {
    [, $own] = patientIndexFixture();

    $page = patientIndexPage();

    $page->script("() => document.getElementById('patient-search').focus()");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->type('#patient-search', 'Siti')->keys('#patient-search', ['Enter'])
        ->assertQueryStringHas('q', 'Siti')
        ->assertSeeIn(PATIENT_INDEX_RANGE, '1–2 dari 2');

    // Urutan Tab mengikuti urutan tampilan (D-331, halaman tanpa filter): "Baris per halaman" (kiri) → "Reset" (tampil karena ada
    // kata cari; di kiri kolom cari) → kolom cari (kanan) → tombol urut "Pasien" → nama → "Lihat". Harapan letak lama
    // (kolom cari → Reset → …, dan "Baris per halaman" sesudah "Lihat") diubah atas izin user, D-331.
    $page->script("() => document.querySelector('[data-slot=\"data-table-per-page\"] [role=\"combobox\"]').focus()");
    $page->assertScript('document.querySelector(`label[for="${document.activeElement.id}"]`).textContent', 'Baris per halaman')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('[data-slot="data-table-per-page"] [role="combobox"]', ['Tab'])->assertScript('document.activeElement.dataset.test', 'patient-toolbar-reset')
        ->assertScript('document.activeElement.textContent.trim()', 'Reset')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@patient-toolbar-reset', ['Tab'])->assertScript('document.activeElement.id', 'patient-search')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    // D-265, D-271 (4): Data Table menambah satu perhentian Tab sebelum tautan nama (tombol urut "Pasien"); tanpa kotak pilih.
    $page->keys('#patient-search', ['Tab'])
        ->assertScript('document.activeElement.getAttribute("aria-label")', 'Urutkan Pasien')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('button[aria-label="Urutkan Pasien"]', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', "patient-name-link-{$own->id}")
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys("@patient-name-link-{$own->id}", ['Tab'])
        ->assertScript('document.activeElement.dataset.test', "view-patient-{$own->id}")
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->script("() => document.querySelector('[data-test=\"view-patient-{$own->id}\"]').focus()");
    $page->keys("@view-patient-{$own->id}", ['Enter'])->assertPathIs("/staff/patients/{$own->id}");
});

it('NFR-01, design/03-layout-navigation.md §6, design/04-components/04-data-table.md §Pemakaian dan fitur, D-287, D-297: tabel ≥768px, daftar dua baris <768px, tanpa scroll horizontal, kolom cari 44/40px, tombol baris 44/32px', function () {
    patientIndexFixture();

    $page = visit('/staff/patients?q=Siti');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent('@patient-table');

        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}")
            ->and($page->script("() => getComputedStyle(document.querySelector('[data-test=\"patient-table\"]')).display"))
            ->toBe($width < 768 ? 'block' : 'table', "lebar {$width}")
            // D-287: tombol "Cari" dihapus; tinggi kontrol diukur pada kolom cari.
            ->and($page->script("() => Math.round(document.querySelector('#patient-search').getBoundingClientRect().height)"))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($page->script("() => Math.round(document.querySelector('[data-test^=\"view-patient-\"]').getBoundingClientRect().height)"))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 32, "lebar {$width}");
    }
});

it('D-255, D-286, D-291, D-294, design/04-components/04-data-table.md §Paginasi: lebih dari 10 hasil berpaginasi — rentang di baris bawah, "Ke halaman berikutnya" membawa kata kunci, tanpa scroll horizontal di 390/768/1440', function () {
    patientIndexFixture();
    foreach (range(1, 22) as $number) {
        Patient::factory()->create(['name' => 'Daftar Panjang '.str_pad((string) $number, 2, '0', STR_PAD_LEFT)]);
    }

    $page = visit('/staff/patients?q=Daftar+Panjang');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertSeeIn(PATIENT_INDEX_RANGE, '1–10 dari 22')
            ->assertPresent(PATIENT_INDEX_PAGINATION);

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
    }

    $page->click(PATIENT_INDEX_PAGINATION.' button[aria-label="Ke halaman berikutnya"]')
        ->assertSeeIn(PATIENT_INDEX_RANGE, '11–20 dari 22')
        ->assertSeeIn(PATIENT_INDEX_PAGINATION, 'Halaman 2 dari 3')
        ->assertValue('#patient-search', 'Daftar Panjang');
    expect($page->script('() => new URL(location.href).searchParams.get("page")'))->toBe('2')
        ->and($page->script('() => new URL(location.href).searchParams.get("q")'))->toBe('Daftar Panjang');
});
