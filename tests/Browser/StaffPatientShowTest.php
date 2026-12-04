<?php

use App\Enums\FamilyRelationship;
use App\Enums\FollowUpStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\FollowUp;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Models\Role;

/**
 * AUTH-18, PRD §5.2, PRD §11.2 (Catatan & lampiran), D-28; halaman `staff/patients/show` (design/06 §4) — header objek
 * pasien, tab Ringkasan (kartu info, kosong "—"), menu "Lainnya" → "Ubah identitas" (sheet, galat di bawah field, toast),
 * tombol utama "Daftarkan ke sesi"; design/03 §5/§7, design/04 §3/§8.2; teks dan pola D-133 butir 8–13. Kontrak HTTP
 * (props, 404 di luar aturan D-132, validasi D-70, audit before/after) sudah dibuktikan
 * `tests/Feature/Patients/StaffPatientShowTest.php` dan `StaffPatientIdentityUpdateTest.php`, kartu per elemen di Vitest
 * `patient-info-list.test.tsx` (D-340; menggantikan `patient-info-cards.test.tsx`): tidak diulang di sini (08 §3 [D-111]). Tidak ada tab Odontogram [D-36].
 *
 * MT-T4.8-02 (AUTH-09, AUTH-19, AUTH-12, D-134, teks/pola D-135): item menu "Lainnya" "Pindahkan ke akun lain" dan
 * "Tautkan ke akun" (dialog: pencarian akun walk-in D-129, hubungan, alasan wajib / kotak centang identitas), tampil menurut
 * izin + status akun pasien, galat 422 per field, toast server, keyboard D-114, K1 390/768/1440. Kontrak HTTP (Action,
 * Policy, audit) sudah dibuktikan `tests/Feature/Patients/{MovePatientToAccount,LinkPatientToAccount}Test.php`; isi
 * dialog per elemen di Vitest `{move,link}-account-dialog.test.tsx`. OQ-12 terbuka: tidak ada saran akun dari kesamaan HP.
 *
 * AUTH19-B (AUTH-19, TC-52, D-145 + butir tambahan UI): dialog "Pindahkan ke akun lain" punya pilihan "Akun tujuan" —
 * "Akun yang sudah ada" (default) / "Buat akun baru" (Nama lengkap + Nomor HP pemilik akun baru, hubungan, alasan; POST
 * `staff.patients.move-new-account`), galat 422 per field (nama, HP bentrok, hubungan, alasan), sukses → toast + pesan wajib
 * akun sementara (`flash.temporaryAccountMessage`, alert warning di atas header + "Tutup"), keyboard D-114, K1 390/768/1440.
 * Kontrak HTTP sudah dibuktikan `tests/Feature/Patients/MovePatientToNewAccountTest.php`; isi dialog dan pesan per elemen di
 * Vitest `move-new-account.test.tsx` dan `temporary-account-notice.test.tsx`.
 *
 * MT-T6.7-03 bagian B (FILE-02, FILE-05, D-186, D-187): tab "Lampiran" ber-URL `?tab=files` — daftar lampiran pasien lintas
 * kunjungan dalam scope (hanya-baca: status, "Unduh", "Lihat kunjungan" → tab Lampiran kunjungan), kosong, tanpa izin →
 * alert, keyboard D-114, K1 390/768/1440. Props sudah dibuktikan `tests/Feature/MedicalFiles/StaffMedicalFilesPropsTest.php`;
 * baris per elemen di Vitest `medical-file-list.test.tsx`.
 */

/**
 * Dokter di Cabang Utama; "Siti Aminah" (lahir 1990-01-02, akun Budi) pasien praktiknya. `$asAssistant`: login sebagai asisten
 * dokter itu (D-266: tombol "Daftarkan ke sesi" hanya untuk yang boleh walk-in; dokter tidak).
 */
function patientShowFixture(bool $asAssistant = false): array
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
    test()->actingAs($asAssistant ? User::factory()->assistantOf($staff->doctor, $branch)->withCurrentConsent()->create(['name' => 'Rina Wijaya']) : $staff);

    return [$staff, $patient, $owner];
}

