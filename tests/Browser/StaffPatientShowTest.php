<?php

use App\Enums\FamilyRelationship;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * AUTH-18, PRD §5.2, PRD §11.2 (Catatan & lampiran), D-28; halaman `staff/patients/show` (design/06 §4) — header objek
 * pasien, tab Ringkasan (kartu info, kosong "—"), menu "Lainnya" → "Ubah identitas" (sheet, galat di bawah field, toast),
 * tombol utama "Daftarkan ke sesi"; design/03 §5/§7, design/04 §3/§8.2; teks dan pola D-133 butir 8–13. Kontrak HTTP
 * (props, 404 di luar aturan D-132, validasi D-70, audit before/after) sudah dibuktikan
 * `tests/Feature/Patients/StaffPatientShowTest.php` dan `StaffPatientIdentityUpdateTest.php`, kartu per elemen di Vitest
 * `patient-info-cards.test.tsx`: tidak diulang di sini (08 §3 [D-111]). Tidak ada tab Odontogram [D-36].
 */

/** Dokter di Cabang Utama; "Siti Aminah" (lahir 1990-01-02, akun Budi) pasien praktiknya. */
function patientShowFixture(): array
{
    $staff = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Rina Wijaya']);
    $branch = Branch::factory()->create(['name' => 'Cabang Utama']);
    DoctorBranch::factory()->create(['doctor_id' => $staff->doctor->id, 'branch_id' => $branch->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $staff->doctor->id, 'branch_id' => $branch->id]);
    $owner = User::factory()->create(['name' => 'Budi Pemilik Akun', 'phone' => '6281399990000']);
    $patient = Patient::factory()->create([
        'name' => 'Siti Aminah', 'phone' => '6281234567890', 'medical_record_number' => 'RM-2036-00001', 'nik' => '1234567890123456',
        'birth_date' => '1990-01-02', 'gender' => 'female', 'address' => 'Jalan Fiktif 1',
        'account_user_id' => $owner->id, 'relationship_to_account' => FamilyRelationship::Child,
    ]);
    Appointment::factory()->create(['patient_id' => $patient->id, 'appointment_session_id' => $session->id]);
    test()->actingAs($staff);

    return [$staff, $patient, $owner];
}

