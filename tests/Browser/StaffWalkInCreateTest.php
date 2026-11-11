<?php

use App\Enums\AppointmentStatus;
use App\Enums\FamilyRelationship;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * BOOK-18, PRD §5.2/§11.2 (pendaftaran walk-in), D-15; halaman `staff/walk-in/create` (design/06 §4) varian petugas
 * design/05 §1, §3.4, §4, §5, §7, §9; pesan akun sementara 07-security §2.1 butir 5; teks dan pola D-129. Kontrak HTTP
 * (props, JSON pencarian, 422, flash) sudah dibuktikan `tests/Feature/Appointments/WalkInTest.php`, isi sheet & checklist
 * per elemen di Vitest `booking-summary-sheet.test.tsx`/`booking-checklist.test.tsx`: tidak diulang di sini (08 §3 [D-111]).
 * Waktu nyata: browser tidak memakai travelTo, jadi sesi dibuat untuk esok hari lokal cabang.
 */
const WALK_IN_DETAIL = '[data-test="booking-detail"]';

const WALK_IN_PICKER = '[data-test="booking-picker"]';

const WALK_IN_PATIENT = '[data-test="walk-in-patient"]';

const WALK_IN_SHEET = '[role="dialog"]';

/** Dokter "Rina Wijaya" (drg. Rina Wijaya) di Cabang Utama WIB, sudah login; pasien "Siti Aminah" ada di klinik. */
function walkInFixture(): array
{
    $staff = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Rina Wijaya']);
    $staff->doctor->update(['display_name' => 'drg. Rina Wijaya']);
    $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    $practice = DoctorBranch::factory()->create(['doctor_id' => $staff->doctor->id, 'branch_id' => $branch->id]);
    $patient = Patient::factory()->create(['name' => 'Siti Aminah', 'phone' => '6281234567890']);
    test()->actingAs($staff);

    return [$staff, $practice, $patient];
}

function walkInDate(int $days = 1): string
{
    return CarbonImmutable::now('Asia/Jakarta')->addDays($days)->format('Y-m-d');
}

/** @param array<string, mixed> $attributes */
function walkInSession(DoctorBranch $practice, string $localTime, array $attributes = [], int $days = 1): AppointmentSession
{
    $startsAt = CarbonImmutable::parse(walkInDate($days).' '.$localTime, 'Asia/Jakarta')->utc();

    return AppointmentSession::factory()->create([
        'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id,
        'starts_at' => $startsAt, 'ends_at' => $startsAt->addHours(4), 'capacity' => 5,
        ...$attributes,
    ]);
}