function patientShowPage(Patient $patient, int $width = 1440): mixed
{
    return visit("/staff/patients/{$patient->id}")->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

it('design/06 §4, design/03 §5/§7, design/04 §3 [D-133 butir 8–11; harapan tab diubah atas izin D-187 g, D-190 f dan D-192 g]: header objek pasien, tab Ringkasan aktif + Kunjungan + Lampiran + Kontrol, kartu identitas, tombol utama "Daftarkan ke sesi" [aktor dokter → asisten, D-266/D-267 a]', function () {
    [, $patient] = patientShowFixture(asAssistant: true);
    $age = CarbonImmutable::parse('1990-01-02', 'Asia/Jakarta')->age;

    $page = patientShowPage($patient)
        ->assertTitleContains('Siti Aminah')
        ->assertScript("document.querySelector('main h1').textContent", 'Siti Aminah')
        ->assertSeeIn('nav[aria-label="breadcrumb"] a[href="/staff/patients"]', 'Pasien')
        ->assertSeeIn('nav[aria-label="breadcrumb"] [aria-current="page"]', 'Siti Aminah')
        ->assertSeeIn('@patient-rm-badge', 'RM-2036-00001')
        ->assertSeeIn('@patient-meta', "{$age} th · Perempuan")
        // Tab ber-URL: "Ringkasan" aktif + "Kunjungan" (D-192 e) + "Lampiran" + "Kontrol" (D-187, D-190; tanpa Odontogram [D-36]).
        ->assertSeeIn('[data-test="patient-tabs"] a[aria-current="page"]', 'Ringkasan')
        ->assertScript('[...document.querySelectorAll(\'[data-test="patient-tabs"] a\')].map((a) => a.textContent).join("|")', 'Ringkasan|Kunjungan|Lampiran|Kontrol')
        ->assertDontSeeIn('@patient-tabs', 'Odontogram')
        ->assertSeeIn('[data-test="patient-info-identity"] h2', 'Identitas')
        ->assertSeeIn('[data-test="patient-info-contact"] h2', 'Kontak & akun')
        ->assertSeeIn('@patient-info-contact', 'Nomor HP')
        ->assertSeeIn('@patient-info-value-phone', '0812 3456 7890')
        ->assertSeeIn('@patient-info-value-nik', '1234567890123456')
        ->assertSeeIn('@patient-info-value-birth_date', '2 Jan 1990')
        ->assertSeeIn('@patient-info-value-gender', 'Perempuan')
        ->assertSeeIn('@patient-info-value-address', 'Jalan Fiktif 1')
        ->assertSeeIn('@patient-info-value-account', 'Budi Pemilik Akun (Anak) · 0813 9999 0000')
        ->assertSeeIn('@register-session-button', 'Daftarkan ke sesi')
        ->assertAttribute('@register-session-button', 'href', "/staff/walk-in/create?patient_id={$patient->id}")
        ->assertAttribute('@patient-menu', 'aria-label', 'Lainnya');

    $page->click('@register-session-button')->assertPathIs('/staff/walk-in/create')
        ->assertScript('new URL(location.href).searchParams.get("patient_id")', (string) $patient->id);
});

it('D-266: dokter tidak melihat tombol "Daftarkan ke sesi"; menu "Lainnya" tetap ada', function () {
    [, $patient] = patientShowFixture();

    patientShowPage($patient)->assertSeeIn('[data-test="patient-info-identity"] h2', 'Identitas')
        ->assertPresent('@patient-menu')->assertMissing('@register-session-button');
});

it('design/04 §3.1 [D-340, menggantikan "varian kartu data" D-144]: label dan nilai sejajar dalam satu baris dengan nilai rata kanan [D-342]', function () {
    [, $patient] = patientShowFixture();

    $style = patientShowPage($patient)->script(<<<'JS'
        () => {
            const probe = document.createElement('span');
            probe.className = 'text-foreground';
            document.body.append(probe);
            const foreground = getComputedStyle(probe).color;
            probe.remove();

            return ['phone', 'nik', 'birth_date', 'gender', 'address', 'account'].map((key) => {
                const valueElement = document.querySelector(`[data-test="patient-info-value-${key}"]`);
                const value = getComputedStyle(valueElement);
                const label = getComputedStyle(valueElement.previousElementSibling);
                const row = getComputedStyle(valueElement.parentElement);

                return [value.color === foreground, value.fontSize, label.fontSize, label.fontWeight, row.display, value.textAlign];
            });
        }
        JS);

    expect($style)->toBe(array_fill(0, 6, [true, '14px', '14px', '400', 'flex', 'right']));
});

it('design/06 §4, design/04 §7.1 [D-133 butir 8/10]: identitas opsional kosong tampil "—", pasien tanpa akun "Tanpa akun" di blok Kontak & akun, baris meta tidak dirender bila umur dan jenis kelamin kosong [D-340]', function () {
    [$staff] = patientShowFixture();
    $offline = Patient::factory()->create([
        'name' => 'Pasien Offline', 'phone' => null, 'nik' => null, 'birth_date' => null, 'gender' => null, 'address' => null,
        'account_user_id' => null, 'relationship_to_account' => null, 'created_by_user_id' => $staff->id,
    ]);

    patientShowPage($offline)
        ->assertMissing('@patient-meta')
        ->assertSeeIn('@patient-info-value-phone', '—')
        ->assertSeeIn('@patient-info-value-nik', '—')
        ->assertSeeIn('@patient-info-value-birth_date', '—')
        ->assertSeeIn('@patient-info-value-gender', '—')
        ->assertSeeIn('@patient-info-value-address', '—')
        ->assertSeeIn('@patient-info-value-account', 'Tanpa akun');
});

it('AUTH-18, design/04 §2.1/§8.2, D-71 [D-133 butir 11–12]: menu "Lainnya" → sheet "Ubah identitas" berisi nilai saat ini; galat di bawah field; simpan → toast, daftar identitas diperbarui, fokus kembali ke "Lainnya"', function () {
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
        ->assertSeeIn('@patient-info-value-nik', '0012345678901234')
        ->assertSeeIn('@patient-info-value-address', 'Jalan Baru 2')
        ->assertScript('document.activeElement.dataset.test', 'patient-menu')
        ->assertNoJavaScriptErrors();

    expect($patient->refresh())->nik->toBe('0012345678901234')->address->toBe('Jalan Baru 2');
});

it('08-testing §5A, design/04 §8.2, design/07 §5, D-114: alur keyboard saja — menu "Lainnya" (kiri), sheet, Esc mengembalikan fokus, Tab ke "Daftarkan ke sesi" (urutan fokus = urutan visual) [aktor dokter → asisten, D-266/D-267 a]', function () {
    [, $patient] = patientShowFixture(asAssistant: true);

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

it('NFR-01, design/03 §5/§6/§7a [D-340, D-343]: panel profil, dua blok informasi sejajar hanya pada 768–1279px, tombol utama penuh lebar di ponsel, tanpa scroll horizontal [aktor dokter → asisten, D-266/D-267 a]', function () {
    [, $patient] = patientShowFixture(asAssistant: true);

    $page = visit("/staff/patients/{$patient->id}");

    foreach ([390, 768, 1024, 1280, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent('@patient-info-value-nik');

        $edge = fn (string $block, string $side) => $page->script("() => Math.round(document.querySelector('[data-test=\"patient-info-{$block}\"]').getBoundingClientRect().{$side})");

        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}")
            ->and($page->script("() => Math.round(document.querySelector('[data-test=\"register-session-button\"]').getBoundingClientRect().height)"))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}");

        if ($width >= 768 && $width < 1280) {
            expect($edge('contact', 'left'))->toBeGreaterThanOrEqual($edge('identity', 'right'), "lebar {$width}")
                ->and($edge('contact', 'top'))->toBe($edge('identity', 'top'), "lebar {$width}");
        } else {
            expect($edge('contact', 'left'))->toBe($edge('identity', 'left'), "lebar {$width}")
                ->and($edge('contact', 'top'))->toBeGreaterThanOrEqual($edge('identity', 'bottom'), "lebar {$width}");
        }
        if ($width < 768) {
            $remainingActionWidth = $page->script(<<<'JS'
                () => {
                    const button = document.querySelector('[data-test="register-session-button"]');
                    const row = button.parentElement.getBoundingClientRect();
                    const action = button.getBoundingClientRect();

                    return {buttonRight: Math.round(action.right), rowRight: Math.round(row.right)};
                }
                JS);

            // design/03 §5 butir 5: tombol utama mengisi sisa baris setelah "Lainnya".
            expect($remainingActionWidth['buttonRight'])->toBe($remainingActionWidth['rowRight'], "lebar {$width}");
        }

        $page->click('@patient-menu')->click('Ubah identitas')->assertPresent('[role="dialog"]');
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
        $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');
    }
});

/** Pasien offline (tanpa akun) buatan petugas; `phone` bisa disamakan dengan akun lain untuk uji OQ-12. */
function offlinePatient(User $staff, ?string $phone = null): Patient
{
    return Patient::factory()->create([
        'name' => 'Pasien Offline', 'phone' => $phone, 'nik' => null, 'birth_date' => null, 'gender' => null, 'address' => null,
        'account_user_id' => null, 'relationship_to_account' => null, 'created_by_user_id' => $staff->id,
    ]);
}

/** Akun pasien aktif tujuan pindah/tautkan ("Akun Tujuan", HP 0813 5555 0000). */
function accountTarget(): User
{
    return User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(['name' => 'Akun Tujuan', 'phone' => '6281355550000']);
}

/** Cari akun di dialog lalu pilih baris hasilnya (komponen pencarian walk-in D-129). */
function chooseAccountInDialog(mixed $page, User $account, string $query): mixed
{
    return $page->type('#walk-in-account-search', $query)->click('@walk-in-account-search-submit')
        ->assertSeeIn("@walk-in-account-{$account->id}", $account->name)
        ->click("@walk-in-account-{$account->id}")
        ->assertSeeIn('@walk-in-selected-account', $account->name);
}

/** Pilih hubungan "Anak" di Select Radix (opsi diklik lewat role option). */
function chooseChildRelationship(mixed $page): mixed
{
    return $page->click('#relationship_to_account')->click('[role="option"]:has-text("Anak")')
        ->assertSeeIn('#relationship_to_account', 'Anak');
}

it('AUTH-09, AUTH-19, D-134 [D-135 butir A]: item menu "Lainnya" mengikuti izin patients.move-account dan status akun pasien', function () {
    [$staff, $patient] = patientShowFixture();
    $offline = offlinePatient($staff);

    // Pasien berakun: "Pindahkan ke akun lain", tanpa "Tautkan ke akun"; "Ubah identitas" tetap pertama.
    patientShowPage($patient)->click('@patient-menu')
        ->assertSeeIn('[role="menu"] [role="menuitem"]:nth-child(1)', 'Ubah identitas')
        ->assertSeeIn('[role="menu"] [role="menuitem"]:nth-child(2)', 'Pindahkan ke akun lain')
        ->assertDontSeeIn('[role="menu"]', 'Tautkan ke akun');

    // Pasien tanpa akun: "Tautkan ke akun" (izin patients.manage cukup), tanpa "Pindahkan ke akun lain".
    patientShowPage($offline)->click('@patient-menu')
        ->assertSeeIn('[role="menu"] [role="menuitem"]:nth-child(2)', 'Tautkan ke akun')
        ->assertDontSeeIn('[role="menu"]', 'Pindahkan ke akun lain');

    // Tanpa izin patients.move-account: item pindah hilang walau pasien punya akun; item tautkan tidak terpengaruh.
    Role::findByName('doctor')->revokePermissionTo('patients.move-account');
    // User dari actingAs() dipakai ulang antar-request dengan relasi izin yang sudah termuat: buang agar dibaca ulang.
    $staff->unsetRelation('roles')->unsetRelation('permissions');

    patientShowPage($patient)->click('@patient-menu')
        ->assertSeeIn('[role="menu"]', 'Ubah identitas')
        ->assertDontSeeIn('[role="menu"]', 'Pindahkan ke akun lain')
        ->assertDontSeeIn('[role="menu"]', 'Tautkan ke akun');
    patientShowPage($offline)->click('@patient-menu')
        ->assertSeeIn('[role="menu"]', 'Tautkan ke akun')
        ->assertDontSeeIn('[role="menu"]', 'Pindahkan ke akun lain');
});

it('AUTH-19, TC-52, D-134 [D-135 butir B/D]: "Pindahkan ke akun lain" → dialog; galat 422 di bawah field + fokus; sukses → toast, dialog tertutup, akun diperbarui, fokus ke "Lainnya"', function () {
    [, $patient, $owner] = patientShowFixture();
    $owner->assignRole('patient'); // akun asal ikut bisa dicari: menguji "sudah berada di akun ini"
    $target = accountTarget();

    $page = patientShowPage($patient)->click('@patient-menu')->click('Pindahkan ke akun lain')
        ->assertSeeIn('[role="dialog"]', 'Pindahkan Siti Aminah ke akun lain?')
        ->assertSeeIn('[role="dialog"]', 'No. RM dan seluruh riwayat ikut pindah. Akun lama langsung kehilangan akses ke pasien ini.')
        ->assertSeeIn('label[for="walk-in-account-search"]', 'Cari akun keluarga')
        ->assertSeeIn('label[for="relationship_to_account"]', 'Hubungan dengan pemilik akun')
        ->assertSeeIn('#relationship_to_account', 'Pilih hubungan')
        ->assertSeeIn('label[for="reason"]', 'Alasan pemindahan')
        ->assertMissing('#identity_verified')
        ->assertSeeIn('@cancel-account-button', 'Kembali')
        ->assertSeeIn('@confirm-account-button', 'Pindahkan pasien')
        ->assertScript('document.activeElement.id', 'walk-in-account-search')
        // OQ-12: tidak ada akun yang disarankan sebelum petugas mencari.
        ->assertMissing('[aria-label="Hasil pencarian akun"]');

    // Kosong: tiga galat server tampil di bawah field masing-masing, fokus ke field galat pertama, dialog tetap terbuka.
    $page->press('@confirm-account-button')
        ->assertSeeIn('[role="dialog"]', 'Akun tujuan tidak tersedia. Pilih akun pasien yang aktif.')
        ->assertSeeIn('#relationship_to_account-error', 'Pilih hubungan pasien dengan pemilik akun.')
        ->assertSeeIn('#reason-error', 'Alasan pemindahan wajib diisi.')
        ->assertAttribute('#reason', 'aria-invalid', 'true')
        ->assertAttribute('#reason', 'aria-describedby', 'reason-hint reason-error')
        ->assertAttribute('#relationship_to_account', 'aria-describedby', 'relationship_to_account-error')
        ->assertScript('document.activeElement.id', 'walk-in-account-search')
        ->assertDontSee('dipindahkan ke akun');

    // Akun asal sebagai tujuan: galat bisnis D-134 muncul di bawah pemilih akun.
    chooseAccountInDialog($page, $owner, 'Budi');
    chooseChildRelationship($page)->fill('#reason', 'Anak sudah dewasa dan punya akun sendiri')
        ->press('@confirm-account-button')
        ->assertSeeIn('[role="dialog"]', 'Pasien sudah berada di akun ini.')
        ->assertPresent('[role="dialog"]');
    expect($patient->refresh()->account_user_id)->toBe($owner->id);

    // Ganti ke akun tujuan benar: sukses.
    $page->click('Ganti akun');
    chooseAccountInDialog($page, $target, 'Tujuan');
    $page->press('@confirm-account-button')
        ->assertSee('Pasien Siti Aminah dipindahkan ke akun Akun Tujuan.')
        ->assertMissing('[role="dialog"]')
        ->assertSeeIn('@patient-info-value-account', 'Akun Tujuan (Anak)')
        ->assertScript('document.activeElement.dataset.test', 'patient-menu')
        ->assertNoJavaScriptErrors();

    expect($patient->refresh())->account_user_id->toBe($target->id)->medical_record_number->toBe('RM-2036-00001');
});

it('AUTH-12, AUTH-19, D-134 [D-135 butir C/D], OQ-12: "Tautkan ke akun" → dialog tanpa saran akun dari HP sama; galat 422; sukses → toast, menu berganti ke "Pindahkan ke akun lain"', function () {
    [$staff] = patientShowFixture();
    $target = accountTarget();
    // HP pasien offline SAMA dengan HP akun tujuan: UI tidak boleh menyarankan/menautkan otomatis [OQ-12].
    $offline = offlinePatient($staff, '6281355550000');

    $page = patientShowPage($offline)->click('@patient-menu')->click('Tautkan ke akun')
        ->assertSeeIn('[role="dialog"]', 'Tautkan Pasien Offline ke akun?')
        ->assertSeeIn('[role="dialog"]', 'Pasien akan muncul di akun yang dipilih beserta seluruh riwayatnya.')
        ->assertSeeIn('label[for="walk-in-account-search"]', 'Cari akun keluarga')
        ->assertSeeIn('label[for="relationship_to_account"]', 'Hubungan dengan pemilik akun')
        ->assertSeeIn('label[for="identity_verified"]', 'Identitas pasien sudah diperiksa')
        ->assertAttribute('#identity_verified', 'aria-checked', 'false')
        ->assertMissing('#reason')
        ->assertSeeIn('@cancel-account-button', 'Kembali')
        ->assertSeeIn('@confirm-account-button', 'Tautkan pasien')
        ->assertScript('document.activeElement.id', 'walk-in-account-search')
        ->assertMissing('[aria-label="Hasil pencarian akun"]')
        ->assertDontSeeIn('[role="dialog"]', 'Akun Tujuan');

    $page->press('@confirm-account-button')
        ->assertSeeIn('[role="dialog"]', 'Akun tujuan tidak tersedia. Pilih akun pasien yang aktif.')
        ->assertSeeIn('#relationship_to_account-error', 'Pilih hubungan pasien dengan pemilik akun.')
        ->assertSeeIn('#identity_verified-error', 'Konfirmasi bahwa identitas pasien sudah diperiksa.')
        ->assertAttribute('#identity_verified', 'aria-invalid', 'true')
        ->assertAttribute('#identity_verified', 'aria-describedby', 'identity_verified-error')
        ->assertScript('document.activeElement.id', 'walk-in-account-search')
        ->assertDontSee('ditautkan ke akun');
    expect($offline->refresh()->account_user_id)->toBeNull();

    chooseAccountInDialog($page, $target, 'Tujuan');
    chooseChildRelationship($page)->click('#identity_verified')->assertAttribute('#identity_verified', 'aria-checked', 'true')
        ->press('@confirm-account-button')
        ->assertSee('Pasien Pasien Offline ditautkan ke akun Akun Tujuan.')
        ->assertMissing('[role="dialog"]')
        ->assertSeeIn('@patient-info-value-account', 'Akun Tujuan (Anak)')
        ->assertScript('document.activeElement.dataset.test', 'patient-menu')
        ->click('@patient-menu')
        ->assertSeeIn('[role="menu"]', 'Pindahkan ke akun lain')
        ->assertDontSeeIn('[role="menu"]', 'Tautkan ke akun')
        ->assertNoJavaScriptErrors();

    expect($offline->refresh())->account_user_id->toBe($target->id)->relationship_to_account->toBe(FamilyRelationship::Child);
});

it('08-testing §5A, design/04 §8.1, design/07 §5, D-114 [D-135 butir D]: alur keyboard saja — menu → "Pindahkan ke akun lain", fokus awal kolom cari, Tab berurutan, Esc mengembalikan fokus ke "Lainnya"', function () {
    [, $patient] = patientShowFixture();

    $page = patientShowPage($patient);

    $page->script("() => document.querySelector('[data-test=\"patient-menu\"]').focus()");
    $page->keys('@patient-menu', ['Enter'])->assertSeeIn('[role="menu"]', 'Pindahkan ke akun lain');
    // Item diaktifkan lewat keyboard langsung pada item kedua (Enter), bukan lewat klik.
    $page->keys('[role="menu"] [role="menuitem"]:nth-child(2)', ['Enter'])
        ->assertSeeIn('[role="dialog"]', 'Pindahkan Siti Aminah ke akun lain?')
        ->assertScript('document.activeElement.id', 'walk-in-account-search');

    // Urutan fokus = urutan visual: cari akun → "Cari" → hubungan → alasan → "Kembali" → "Pindahkan pasien".
    $page->keys('#walk-in-account-search', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'walk-in-account-search-submit')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@walk-in-account-search-submit', ['Tab'])->assertScript('document.activeElement.id', 'relationship_to_account');
    $page->keys('#relationship_to_account', ['Tab'])->assertScript('document.activeElement.id', 'reason');
    $page->keys('#reason', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'cancel-account-button')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@cancel-account-button', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'confirm-account-button')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    $page->keys('[role="dialog"]', ['Escape'])
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', 'patient-menu')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('NFR-01, design/04 §8.1, design/03 §6: dialog pindah/tautkan muat di 390/768/1440 (lebar maks 480px, tanpa scroll horizontal, kontrol 44/40px)', function () {
    [$staff, $patient] = patientShowFixture();
    $offline = offlinePatient($staff);

    $page = visit("/staff/patients/{$patient->id}");

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->click('@patient-menu')->click('Pindahkan ke akun lain')->assertPresent('[role="dialog"]');

        // offsetWidth/offsetHeight (ukuran layout): getBoundingClientRect ikut terskala animasi zoom-in dialog.
        $box = fn (string $selector) => $page->script("() => { const e = document.querySelector('{$selector}'); return {w: e.offsetWidth, h: e.offsetHeight}; }");
        $dialog = $box('[role="dialog"]');
        $minHeight = $width < 768 ? 44 : 40;

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}")
            ->and($dialog['w'])->toBeLessThanOrEqual(min(480, $width - 32) + 1, "lebar {$width}")
            ->and($dialog['h'])->toBeLessThanOrEqual(900, "lebar {$width}")
            ->and($box('[data-test="cancel-account-button"]')['h'])->toBeGreaterThanOrEqual($minHeight, "lebar {$width}")
            ->and($box('[data-test="confirm-account-button"]')['h'])->toBeGreaterThanOrEqual($minHeight, "lebar {$width}")
            ->and($box('#reason')['h'])->toBeGreaterThanOrEqual($minHeight, "lebar {$width}")
            ->and($box('#relationship_to_account')['h'])->toBeGreaterThanOrEqual($minHeight, "lebar {$width}")
            ->and($box('#walk-in-account-search')['h'])->toBeGreaterThanOrEqual($minHeight, "lebar {$width}");

        $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');
    }

    // Dialog tautkan di ponsel: kotak centang identitas berbaris ≥44px dan dialog tetap di dalam layar.
    $link = visit("/staff/patients/{$offline->id}")->resize(390, 900)->refresh()->assertNoJavaScriptErrors()
        ->click('@patient-menu')->click('Tautkan ke akun')->assertPresent('[role="dialog"]');

    expect($link->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse('tautkan 390')
        ->and($link->script("() => document.querySelector('label[for=\"identity_verified\"]').offsetHeight"))->toBeGreaterThanOrEqual(44, 'tautkan 390')
        ->and($link->script("() => document.querySelector('[role=\"dialog\"]').offsetHeight"))->toBeLessThanOrEqual(900, 'tautkan 390');
});

/** Pilih "Buat akun baru" di dialog pindah (segmented "Akun tujuan", butir tambahan D-145 AUTH19-B). */
function chooseNewAccountTarget(mixed $page): mixed
{
    return $page->click('@account-target-new')->assertAttribute('@account-target-new', 'aria-checked', 'true');
}

/** Isi pemilik akun baru + hubungan "Anak" + alasan lalu kirim. */
function submitNewAccount(mixed $page, string $name, string $phone): mixed
{
    $page->fill('#name', $name)->fill('#phone', $phone);

    return chooseChildRelationship($page)->fill('#reason', 'Anak sudah dewasa dan punya HP sendiri')->press('@confirm-account-button');
}

it('AUTH-19, TC-52, D-145 [AUTH19-B]: "Buat akun baru" → nama + HP menggantikan pencarian; galat 422 per field (nama, HP bentrok, hubungan, alasan) + fokus; sukses → toast, pesan akun sementara di atas header, "Tutup"', function () {
    [, $patient, $owner] = patientShowFixture();
    User::factory()->create(['name' => 'Pemilik HP Lama', 'phone' => '6281377770000']);

    $page = patientShowPage($patient)->click('@patient-menu')->click('Pindahkan ke akun lain')
        // Default = perilaku lama: pilihan "Akun yang sudah ada", pencarian akun, belum ada field akun baru.
        ->assertSeeIn('[role="dialog"]', 'Akun tujuan')
        ->assertSeeIn('@account-target-existing', 'Akun yang sudah ada')
        ->assertAttribute('@account-target-existing', 'aria-checked', 'true')
        ->assertSeeIn('@account-target-new', 'Buat akun baru')
        ->assertAttribute('@account-target-new', 'aria-checked', 'false')
        ->assertPresent('#walk-in-account-search')
        ->assertMissing('#name')
        ->assertMissing('#phone');

    chooseNewAccountTarget($page)
        ->assertSeeIn('[role="dialog"]', 'Pemilik akun baru')
        ->assertSeeIn('label[for="name"]', 'Nama lengkap')
        ->assertSeeIn('label[for="phone"]', 'Nomor HP')
        ->assertSeeIn('[role="dialog"]', 'Akun sementara dibuat otomatis. Pasien diminta mengganti password saat login pertama.')
        ->assertDontSeeIn('[role="dialog"]', '12345678')
        ->assertMissing('#walk-in-account-search')
        ->assertSeeIn('label[for="relationship_to_account"]', 'Hubungan dengan pemilik akun')
        ->assertSeeIn('label[for="reason"]', 'Alasan pemindahan')
        ->assertSeeIn('@confirm-account-button', 'Pindahkan pasien')
        ->assertScript('document.activeElement.id', 'name');

    // Kosong: empat galat server di bawah field masing-masing, fokus ke field galat pertama (nama), tanpa akun baru.
    $usersBefore = User::query()->count();
    $page->press('@confirm-account-button')
        ->assertSeeIn('#name-error', 'Nama lengkap wajib diisi.')
        ->assertSeeIn('#phone-error', 'Nomor HP wajib diisi.')
        ->assertSeeIn('#relationship_to_account-error', 'Pilih hubungan pasien dengan pemilik akun.')
        ->assertSeeIn('#reason-error', 'Alasan pemindahan wajib diisi.')
        ->assertAttribute('#name', 'aria-invalid', 'true')
        ->assertAttribute('#name', 'aria-describedby', 'name-error')
        ->assertAttribute('#phone', 'aria-invalid', 'true')
        ->assertAttribute('#phone', 'aria-describedby', 'phone-error')
        ->assertScript('document.activeElement.id', 'name')
        ->assertDontSee('dipindahkan ke akun baru');
    expect(User::query()->count())->toBe($usersBefore);

    // HP sudah dipakai akun lain: galat di bawah Nomor HP, fokus ke Nomor HP, dialog tetap terbuka, tanpa akun/pindah.
    submitNewAccount($page, 'Rina Anak Siti', '081377770000')
        ->assertSeeIn('#phone-error', 'Nomor HP sudah dipakai.')
        ->assertScript('document.activeElement.id', 'phone')
        ->assertPresent('[role="dialog"]')
        ->assertDontSee('dipindahkan ke akun baru');
    expect(User::query()->count())->toBe($usersBefore)->and($patient->refresh()->account_user_id)->toBe($owner->id);

    // Beralih pilihan lalu kembali: galat hilang, nama/HP tidak dibawa, hubungan + alasan dipertahankan.
    $page->click('@account-target-existing')->assertMissing('#phone-error')->assertPresent('#walk-in-account-search')
        ->assertMissing('#name')
        ->assertValue('#reason', 'Anak sudah dewasa dan punya HP sendiri')
        ->assertSeeIn('#relationship_to_account', 'Anak')
        ->assertScript('document.activeElement.id', 'walk-in-account-search');
    chooseNewAccountTarget($page)->assertValue('#name', '')->assertValue('#phone', '');

    // HP baru: sukses → toast server, dialog tertutup, akun diperbarui, fokus ke "Lainnya", pesan wajib tampil.
    $page->fill('#name', 'Rina Anak Siti')->fill('#phone', '081240009876')->press('@confirm-account-button')
        ->assertSee('Pasien Siti Aminah dipindahkan ke akun baru Rina Anak Siti.')
        ->assertMissing('[role="dialog"]')
        ->assertSeeIn('@temporary-account-message', 'Minta pasien login dan mengganti password sekarang di klinik.')
        ->assertSeeIn('@patient-info-value-account', 'Rina Anak Siti (Anak)')
        ->assertScript('document.activeElement.dataset.test', 'patient-menu')
        ->assertNoJavaScriptErrors();

    // Pesan tepat di atas panel profil (urutan pertama halaman; D-340: sebelumnya header objek pasien) dan bukan bagian dari toast.
    expect($page->script("() => document.querySelector('[data-test=\"temporary-account-message\"]').nextElementSibling.firstElementChild.dataset.test"))->toBe('patient-profile-panel')
        ->and($page->script("() => document.querySelector('[data-test=\"temporary-account-message\"]').getAttribute('data-slot')"))->toBe('alert');

    $account = User::query()->where('phone', '6281240009876')->sole();
    expect($patient->refresh())->account_user_id->toBe($account->id)->medical_record_number->toBe('RM-2036-00001')
        ->and($account->name)->toBe('Rina Anak Siti')->and($account->must_change_password)->toBeTrue();

    // "Tutup": pesan hilang; halaman tetap utuh.
    $page->click('@temporary-account-close')->assertMissing('@temporary-account-message')->assertSeeIn('@patient-info-value-account', 'Rina Anak Siti (Anak)');
});

it('08-testing §5A, design/04 §8.1, design/07 §5, D-114 [AUTH19-B]: alur keyboard saja — pilih "Buat akun baru" lewat pilihan, fokus ke Nama lengkap, Tab berurutan, Esc mengembalikan fokus ke "Lainnya"', function () {
    [, $patient] = patientShowFixture();

    $page = patientShowPage($patient);

    $page->script("() => document.querySelector('[data-test=\"patient-menu\"]').focus()");
    $page->keys('@patient-menu', ['Enter'])->assertSeeIn('[role="menu"]', 'Pindahkan ke akun lain');
    $page->keys('[role="menu"] [role="menuitem"]:nth-child(2)', ['Enter'])
        ->assertSeeIn('[role="dialog"]', 'Pindahkan Siti Aminah ke akun lain?')
        ->assertScript('document.activeElement.id', 'walk-in-account-search');

    // Pilihan tujuan: fokus ke "Akun yang sudah ada" (cincin D-114), panah kanan → "Buat akun baru", Enter memilih.
    $page->script("() => document.querySelector('[data-test=\"account-target-existing\"]').focus()");
    $page->assertScript('document.activeElement.dataset.test', 'account-target-existing')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@account-target-existing', ['ArrowRight'])
        ->assertScript('document.activeElement.dataset.test', 'account-target-new')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@account-target-new', ['Enter'])
        ->assertAttribute('@account-target-new', 'aria-checked', 'true')
        ->assertScript('document.activeElement.id', 'name');

    // Urutan fokus = urutan visual: nama → HP → hubungan → alasan → "Kembali" → "Pindahkan pasien".
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('#name', ['Tab'])->assertScript('document.activeElement.id', 'phone')->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('#phone', ['Tab'])->assertScript('document.activeElement.id', 'relationship_to_account');
    $page->keys('#relationship_to_account', ['Tab'])->assertScript('document.activeElement.id', 'reason');
    $page->keys('#reason', ['Tab'])->assertScript('document.activeElement.dataset.test', 'cancel-account-button');
    $page->keys('@cancel-account-button', ['Tab'])->assertScript('document.activeElement.dataset.test', 'confirm-account-button');

    $page->keys('[role="dialog"]', ['Escape'])
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', 'patient-menu')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('NFR-01, design/04 §8.1, design/03 §6 [AUTH19-B]: mode "Buat akun baru" dan pesan akun sementara muat di 390/768/1440 (dialog ≤480px, tanpa scroll horizontal, kontrol 44/40px, "Tutup" 44/40px)', function () {
    [, $patient] = patientShowFixture();

    $page = visit("/staff/patients/{$patient->id}");

    foreach ([390 => '081240001001', 768 => '081240001002', 1440 => '081240001003'] as $width => $phone) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->click('@patient-menu')->click('Pindahkan ke akun lain');
        chooseNewAccountTarget($page)->assertPresent('#name');

        // offsetWidth/offsetHeight (ukuran layout): getBoundingClientRect ikut terskala animasi zoom-in dialog.
        $box = fn (string $selector) => $page->script("() => { const e = document.querySelector('{$selector}'); return {w: e.offsetWidth, h: e.offsetHeight}; }");
        $dialog = $box('[role="dialog"]');
        $minHeight = $width < 768 ? 44 : 40;

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("dialog {$width}")
            ->and($dialog['w'])->toBeLessThanOrEqual(min(480, $width - 32) + 1, "dialog {$width}")
            ->and($dialog['h'])->toBeLessThanOrEqual(900, "dialog {$width}")
            ->and($box('[data-test="account-target-existing"]')['h'])->toBeGreaterThanOrEqual($minHeight, "pilihan {$width}")
            ->and($box('[data-test="account-target-new"]')['h'])->toBeGreaterThanOrEqual($minHeight, "pilihan {$width}")
            ->and($box('#name')['h'])->toBeGreaterThanOrEqual($minHeight, "nama {$width}")
            ->and($box('#phone')['h'])->toBeGreaterThanOrEqual($minHeight, "HP {$width}")
            ->and($box('#reason')['h'])->toBeGreaterThanOrEqual($minHeight, "alasan {$width}")
            ->and($box('[data-test="confirm-account-button"]')['h'])->toBeGreaterThanOrEqual($minHeight, "tombol {$width}");

        // Kirim: pesan akun sementara tampil di lebar ini, tanpa scroll horizontal, tombol "Tutup" ≥ tinggi minimum.
        submitNewAccount($page, 'Rina Anak Siti', $phone)->assertMissing('[role="dialog"]')->assertPresent('@temporary-account-message');

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("pesan {$width}")
            ->and($box('[data-test="temporary-account-message"]')['w'])->toBeLessThanOrEqual($width, "pesan {$width}")
            ->and($box('[data-test="temporary-account-close"]')['h'])->toBeGreaterThanOrEqual($minHeight, "tutup {$width}");
    }
});