function patientShowPage(Patient $patient, int $width = 1440): mixed
{
    return visit("/staff/patients/{$patient->id}")->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

it('design/06 §4, design/03 §5/§7, design/04 §3 [D-133 butir 8–11]: header objek pasien, tab hanya Ringkasan, kartu identitas, tombol utama "Daftarkan ke sesi"', function () {
    [, $patient] = patientShowFixture();
    $age = CarbonImmutable::parse('1990-01-02', 'Asia/Jakarta')->age;

    $page = patientShowPage($patient)
        ->assertTitleContains('Siti Aminah')
        ->assertScript("document.querySelector('main h1').textContent", 'Siti Aminah')
        ->assertSeeIn('nav[aria-label="breadcrumb"] a[href="/staff/patients"]', 'Pasien')
        ->assertSeeIn('nav[aria-label="breadcrumb"] [aria-current="page"]', 'Siti Aminah')
        ->assertSeeIn('@patient-rm-badge', 'RM-2036-00001')
        ->assertSeeIn('@patient-meta', "{$age} th · Perempuan · Akun Budi Pemilik Akun")
        // Tab ber-URL: hanya "Ringkasan" yang ada (Kunjungan/Lampiran/Kontrol menyusul di tiketnya; tanpa Odontogram [D-36]).
        ->assertSeeIn('[data-test="patient-tabs"] a[aria-current="page"]', 'Ringkasan')
        ->assertDontSeeIn('@patient-tabs', 'Odontogram')
        ->assertDontSeeIn('@patient-tabs', 'Kunjungan')
        ->assertSeeIn('@patient-info-heading', 'Identitas')
        ->assertSeeIn('@patient-info-phone', 'Nomor HP')
        ->assertSeeIn('@patient-info-phone', '0812 3456 7890')
        ->assertSeeIn('@patient-info-nik', '1234567890123456')
        ->assertSeeIn('@patient-info-birth_date', '2 Jan 1990')
        ->assertSeeIn('@patient-info-gender', 'Perempuan')
        ->assertSeeIn('@patient-info-address', 'Jalan Fiktif 1')
        ->assertSeeIn('@patient-info-account', 'Budi Pemilik Akun (Anak) · 0813 9999 0000')
        ->assertSeeIn('@register-session-button', 'Daftarkan ke sesi')
        ->assertAttribute('@register-session-button', 'href', "/staff/walk-in/create?patient_id={$patient->id}")
        ->assertAttribute('@patient-menu', 'aria-label', 'Lainnya');

    $page->click('@register-session-button')->assertPathIs('/staff/walk-in/create')
        ->assertScript('new URL(location.href).searchParams.get("patient_id")', (string) $patient->id);
});

it('design/06 §4, design/04 §7.1 [D-133 butir 8/10]: identitas opsional kosong tampil "—", pasien tanpa akun "Tanpa akun", meta tanpa bagian kosong', function () {
    [$staff] = patientShowFixture();
    $offline = Patient::factory()->create([
        'name' => 'Pasien Offline', 'phone' => null, 'nik' => null, 'birth_date' => null, 'gender' => null, 'address' => null,
        'account_user_id' => null, 'relationship_to_account' => null, 'created_by_user_id' => $staff->id,
    ]);

    patientShowPage($offline)
        ->assertSeeIn('@patient-meta', 'Tanpa akun')
        ->assertDontSeeIn('@patient-meta', ' th')
        ->assertSeeIn('@patient-info-phone', '—')
        ->assertSeeIn('@patient-info-nik', '—')
        ->assertSeeIn('@patient-info-birth_date', '—')
        ->assertSeeIn('@patient-info-gender', '—')
        ->assertSeeIn('@patient-info-address', '—')
        ->assertSeeIn('@patient-info-account', 'Tanpa akun');
});

it('AUTH-18, design/04 §2.1/§8.2, D-71 [D-133 butir 11–12]: menu "Lainnya" → sheet "Ubah identitas" berisi nilai saat ini; galat di bawah field; simpan → toast, kartu diperbarui, fokus kembali ke "Lainnya"', function () {
    [, $patient] = patientShowFixture();

    $page = patientShowPage($patient)
        ->click('@patient-menu')
        ->assertSeeIn('[role="menu"]', 'Ubah identitas')
        ->click('Ubah identitas')
        ->assertSeeIn('[role="dialog"]', 'Ubah identitas Siti Aminah')
        ->assertSeeIn('[role="dialog"]', 'No. RM RM-2036-00001')
        ->assertMissing('#name')
        ->assertSeeIn('label[for="nik"]', 'NIK (opsional)')
        ->assertSeeIn('label[for="birth_date"]', 'Tanggal lahir (opsional)')
        ->assertSeeIn('label[for="gender"]', 'Jenis kelamin (opsional)')
        ->assertSeeIn('label[for="address"]', 'Alamat (opsional)')
        ->assertValue('#nik', '1234567890123456')
        ->assertValue('#birth_date', '1990-01-02')
        ->assertValue('#address', 'Jalan Fiktif 1')
        ->assertSeeIn('@save-identity-button', 'Simpan')
        ->assertSeeIn('@cancel-identity-button', 'Kembali');

    // Galat 422 (D-70): di bawah field, aria-describedby, fokus ke field galat; sheet tetap terbuka, tanpa toast.
    $page->fill('#nik', '123')->press('@save-identity-button')
        ->assertSeeIn('#nik-error', 'NIK harus terdiri dari 16 digit.')
        ->assertAttribute('#nik', 'aria-invalid', 'true')
        ->assertAttribute('#nik', 'aria-describedby', 'nik-error')
        ->assertScript('document.activeElement.id', 'nik')
        ->assertPresent('[role="dialog"]')
        ->assertDontSee('berhasil diperbarui');

    $page->fill('#nik', '0012345678901234')->fill('#address', 'Jalan Baru 2')->press('@save-identity-button')
        ->assertSee('Identitas Siti Aminah berhasil diperbarui.')
        ->assertMissing('[role="dialog"]')
        ->assertSeeIn('@patient-info-nik', '0012345678901234')
        ->assertSeeIn('@patient-info-address', 'Jalan Baru 2')
        ->assertScript('document.activeElement.dataset.test', 'patient-menu')
        ->assertNoJavaScriptErrors();

    expect($patient->refresh())->nik->toBe('0012345678901234')->address->toBe('Jalan Baru 2');
});

it('08-testing §5A, design/04 §8.2, design/07 §5, D-114: alur keyboard saja — menu "Lainnya" (kiri), sheet, Esc mengembalikan fokus, Tab ke "Daftarkan ke sesi" (urutan fokus = urutan visual)', function () {
    [, $patient] = patientShowFixture();

    $page = patientShowPage($patient);

    $page->script("() => document.querySelector('[data-test=\"patient-menu\"]').focus()");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@patient-menu', ['Enter'])->assertSeeIn('[role="menu"]', 'Ubah identitas');
    $page->keys('[role="menu"]', ['Enter'])
        ->assertSeeIn('[role="dialog"]', 'Ubah identitas Siti Aminah');
    $page->keys('[role="dialog"]', ['Escape'])
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', 'patient-menu')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@patient-menu', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'register-session-button')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('NFR-01, design/03 §5/§6, design/04 §3: header, kartu 2 kolom ≥768px / 1 kolom <768px, tombol utama penuh lebar di ponsel, tanpa scroll horizontal', function () {
    [, $patient] = patientShowFixture();

    $page = visit("/staff/patients/{$patient->id}");

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent('@patient-info-nik');

        $left = fn (string $key) => $page->script("() => Math.round(document.querySelector('[data-test=\"patient-info-{$key}\"]').getBoundingClientRect().left)");
        $widthOf = fn (string $selector) => $page->script("() => Math.round(document.querySelector('{$selector}').getBoundingClientRect().width)");

        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}")
            ->and($page->script("() => Math.round(document.querySelector('[data-test=\"register-session-button\"]').getBoundingClientRect().height)"))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}");

        // Kartu "Nomor HP" dan "NIK" sebaris (2 kolom) di ≥768px, bertumpuk (kiri sama) di ponsel.
        if ($width >= 768) {
            expect($left('nik'))->toBeGreaterThan($left('phone'), "lebar {$width}");
        } else {
            expect($left('nik'))->toBe($left('phone'), "lebar {$width}");
            // design/03 §5 butir 5: tombol utama melebar penuh di ponsel.
            expect($widthOf('[data-test="register-session-button"]'))->toBeGreaterThan($width - 120, "lebar {$width}");
        }

        $page->click('@patient-menu')->click('Ubah identitas')->assertPresent('[role="dialog"]');
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
        $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');
    }
});