function walkInPage(string $query = '', int $width = 1440): mixed
{
    return visit('/staff/walk-in/create?date='.walkInDate().$query)->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

function walkInSubmitDisabled(): string
{
    return "document.querySelector('[data-test=\"booking-submit\"]').disabled";
}

/** Cari lewat kolom "Cari pasien" lalu pilih baris hasil pasien itu. */
function walkInSelectPatient(mixed $page, Patient $patient, string $query = 'Siti'): void
{
    $page->type('#walk-in-search', $query)->click('@walk-in-search-submit')
        ->click("@walk-in-result-{$patient->id}")
        ->assertSeeIn('@walk-in-selected-patient', $patient->name);
}

/** Pasien baru: buka menu "Pasien baru" lalu pilih salah satu dari tiga mode (D-129 butir 2c). */
function walkInNewPatient(mixed $page, string $mode): void
{
    $page->click('@walk-in-new-patient')->click("[role=\"menuitem\"]:has-text(\"{$mode}\")");
}

it('design/06 §4, design/05 §3.4, PRD §5.2 [D-129 butir 2a/2b/2e]: h1, cari pasien, checklist petugas, "Daftarkan pasien" nonaktif beralasan sampai identitas dicek', function () {
    [, $practice, $patient] = walkInFixture();
    $session = walkInSession($practice, '08:00');

    $page = walkInPage()
        ->assertTitleContains('Daftar walk-in')
        ->assertScript("document.querySelector('main h1').textContent", 'Daftar walk-in')
        ->assertSee('Cari atau buat pasien, lalu pilih dokter dan sesi. Pasien langsung terdaftar dan mendapat nomor antrean.')
        ->assertSeeIn(WALK_IN_PICKER.' h2', 'Pilih sesi')
        ->assertSeeIn(WALK_IN_DETAIL.' h2', 'Detail pendaftaran')
        ->assertSeeIn(WALK_IN_PATIENT.' label[for="walk-in-search"]', 'Cari pasien')
        ->assertAttribute('#walk-in-search', 'placeholder', 'Nama, nomor HP, No. RM, atau NIK')
        ->assertSeeIn('@walk-in-search-submit', 'Cari')
        ->assertSeeIn('@walk-in-new-patient', 'Pasien baru')
        ->assertSeeIn('@booking-checklist', 'Sebelum mendaftar')
        ->assertSeeIn('@booking-checklist', 'Pasien: —')
        ->assertSeeIn('@booking-checklist', 'Pembatalan paling lambat 60 menit sebelum sesi dimulai')
        ->assertDontSeeIn('@booking-checklist', 'Pendaftaran perlu disetujui petugas')
        ->assertSeeIn('@booking-checklist', 'Identitas pasien sudah dicek')
        ->assertSeeIn('@booking-submit', 'Daftarkan pasien')
        ->assertScript(walkInSubmitDisabled(), true)
        ->assertSeeIn('@booking-submit-reason', 'Pilih pasien dulu')
        ->assertDontSee('Add to waitlist');

    // Kata kunci < 2 huruf tidak dikirim; tidak ditemukan → kalimat kosong (D-129 butir 2b).
    $page->type('#walk-in-search', 'S')->click('@walk-in-search-submit')
        ->assertSeeIn('@walk-in-search-hint', 'Ketik minimal 2 huruf.');
    $page->type('#walk-in-search', 'Zulkarnain')->click('@walk-in-search-submit')
        ->assertSeeIn('@walk-in-search-empty', 'Pasien tidak ditemukan. Periksa ejaan atau daftarkan sebagai pasien baru.');

    // Hasil: nama + No. RM + HP + keterangan akun; memilih → kartu pasien terpilih + "Ganti pasien".
    $page->type('#walk-in-search', 'Siti')->click('@walk-in-search-submit')
        ->assertSeeIn("@walk-in-result-{$patient->id}", 'Siti Aminah')
        ->assertSeeIn("@walk-in-result-{$patient->id}", $patient->medical_record_number)
        ->assertSeeIn("@walk-in-result-{$patient->id}", '6281234567890 · Tanpa akun');
    $page->click("@walk-in-result-{$patient->id}")
        ->assertSeeIn('@walk-in-selected-patient', 'Siti Aminah')
        ->assertSeeIn('@walk-in-selected-patient', $patient->medical_record_number)
        ->assertSeeIn('@walk-in-change-patient', 'Ganti pasien')
        ->assertSeeIn('@booking-checklist', 'Pasien: Siti Aminah')
        ->assertSeeIn('@booking-submit-reason', 'Pilih sesi dulu');
    expect($page->script('() => new URL(location.href).searchParams.get("patient_id")'))->toBe((string) $patient->id);

    // Sesi terpilih: tombol tetap nonaktif sampai checkbox wajib dicentang [PRD §5.2].
    $page->click("@session-card-{$session->id}")
        ->assertSeeIn('@booking-submit-reason', 'Centang "Identitas pasien sudah dicek" dulu')
        ->assertScript(walkInSubmitDisabled(), true);
    $page->click('#booking-identity-verified')
        ->assertMissing('@booking-submit-reason')
        ->assertScript(walkInSubmitDisabled(), false);

    // "Ganti pasien" kembali ke pencarian; pasien terpilih dilepas.
    $page->click('@walk-in-change-patient')
        ->assertMissing('@walk-in-selected-patient')
        ->assertPresent('#walk-in-search')
        ->assertSeeIn('@booking-submit-reason', 'Pilih pasien dulu');
});

it('BOOK-18, PRD Q61, design/05 §5/§9 [D-129 butir 1B/2h]: pasien lama → sheet "Pasien terdaftar" dengan nomor antrean dan antrean sesi; "Daftarkan pasien lain" membersihkan pilihan', function () {
    [, $practice, $patient] = walkInFixture();
    $session = walkInSession($practice, '08:00');
    $earlier = Appointment::factory()->registered()->create([
        'appointment_session_id' => $session->id, 'queue_number' => 1, 'sort_order' => 1,
        'patient_id' => Patient::factory()->create(['name' => 'Budi Santoso'])->id,
    ]);

    $page = walkInPage();
    walkInSelectPatient($page, $patient);
    $page->click("@session-card-{$session->id}")->click('#booking-identity-verified')->click('@booking-submit');

    $page->assertSeeIn(WALK_IN_SHEET, 'Pasien terdaftar')
        ->assertScript('document.activeElement.dataset.test', 'booking-summary-title')
        ->assertSeeIn(WALK_IN_SHEET, 'Didaftarkan oleh Rina Wijaya')
        ->assertScript("document.querySelector('[data-test=\"booking-summary-queue-number\"]').closest('div').querySelector('[data-slot=\"badge\"]').textContent", 'Terdaftar')
        ->assertSeeIn('@booking-summary-queue-number', '2')
        ->assertSeeIn(WALK_IN_SHEET, $patient->medical_record_number)
        ->assertSeeIn(WALK_IN_SHEET, 'Antrean sesi ini')
        ->assertSeeIn(WALK_IN_SHEET, 'Budi Santoso')
        ->assertMissing('@booking-summary-temporary-account')
        ->assertMissing('[data-sonner-toast]')
        ->assertSeeIn("@session-card-{$session->id}", '3 dari 5');

    $appointment = Appointment::query()->where('patient_id', $patient->id)->sole();
    expect($appointment->status)->toBe(AppointmentStatus::Registered)
        ->and($appointment->queue_number)->toBe(2)
        ->and($earlier->fresh()->queue_number)->toBe(1);
    $page->assertSeeIn(WALK_IN_SHEET, $appointment->reference_number);

    // Hanya baris baru yang disorot + badge "Baru" (design/05 §5).
    expect($page->script("() => [...document.querySelectorAll('[aria-labelledby=\"booking-summary-queue-title\"] li')].map((li) => [li.textContent.includes('Baru'), li.className.includes('bg-primary-soft')])"))
        ->toBe([[false, false], [true, true]]);

    $page->click('@booking-summary-register-another')
        ->assertMissing(WALK_IN_SHEET)
        ->assertMissing('@walk-in-selected-patient')
        ->assertSeeIn('@booking-submit-reason', 'Pilih pasien dulu')
        ->assertAttribute("@session-card-{$session->id}", 'aria-checked', 'false')
        ->assertAttribute('#booking-identity-verified', 'aria-checked', 'false');
    expect($page->script('() => new URL(location.href).searchParams.get("patient_id")'))->toBeNull();
});

it('07-security §2.1 butir 5, AUTH-08, PRD §5.2 [D-129 butir 2c/2g]: "Buat akun sementara" → sheet menampilkan pesan wajib ganti password', function () {
    [, $practice] = walkInFixture();
    $session = walkInSession($practice, '08:00');

    $page = walkInPage();
    walkInNewPatient($page, 'Buat akun sementara');
    $page->assertSeeIn(WALK_IN_PATIENT, 'Buat akun sementara')
        ->assertSeeIn('label[for="walk-in-name"]', 'Nama lengkap')
        ->assertSeeIn('label[for="walk-in-phone"]', 'Nomor HP')
        ->assertMissing('#walk-in-search');
    $page->click("@session-card-{$session->id}")->click('#booking-identity-verified')
        ->assertSeeIn('@booking-submit-reason', 'Lengkapi data pasien baru dulu');

    $page->type('#walk-in-name', 'Ahmad Fauzi')->type('#walk-in-phone', '081298765432')
        ->assertSeeIn('@booking-checklist', 'Pasien: Ahmad Fauzi')
        ->assertScript(walkInSubmitDisabled(), false)
        ->click('@booking-submit');

    $page->assertSeeIn(WALK_IN_SHEET, 'Pasien terdaftar')
        ->assertSeeIn('@booking-summary-temporary-account', 'Minta pasien login dan mengganti password sekarang di klinik.')
        ->assertDontSeeIn(WALK_IN_SHEET, '12345678');

    $account = User::query()->where('phone', '6281298765432')->sole();
    expect($account->must_change_password)->toBeTrue()
        ->and(Appointment::query()->sole()->patient->account_user_id)->toBe($account->id);
});

it('PRD §5.2, AUTH-09 [D-129 butir 2c/2d]: "Pasien tanpa akun" dan "Tambah ke akun keluarga" mendaftarkan pasien baru; "Batal" kembali ke pencarian', function () {
    [, $practice] = walkInFixture();
    $session = walkInSession($practice, '08:00');
    $owner = User::factory()->create(['name' => 'Hendra Gunawan', 'phone' => '6281311112222'])->assignRole('patient');

    // Tanpa akun: nama + HP, pasien offline tanpa akun.
    $page = walkInPage();
    walkInNewPatient($page, 'Pasien tanpa akun');
    $page->type('#walk-in-name', 'Wati Lestari')->type('#walk-in-phone', '081377778888')
        ->click("@session-card-{$session->id}")->click('#booking-identity-verified')->click('@booking-submit')
        ->assertSeeIn(WALK_IN_SHEET.' dl', 'Wati Lestari')
        ->assertMissing('@booking-summary-temporary-account');
    expect(Patient::query()->where('name', 'Wati Lestari')->sole()->account_user_id)->toBeNull();
    $page->click('@booking-summary-register-another')->assertMissing(WALK_IN_SHEET);

    // "Batal" dari form pasien baru kembali ke pencarian.
    walkInNewPatient($page, 'Pasien tanpa akun');
    $page->click('@walk-in-new-cancel')->assertPresent('#walk-in-search')->assertMissing('#walk-in-name');

    // Akun keluarga: cari akun → pilih → nama + hubungan (default "Lainnya", opsi dari props server).
    walkInNewPatient($page, 'Tambah ke akun keluarga');
    $page->assertSeeIn('label[for="walk-in-account-search"]', 'Cari akun keluarga')
        ->assertAttribute('#walk-in-account-search', 'placeholder', 'Nama atau nomor HP pemilik akun');
    $page->type('#walk-in-account-search', 'Tidakada')->click('@walk-in-account-search-submit')
        ->assertSeeIn('@walk-in-account-empty', 'Akun tidak ditemukan.');
    $page->type('#walk-in-account-search', 'Hendra')->click('@walk-in-account-search-submit')
        ->assertSeeIn("@walk-in-account-{$owner->id}", 'Hendra Gunawan')
        ->assertSeeIn("@walk-in-account-{$owner->id}", '6281311112222')
        ->click("@walk-in-account-{$owner->id}")
        ->assertSeeIn('@walk-in-selected-account', 'Hendra Gunawan')
        ->assertSeeIn('#walk-in-relationship', 'Lainnya');
    $page->type('#walk-in-name', 'Rafi Gunawan')
        ->click('#walk-in-relationship')->click('[role="option"]:has-text("Anak")');
    $page->click("@session-card-{$session->id}")->click('#booking-identity-verified')->click('@booking-submit')
        ->assertSeeIn(WALK_IN_SHEET.' dl', 'Rafi Gunawan');

    $child = Patient::query()->where('name', 'Rafi Gunawan')->sole();
    expect($child->account_user_id)->toBe($owner->id)
        ->and($child->relationship_to_account)->toBe(FamilyRelationship::Child)
        ->and(Appointment::query()->where('patient_id', $child->id)->sole()->status)->toBe(AppointmentStatus::Registered);
});

it('BOOK-04, BOOK-18, DL-42, design/05 §4 [D-129 butir 2f]: kuota penuh → alert + tombol sesi alternatif; klik memilih sesi itu dan pendaftaran berhasil', function () {
    [, $practice, $patient] = walkInFixture();
    $session = walkInSession($practice, '08:00', ['capacity' => 1]);
    $alternative = walkInSession($practice, '09:00', ['capacity' => 3], days: 2);

    $page = walkInPage();
    walkInSelectPatient($page, $patient);
    $page->click("@session-card-{$session->id}")->click('#booking-identity-verified');

    // Kuota habis saat petugas masih mengisi: server tetap memutuskan [DL-35].
    Appointment::factory()->registered()->create(['appointment_session_id' => $session->id, 'queue_number' => 1]);
    $page->click('@booking-submit');

    $page->assertSeeIn(WALK_IN_DETAIL.' [role="alert"]', 'Kuota sesi ini sudah penuh. Silakan pilih sesi lain.')
        ->assertSeeIn('@walk-in-alternatives', 'Sesi lain yang masih tersedia')
        ->assertSeeIn("@walk-in-alternative-{$alternative->id}", CarbonImmutable::parse(walkInDate(2), 'Asia/Jakarta')->locale('id')->isoFormat('ddd D MMM').' · 09.00–13.00 WIB')
        ->assertSeeIn("@walk-in-alternative-{$alternative->id}", '3 sisa')
        ->assertScript(walkInSubmitDisabled(), true)
        ->assertMissing('[data-sonner-toast]');
    expect(Appointment::query()->where('patient_id', $patient->id)->exists())->toBeFalse();

    $page->click("@walk-in-alternative-{$alternative->id}")
        ->assertAttribute("@session-card-{$alternative->id}", 'aria-checked', 'true')
        ->assertMissing(WALK_IN_DETAIL.' [role="alert"]')
        ->assertSeeIn('@walk-in-selected-patient', 'Siti Aminah')
        ->assertScript(walkInSubmitDisabled(), false);
    expect($page->script('() => new URL(location.href).searchParams.get("date")'))->toBe(walkInDate(2));

    $page->click('@booking-submit')->assertSeeIn(WALK_IN_SHEET, 'Pasien terdaftar');
    expect(Appointment::query()->where('patient_id', $patient->id)->sole()->appointment_session_id)->toBe($alternative->id);
});

it('design/05 §3.3/§4 [D-129 butir 2f]: tanpa sesi alternatif → kalimat jalan keluar; pasien sudah terdaftar → kartu bertanda dan alert', function () {
    [, $practice, $patient] = walkInFixture();
    $full = walkInSession($practice, '08:00', ['capacity' => 1]);
    $registered = walkInSession($practice, '16:00');
    Appointment::factory()->registered()->create(['appointment_session_id' => $registered->id, 'patient_id' => $patient->id, 'queue_number' => 1]);

    // Kartu "sudah terdaftar" tidak bisa dipilih (design/05 §3.3): sesi dipilih dulu, lalu pasien dipilih.
    $page = walkInPage();
    $page->click("@session-card-{$registered->id}")->assertAttribute("@session-card-{$registered->id}", 'aria-checked', 'true');
    walkInSelectPatient($page, $patient);

    $page->assertSeeIn("@session-card-{$registered->id}", 'Siti Aminah sudah terdaftar di sesi ini')
        ->assertSeeIn(WALK_IN_DETAIL.' [role="alert"]', 'Siti Aminah sudah terdaftar di sesi ini (Terdaftar)')
        ->assertSeeIn('@booking-submit-reason', 'Pilih sesi lain atau ganti pasien dulu');

    $page->click("@session-card-{$full->id}")->click('#booking-identity-verified');
    Appointment::factory()->registered()->create(['appointment_session_id' => $full->id, 'queue_number' => 1]);
    $page->click('@booking-submit')
        ->assertSeeIn(WALK_IN_DETAIL.' [role="alert"]', 'Kuota sesi ini sudah penuh. Silakan pilih sesi lain.')
        ->assertSeeIn(WALK_IN_DETAIL.' [role="alert"]', 'Belum ada sesi lain dengan kuota untuk dokter ini. Coba pilih dokter atau tanggal lain.');
});

it('design/05 §4 [D-118 butir 5, D-129 butir 2h]: gagal jaringan → toast error tetap, isian pasien baru tidak hilang', function () {
    [, $practice] = walkInFixture();
    $session = walkInSession($practice, '08:00');

    $page = walkInPage();
    walkInNewPatient($page, 'Pasien tanpa akun');
    $page->type('#walk-in-name', 'Wati Lestari')->type('#walk-in-phone', '081377778888')
        ->click("@session-card-{$session->id}")->click('#booking-identity-verified');
    $page->script(<<<'JS'
        () => {
            const open = XMLHttpRequest.prototype.open;
            const send = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.open = function (method, ...rest) {
                this.__method = method;
                return open.call(this, method, ...rest);
            };
            XMLHttpRequest.prototype.send = function (...args) {
                if (String(this.__method).toUpperCase() === 'POST') {
                    setTimeout(() => this.dispatchEvent(new ProgressEvent('error')), 0);
                    return;
                }
                return send.apply(this, args);
            };
        }
        JS);
    $page->click('@booking-submit');

    $page->assertSeeIn('[data-sonner-toast]', 'Gagal mengirim pendaftaran. Periksa koneksi lalu coba lagi.')
        ->assertValue('#walk-in-name', 'Wati Lestari')
        ->assertValue('#walk-in-phone', '081377778888')
        ->assertAttribute("@session-card-{$session->id}", 'aria-checked', 'true')
        ->assertScript(walkInSubmitDisabled(), false);
    expect(Patient::query()->where('name', 'Wati Lestari')->exists())->toBeFalse();
});

it('08-testing §5A, design/05 §9, design/07 §5, D-114: alur keyboard saja — cari, pilih pasien, sesi, centang, "Daftarkan pasien", sheet, Esc', function () {
    [, $practice, $patient] = walkInFixture();
    $session = walkInSession($practice, '08:00');

    $page = walkInPage();

    // Kolom cari: fokus terlihat, Enter mencari.
    $page->script("() => document.getElementById('walk-in-search').focus()");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->type('#walk-in-search', 'Siti')->keys('#walk-in-search', ['Enter'])
        ->assertSeeIn("@walk-in-result-{$patient->id}", 'Siti Aminah');

    // Tab ke tombol hasil (setelah "Cari"; "Pasien baru" berada di bawah daftar hasil), Enter memilih.
    // `keys()` dengan beberapa tombol = kombinasi, jadi Tab ditekan satu per satu.
    $page->keys('#walk-in-search', ['Tab'])->assertScript('document.activeElement.dataset.test', 'walk-in-search-submit');
    $page->keys('@walk-in-search-submit', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', "walk-in-result-{$patient->id}")
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys("@walk-in-result-{$patient->id}", ['Enter'])
        ->assertSeeIn('@walk-in-selected-patient', 'Siti Aminah');

    // Sesi: Spasi memilih; checkbox: Spasi mencentang; Tab ke "Daftarkan pasien".
    $page->script("() => document.querySelector('[data-test=\"session-card-{$session->id}\"]').focus()");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys("@session-card-{$session->id}", ['Space'])
        ->assertAttribute("@session-card-{$session->id}", 'aria-checked', 'true');
    $page->script("() => document.getElementById('booking-identity-verified').focus()");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('#booking-identity-verified', ['Space'])
        ->assertAttribute('#booking-identity-verified', 'aria-checked', 'true');
    $page->keys('#booking-identity-verified', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'booking-submit')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@booking-submit', ['Enter']);

    // Sheet: fokus ke judul; Tab berurutan di dalam sheet dengan cincin fokus; Esc menutup → fokus ke area tombol.
    $page->assertSeeIn(WALK_IN_SHEET, 'Pasien terdaftar')
        ->assertScript('document.activeElement.dataset.test', 'booking-summary-title');
    $page->keys('html > body', ['Tab'])
        ->assertScript('document.activeElement.textContent', 'Daftarkan pasien lain')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('html > body', ['Tab'])
        ->assertScript('document.activeElement.textContent', 'Selesai')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('html > body', ['Escape'])
        ->assertMissing(WALK_IN_SHEET)
        ->assertScript("['booking-submit', 'booking-submit-reason'].includes(document.activeElement.dataset.test)", true);
});

it('NFR-01, design/03 §6, design/05 §2/§7: dua panel ≥1024px, satu kolom + tombol menempel di bawah <1024px, tanpa scroll horizontal', function () {
    [, $practice, $patient] = walkInFixture();
    $session = walkInSession($practice, '08:00');

    $page = visit('/staff/walk-in/create?date='.walkInDate().'&patient_id='.$patient->id);

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->click("@session-card-{$session->id}")
            ->assertSeeIn('@booking-submit', 'Daftarkan pasien');

        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="booking-submit"]\').getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}");

        $picker = $page->script("() => { const r = document.querySelector('".WALK_IN_PICKER."').getBoundingClientRect(); return [Math.round(r.left), Math.round(r.right), Math.round(r.top)]; }");
        $detail = $page->script("() => { const r = document.querySelector('".WALK_IN_DETAIL."').getBoundingClientRect(); return [Math.round(r.left), Math.round(r.width), Math.round(r.top)]; }");

        if ($width >= 1024) {
            // design/05 §2: kolom `1fr 380px` berjarak 16px, panel kanan menempel; cari pasien di panel kanan (§3.4).
            expect($detail[1])->toBe(380, "lebar {$width}")
                ->and($detail[0] - $picker[1])->toBe(16, "lebar {$width}")
                ->and($page->script("() => getComputedStyle(document.querySelector('".WALK_IN_DETAIL."')).position"))->toBe('sticky', "lebar {$width}")
                ->and($page->script("() => document.querySelector('".WALK_IN_DETAIL."').contains(document.querySelector('".WALK_IN_PATIENT."'))"))->toBeTrue("lebar {$width}");
        } else {
            // design/05 §7: pilih pasien paling atas, lalu sesi, lalu detail; tombol menempel di bawah layar (petugas
            // tanpa bottom nav) dengan ringkasan pilihan 12px di atasnya.
            expect($page->script("() => document.querySelector('".WALK_IN_PATIENT."').getBoundingClientRect().top < document.querySelector('".WALK_IN_PICKER."').getBoundingClientRect().top"))->toBeTrue("lebar {$width}")
                ->and($picker[2])->toBeLessThan($detail[2], "lebar {$width}")
                ->and($page->script("() => Math.round(document.querySelector('[data-test=\"booking-submit-bar\"]').getBoundingClientRect().bottom)"))
                ->toBe(900, "lebar {$width}")
                ->and($page->script("() => getComputedStyle(document.querySelector('[data-test=\"booking-submit-bar\"]')).position"))->toBeIn(['sticky', 'fixed'], "lebar {$width}")
                ->and($page->script("() => document.querySelector('[data-test=\"booking-selection-summary\"]').textContent"))->toBe(
                    CarbonImmutable::parse(walkInDate(), 'Asia/Jakarta')->locale('id')->isoFormat('ddd D MMM').' · 08.00–12.00 · drg. Rina Wijaya',
                    "lebar {$width}",
                );
        }
    }
});