/**
 * Dua kunjungan "Siti Aminah" milik dokter fixture (10 dan 12 Nov 2036, WIB) masing-masing dengan satu lampiran PDF.
 *
 * @return array{0: User, 1: Patient, 2: list<Visit>, 3: list<Media>}
 */
function patientFilesFixture(): array
{
    Storage::fake('medical');
    [$staff, $patient] = patientShowFixture();
    $staff->doctor->update(['display_name' => 'drg. Rina']);
    $branchId = $staff->doctor->branches()->value('branches.id');
    $visits = [];
    $files = [];
    foreach (['2036-11-10 03:00:00' => 'Rontgen panoramik', '2036-11-12 03:00:00' => 'Foto intraoral'] as $startedAt => $name) {
        $session = AppointmentSession::factory()->create([
            'doctor_id' => $staff->doctor->id, 'branch_id' => $branchId, 'starts_at' => $startedAt, 'ends_at' => CarbonImmutable::parse($startedAt)->addHour(),
        ]);
        $appointment = Appointment::factory()->create(['patient_id' => $patient->id, 'appointment_session_id' => $session->id]);
        $visit = Visit::factory()->create(['appointment_id' => $appointment->id, 'started_at' => $startedAt]);
        $visits[] = $visit;
        $files[] = $visit->addMediaFromString("%PDF-1.4\n%%EOF\n")->usingName($name)->usingFileName(Str::random(40).'.pdf')
            ->withCustomProperties(['uploaded_by_user_id' => $staff->id, 'visible_to_patient' => $name === 'Foto intraoral'])
            ->toMediaCollection('medical_files');
    }

    return [$staff, $patient, $visits, $files];
}

it('FILE-02, FILE-05, design/06 §4, design/03 §7 [D-186, D-187 c/d/e], D-288, D-289: tab "Lampiran" ber-URL — lampiran lintas kunjungan dengan kunjungan + dokter, status, "Unduh"; tanpa unggah/switch; "Lihat kunjungan" membuka tab Lampiran kunjungan', function () {
    [, $patient, $visits, $files] = patientFilesFixture();

    $page = patientShowPage($patient)
        ->click('[data-test="patient-tabs"] a:has-text("Lampiran")')
        ->assertSeeIn('[data-test="patient-tabs"] a[aria-current="page"]', 'Lampiran')
        ->assertScript('window.location.search', '?tab=files')
        ->assertMissing('@patient-upcoming')
        ->assertSeeIn('[data-test="medical-file-list"] h2', 'Lampiran')
        // D-288: teks "2 lampiran" dihapus; jumlah tetap terbaca di rentang baris bawah (D-291).
        ->assertSeeIn('[data-test="medical-file-pagination"] [data-slot="pagination-range"]', '1–2 dari 2')
        ->assertSeeIn("@medical-file-{$files[0]->id}", 'Rontgen panoramik')
        ->assertSeeIn("@medical-file-{$files[0]->id}", 'Kunjungan Senin, 10 November 2036 · drg. Rina')
        ->assertSeeIn("@medical-file-status-{$files[0]->id}", 'Tersembunyi')
        ->assertSeeIn("@medical-file-{$files[1]->id}", 'Kunjungan Rabu, 12 November 2036 · drg. Rina')
        ->assertSeeIn("@medical-file-status-{$files[1]->id}", 'Terlihat pasien')
        ->assertAttribute("@medical-file-download-{$files[1]->id}", 'href', "/files/{$files[1]->id}/download")
        ->assertMissing('@medical-file-upload')
        ->assertMissing('[role="switch"]');

    $page->click("@medical-file-visit-{$files[0]->id}")
        ->assertPathIs("/staff/visits/{$visits[0]->id}")
        ->assertScript('window.location.search', '?tab=files')
        ->assertSeeIn('[data-test="visit-tabs"] a[aria-current="page"]', 'Lampiran')
        ->assertSeeIn("@medical-file-{$files[0]->id}", 'Rontgen panoramik');
});

it('design/04 §10, FILE-03, D-186 c [D-187 b/d]: tab "Lampiran" kosong → satu kalimat bernama pasien; tanpa medical-files.manage → alert saja', function () {
    [, $patient] = patientShowFixture();

    $page = visit("/staff/patients/{$patient->id}?tab=files")->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertSeeIn('@medical-file-list', 'Belum ada lampiran untuk Siti Aminah.')
        ->assertMissing('@medical-files-no-permission');

    Role::findByName('doctor')->revokePermissionTo('medical-files.manage');

    $page->refresh()->assertNoJavaScriptErrors()
        ->assertSeeIn('[data-test="patient-tabs"] a[aria-current="page"]', 'Lampiran')
        ->assertSeeIn('@medical-files-no-permission', 'Anda belum punya izin melihat atau mengelola lampiran medis.')
        ->assertMissing('@medical-file-list')
        ->assertDontSee('Belum ada lampiran');
});

it('08-testing §5A, design/07 §5, D-114 [D-187], D-287, D-291: alur keyboard tab Lampiran — Tab dari "Ringkasan" ke "Lampiran" + Enter, lalu Tab ke "Unduh" dan "Lihat kunjungan" dengan fokus terlihat', function () {
    [, $patient, , $files] = patientFilesFixture();

    $page = patientShowPage($patient);

    $page->script("() => document.querySelector('[data-test=\"patient-tabs\"] a[aria-current=\"page\"]').focus()");
    // Langkah tab "Kunjungan" ditambah atas izin D-192 (tab disisipkan antara Ringkasan dan Lampiran); harapan lain tetap.
    $page->keys('[data-test="patient-tabs"] a[aria-current="page"]', ['Tab'])
        ->assertScript('document.activeElement.textContent', 'Kunjungan')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('[data-test="patient-tabs"] a:has-text("Kunjungan")', ['Tab'])
        ->assertScript('document.activeElement.textContent', 'Lampiran')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('[data-test="patient-tabs"] a:has-text("Lampiran")', ['Enter'])
        ->assertScript('window.location.search', '?tab=files')
        ->assertPresent('@medical-file-list');

    $first = $files[1];
    // Titik awal = tab terakhir (diubah atas izin D-190: tab "Kontrol" kini sesudah "Lampiran"); harapan tetap.
    $page->script("() => document.querySelector('[data-test=\"patient-tabs\"] li:last-child a').focus()");
    // Langkah kolom cari ditambah atas izin D-255 (kolom cari + "Cari" disisipkan antara tab dan daftar); harapan lain tetap.
    // D-331: "Baris per halaman" (kiri baris atas tabel) mendahului kolom cari (kanan) — harapan letak lama diubah atas izin user.
    $page->keys('[data-test="patient-tabs"] li:last-child a', ['Tab'])
        ->assertScript('document.querySelector(`label[for="${document.activeElement.id}"]`).textContent', 'Baris per halaman')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('[data-slot="data-table-per-page"] [role="combobox"]', ['Tab'])
        ->assertScript('document.activeElement.id', 'patient-files-search')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    // D-287: tombol "Cari" dihapus; setelah kolom cari perhentian berikutnya = "Unduh" baris pertama.
    $page->keys('#patient-files-search', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', "medical-file-download-{$first->id}")
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys("@medical-file-download-{$first->id}", ['Tab'])
        ->assertScript('document.activeElement.dataset.test', "medical-file-visit-{$first->id}")
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('NFR-01, design/03 §7, design/04 §7.2 (K1) [D-187], D-297: daftar lampiran pasien rapi di 390/768/1440 tanpa scroll horizontal; "Unduh" dan "Lihat kunjungan" di baris tabel 44px ponsel / 32px mulai 768px', function () {
    [, $patient, , $files] = patientFilesFixture();

    $page = visit("/staff/patients/{$patient->id}?tab=files");

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent("@medical-file-{$files[0]->id}");

        $height = fn (string $selector) => $page->script("() => Math.round(document.querySelector('{$selector}').getBoundingClientRect().height)");

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}")
            // D-297: tombol aksi di baris tabel `h-11 md:h-8` (dulu ≥40px di 768px).
            ->and($height("[data-test=\"medical-file-download-{$files[0]->id}\"]"))->toBeGreaterThanOrEqual($width < 768 ? 44 : 32, "lebar {$width}")
            ->and($height("[data-test=\"medical-file-visit-{$files[0]->id}\"]"))->toBeGreaterThanOrEqual($width < 768 ? 44 : 32, "lebar {$width}");
    }
});

/*
 * MT-T6.8-02 bagian B (MED-07, D-189, D-190): tab "Kontrol" ber-URL `?tab=follow-ups` — jadwal kontrol pasien lintas kunjungan
 * dalam scope baca klinis, hanya-baca (ubah lewat "Lihat kunjungan" ke tab Kontrol kunjungan), kosong bernama pasien. Props
 * sudah dibuktikan `tests/Feature/FollowUps/*`; baris per elemen di Vitest `staff-follow-up-list.test.tsx`.
 */
it('MED-07, design/06 §4, design/03 §7 [D-189, D-190 d/e], D-288: tab "Kontrol" — jadwal lintas kunjungan dengan kunjungan + dokter, badge, hanya-baca; "Lihat kunjungan" membuka tab Kontrol kunjungan; 390px tanpa scroll horizontal', function () {
    [$staff, $patient, $visits] = patientFilesFixture();
    $first = FollowUp::factory()->create(['visit_id' => $visits[0]->id, 'created_by_user_id' => $staff->id, 'due_on' => null, 'note' => 'Kontrol tambalan gigi geraham kiri.']);
    $second = FollowUp::factory()->create([
        'visit_id' => $visits[1]->id, 'created_by_user_id' => $staff->id, 'note' => null, 'status' => FollowUpStatus::Completed,
        'due_on' => '2036-11-20',
    ]);

    $page = patientShowPage($patient)
        ->click('[data-test="patient-tabs"] a:has-text("Kontrol")')
        ->assertSeeIn('[data-test="patient-tabs"] a[aria-current="page"]', 'Kontrol')
        ->assertScript('window.location.search', '?tab=follow-ups')
        ->assertSeeIn('[data-test="staff-follow-up-list"] h2', 'Jadwal kontrol')
        // D-288: teks "2 jadwal kontrol" dihapus; jumlah tetap terbaca di rentang baris bawah (D-291).
        ->assertSeeIn('[data-test="staff-follow-up-pagination"] [data-slot="pagination-range"]', '1–2 dari 2')
        ->assertSeeIn("@staff-follow-up-{$first->id}", 'Tanpa tanggal kontrol')
        ->assertSeeIn("@staff-follow-up-{$first->id}", 'Kontrol tambalan gigi geraham kiri.')
        ->assertSeeIn("@staff-follow-up-{$first->id}", 'Kunjungan Senin, 10 November 2036 · drg. Rina')
        ->assertSeeIn("@staff-follow-up-{$second->id}", 'Kamis, 20 November 2036')
        ->assertSeeIn("[data-test=\"staff-follow-up-{$second->id}\"] [data-slot=\"badge\"]", 'Selesai')
        ->assertSeeIn("@staff-follow-up-{$second->id}", 'Kunjungan Rabu, 12 November 2036 · drg. Rina')
        ->assertMissing('@add-follow-up-button')
        ->assertMissing("@follow-up-edit-{$first->id}")
        ->assertMissing("@follow-up-menu-{$first->id}");

    $page->resize(390, 900)->refresh()->assertPresent("@staff-follow-up-{$first->id}");
    expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse('lebar 390')
        ->and($page->script("() => Math.round(document.querySelector('[data-test=\"follow-up-visit-{$first->id}\"]').getBoundingClientRect().height)"))->toBeGreaterThanOrEqual(44);

    $page->resize(1440, 900)->refresh()->click("@follow-up-visit-{$first->id}")
        ->assertPathIs("/staff/visits/{$visits[0]->id}")
        ->assertScript('window.location.search', '?tab=follow-ups')
        ->assertSeeIn('[data-test="visit-tabs"] a[aria-current="page"]', 'Kontrol')
        ->assertPresent("@follow-up-edit-{$first->id}");
});

it('design/04 §10 [D-190 d], D-273, D-289: tab "Kontrol" kosong → satu kalimat bernama pasien di satu baris tabel', function () {
    [, $patient] = patientShowFixture();

    visit("/staff/patients/{$patient->id}?tab=follow-ups")->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertSeeIn('[data-test="patient-tabs"] a[aria-current="page"]', 'Kontrol')
        ->assertSeeIn('@staff-follow-up-list', 'Belum ada jadwal kontrol untuk Siti Aminah.')
        // D-289: daftar `<ul>` kini tabel; kosong = satu baris kalimat di dalam tabel (D-273).
        ->assertScript('() => document.querySelectorAll(\'[data-test="staff-follow-up-table"] tbody tr\').length', 1)
        ->assertPresent('[data-test="staff-follow-up-table"] tbody tr [data-slot="table-empty"]');
});

it('MED-11, design/06 §4, design/03 §7, design/04 §7.1/§7.2/§10 [D-36, D-191 e, D-192 e/f], D-288, D-289: tab "Kunjungan" ber-URL — kunjungan pasien dalam scope (tanggal, dokter, cabang) terbaru dulu; "Lihat kunjungan" membuka staff/visits/show; kosong bernama pasien; 390px tanpa scroll horizontal', function () {
    [, $patient, $visits] = patientFilesFixture();

    $page = patientShowPage($patient)
        ->click('[data-test="patient-tabs"] a:has-text("Kunjungan")')
        ->assertSeeIn('[data-test="patient-tabs"] a[aria-current="page"]', 'Kunjungan')
        ->assertScript('window.location.search', '?tab=visits')
        ->assertSeeIn('[data-test="patient-visit-history"] h2', 'Kunjungan')
        // D-288: teks "2 kunjungan" dihapus; jumlah tetap terbaca di rentang baris bawah (D-291).
        ->assertSeeIn('[data-test="patient-visit-history-pagination"] [data-slot="pagination-range"]', '1–2 dari 2')
        ->assertSeeIn("@patient-visit-history-{$visits[1]->id}", 'Rabu, 12 November 2036')
        // D-289: dokter dan cabang kini dua sel (dulu satu baris "drg. Rina · Cabang Utama").
        ->assertSeeIn("[data-test=\"patient-visit-history-{$visits[1]->id}\"] td:nth-child(2)", 'drg. Rina')
        ->assertSeeIn("[data-test=\"patient-visit-history-{$visits[1]->id}\"] td:nth-child(3)", 'Cabang Utama');
    expect($page->script('() => [...document.querySelectorAll(\'[data-test="patient-visit-history"] tbody tr\')].map((row) => row.dataset.test)'))
        ->toBe(["patient-visit-history-{$visits[1]->id}", "patient-visit-history-{$visits[0]->id}"]);

    $page->resize(390, 900)->refresh()->assertPresent("@patient-visit-history-{$visits[0]->id}");
    expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse('lebar 390')
        ->and($page->script("() => Math.round(document.querySelector('[data-test=\"patient-visit-history-{$visits[0]->id}\"] a').getBoundingClientRect().height)"))->toBeGreaterThanOrEqual(44);

    $page->resize(1440, 900)->refresh()->click("[data-test=\"patient-visit-history-{$visits[0]->id}\"] a")
        ->assertPathIs("/staff/visits/{$visits[0]->id}")
        ->assertSeeIn('[data-test="visit-tabs"] a[aria-current="page"]', 'Pemeriksaan');
});

it('D-392 (S5), design/03 §7a, design/04 §3.1 [08 §3k]: tab Kunjungan, Lampiran, Kontrol — di 390px urutan tampilan judul → kolom cari → "Baris per halaman" → tabel; di 1440px judul lalu "Baris per halaman" kiri dan cari kanan sebaris (tidak berubah)', function () {
    [, $patient] = patientFilesFixture();
    $tabs = [
        'visits' => ['section' => 'patient-visit-history', 'table' => 'patient-visit-history-table', 'title' => 'Kunjungan'],
        'files' => ['section' => 'medical-file-list', 'table' => 'medical-file-table', 'title' => 'Lampiran'],
        'follow-ups' => ['section' => 'staff-follow-up-list', 'table' => 'staff-follow-up-table', 'title' => 'Jadwal kontrol'],
    ];

    $page = null;
    foreach ($tabs as $tab => $ids) {
        foreach ([390, 1440] as $width) {
            $url = "/staff/patients/{$patient->id}?tab={$tab}";
            $page = $page === null
                ? visit($url)->resize($width, 900)->refresh()
                : $page->resize($width, 900)->navigate($url);
            $page->assertNoJavaScriptErrors()->assertPresent("@{$ids['table']}");

            $g = $page->script(<<<JS
                () => {
                    const section = document.querySelector('[data-test="{$ids['section']}"]');
                    const box = (el) => { const r = el.getBoundingClientRect(); return {top: Math.round(r.top), bottom: Math.round(r.bottom), left: Math.round(r.left), right: Math.round(r.right)}; };
                    const heading = section.querySelector('h2');
                    const search = document.querySelector('[data-test="patient-content"] form[role="search"]');
                    const perPage = section.querySelector('[data-slot="data-table-per-page"]');
                    const table = section.querySelector('table');
                    const before = (a, b) => Boolean(a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING);

                    return {
                        title: heading.textContent,
                        headingFirst: section.firstElementChild === heading,
                        searchInSection: section.contains(search),
                        domHeadingSearch: before(heading, search),
                        domSearchPerPage: before(search, perPage),
                        domPerPageSearch: before(perPage, search),
                        domSearchTable: before(search, table),
                        heading: box(heading), search: box(search), perPage: box(perPage), table: box(table),
                        horizontalScroll: document.documentElement.scrollWidth > window.innerWidth,
                    };
                }
                JS);

            $where = "tab {$tab}, lebar {$width}";
            expect($g['title'])->toBe($ids['title'], "{$where}: judul")
                ->and($g['headingFirst'])->toBeTrue("{$where}: judul anak pertama section")
                ->and($g['searchInSection'])->toBeTrue("{$where}: bar atas (cari) di dalam section, sesudah judul")
                ->and($g['horizontalScroll'])->toBeFalse("{$where}: tanpa scroll horizontal")
                ->and($g['search']['top'])->toBeGreaterThanOrEqual($g['heading']['bottom'] - 1, "{$where}: cari di bawah judul")
                ->and($g['perPage']['top'])->toBeGreaterThanOrEqual($g['heading']['bottom'] - 1, "{$where}: Baris per halaman di bawah judul")
                ->and($g['table']['top'])->toBeGreaterThanOrEqual(max($g['search']['bottom'], $g['perPage']['bottom']) - 1, "{$where}: tabel di bawah bar atas");

            if ($width === 390) {
                // Ponsel: judul → cari selebar layar → "Baris per halaman" → tabel (urutan DOM = urutan tampilan).
                expect($g['domHeadingSearch'])->toBeTrue("{$where}: DOM judul sebelum cari")
                    ->and($g['domSearchPerPage'])->toBeTrue("{$where}: DOM cari sebelum Baris per halaman")
                    ->and($g['perPage']['top'])->toBeGreaterThanOrEqual($g['search']['bottom'] - 1, "{$where}: Baris per halaman di bawah cari");
            } else {
                // ≥768px (D-331, tidak berubah): "Baris per halaman" kiri dan cari kanan satu baris.
                expect($g['domPerPageSearch'])->toBeTrue("{$where}: DOM Baris per halaman sebelum cari")
                    ->and($g['perPage']['right'])->toBeLessThan($g['search']['left'], "{$where}: Baris per halaman di kiri cari")
                    ->and(abs($g['perPage']['top'] - $g['search']['top']))->toBeLessThan(20, "{$where}: sebaris");
            }
        }
    }
});

it('D-392 (S6), design/04 §7.4: tab Kunjungan (tanpa kolom urut) — di 390px "Baris per halaman" di kanan rata dengan bingkai tabel; di 1440px tetap di kiri sejajar bingkai', function () {
    [, $patient] = patientFilesFixture();

    $page = null;
    foreach ([390, 1440] as $width) {
        $url = "/staff/patients/{$patient->id}?tab=visits";
        $page = $page === null ? visit($url)->resize($width, 900)->refresh() : $page->resize($width, 900)->navigate($url);
        $page->assertNoJavaScriptErrors()->assertPresent('@patient-visit-history-table');

        $g = $page->script(<<<'JS'
            () => {
                const section = document.querySelector('[data-test="patient-visit-history"]');
                const perPage = section.querySelector('[data-slot="data-table-per-page"]').getBoundingClientRect();
                const select = section.querySelector('[data-slot="data-table-per-page"] [role="combobox"]').getBoundingClientRect();
                const frame = section.querySelector('[data-slot="table-frame"]').getBoundingClientRect();
                const sortLabels = [...section.querySelectorAll('label')].filter((label) => label.textContent === 'Urutkan menurut' && label.offsetParent !== null).length;

                return {perPageLeft: perPage.left, perPageRight: perPage.right, selectRight: select.right, frameLeft: frame.left, frameRight: frame.right, sortLabels};
            }
            JS);

        expect($g['sortLabels'])->toBe(0, "lebar {$width}: tab Kunjungan tanpa Urutkan menurut");
        if ($width < 768) {
            expect(abs($g['selectRight'] - $g['frameRight']))->toBeLessThanOrEqual(1.0, "lebar {$width}: pemilih rata kanan bingkai")
                ->and(abs($g['perPageRight'] - $g['frameRight']))->toBeLessThanOrEqual(1.0, "lebar {$width}: kotak label rata kanan bingkai");
        } else {
            expect(abs($g['perPageLeft'] - $g['frameLeft']))->toBeLessThanOrEqual(1.0, "lebar {$width}: tetap di kiri sejajar bingkai");
        }
    }
});

it('design/04 §10 [D-192 f], D-273, D-289: tab "Kunjungan" tanpa kunjungan dalam scope → "Belum ada kunjungan untuk {nama}." di satu baris tabel', function () {
    [, $patient] = patientShowFixture();

    visit("/staff/patients/{$patient->id}?tab=visits")->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertSeeIn('[data-test="patient-tabs"] a[aria-current="page"]', 'Kunjungan')
        ->assertSeeIn('@patient-visit-history', 'Belum ada kunjungan untuk Siti Aminah.')
        // D-289: daftar `<ul>` kini tabel; kosong = satu baris kalimat di dalam tabel (D-273).
        ->assertScript('() => document.querySelectorAll(\'[data-test="patient-visit-history-table"] tbody tr\').length', 1)
        ->assertPresent('[data-test="patient-visit-history-table"] tbody tr [data-slot="table-empty"]');
});

it('D-255, design/04 §7.1/§7.2, D-286, D-287, D-288, D-291, D-294: tab Kunjungan berpaginasi dan bisa dicari — rentang di baris bawah, "Ke halaman berikutnya" membawa tab, cari dokter otomatis menyaring, tanpa scroll horizontal di 390/768/1440', function () {
    [$staff, $patient] = patientShowFixture();
    $staff->doctor->update(['display_name' => 'drg. Rina']);
    $branchId = $staff->doctor->branches()->value('branches.id');
    foreach (range(1, 21) as $number) {
        $startedAt = CarbonImmutable::parse('2036-10-01 03:00:00')->addDays($number);
        $session = AppointmentSession::factory()->create([
            'doctor_id' => $staff->doctor->id, 'branch_id' => $branchId, 'starts_at' => $startedAt, 'ends_at' => $startedAt->addHour(),
        ]);
        $appointment = Appointment::factory()->create(['patient_id' => $patient->id, 'appointment_session_id' => $session->id]);
        Visit::factory()->create(['appointment_id' => $appointment->id, 'started_at' => $startedAt]);
    }

    $page = visit("/staff/patients/{$patient->id}?tab=visits");

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertSeeIn('[data-test="patient-visit-history-pagination"] [data-slot="pagination-range"]', '1–10 dari 21')
            ->assertPresent('nav[aria-label="Halaman kunjungan pasien"]');

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
    }

    // D-286: 21 kunjungan dengan bawaan 10 per halaman = tiga halaman.
    $page->click('nav[aria-label="Halaman kunjungan pasien"] button[aria-label="Ke halaman berikutnya"]')
        ->assertSeeIn('[data-test="patient-visit-history-pagination"] [data-slot="pagination-range"]', '11–20 dari 21');
    expect($page->script('() => new URL(location.href).searchParams.get("page")'))->toBe('2')
        ->and($page->script('() => new URL(location.href).searchParams.get("tab")'))->toBe('visits');

    // D-287: tanpa tombol "Cari"; kata cari terkirim otomatis.
    $page->fill('#patient-visits-search', 'drg. Rina')
        ->assertQueryStringHas('q', 'drg. Rina')
        ->assertSeeIn('[data-test="patient-visit-history-pagination"] [data-slot="pagination-range"]', '1–10 dari 21')
        ->assertValue('#patient-visits-search', 'drg. Rina');
    expect($page->script('() => new URL(location.href).searchParams.get("tab")'))->toBe('visits')
        ->and($page->script('() => new URL(location.href).searchParams.get("q")'))->toBe('drg. Rina')
        ->and($page->script('() => new URL(location.href).searchParams.get("page")'))->toBeNull();

    $page->fill('#patient-visits-search', 'Zulkarnain')->assertQueryStringHas('q', 'Zulkarnain')
        ->assertSee('Kunjungan tidak ditemukan. Periksa ejaan kata kunci.');
});
