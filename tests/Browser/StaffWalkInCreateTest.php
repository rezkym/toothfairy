<?php

use App\Enums\AppointmentStatus;
use App\Enums\FamilyRelationship;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;

require_once __DIR__.'/DateFieldHelpers.php';

/**
 * BOOK-18, domains/04-booking/spec.md §4.8, domains/04-booking/ui.md §1 (pendaftaran walk-in), D-15; halaman `staff/walk-in/create` (domains/04-booking/ui.md §2.1) varian petugas
 * domains/04-booking/ui.md §2.1, §3.4, §4, §5, §6, design/06-accessibility.md §Tabel, kontrol, dan pemilih tanggal; pesan akun sementara 04-security-privacy.md §Sandi awal bersama butir 5; teks dan pola D-129. Kontrak HTTP
 * (props, JSON pencarian, 422, flash) sudah dibuktikan `tests/Feature/Appointments/WalkInTest.php`, isi sheet & checklist
 * per elemen di Vitest `booking-summary-sheet.test.tsx`/`booking-checklist.test.tsx`: tidak diulang di sini (06-testing-pola-browser.md §Kapan Browser dipakai [D-111]).
 * Isi halaman (judul, h1, kalimat, checklist, alasan tombol nonaktif, kartu terdaftar, mode ubah jadwal) oleh Vitest halaman
 * `pages/staff/walk-in/create.test.tsx` [D-402]. Waktu nyata: browser tidak memakai travelTo, jadi sesi dibuat untuk esok hari lokal cabang.
 */
const WALK_IN_DETAIL = '[data-test="booking-detail"]';

const WALK_IN_PICKER = '[data-test="booking-picker"]';

const WALK_IN_PATIENT = '[data-test="walk-in-patient"]';

const WALK_IN_SHEET = '[role="dialog"]';

/**
 * Asisten "Rina Wijaya" (D-266: dokter tidak mendaftarkan walk-in) untuk dokter drg. Rina Wijaya di Cabang Utama WIB, sudah
 * login; pasien "Siti Aminah" ada di klinik. [Lama: akun login = dokter "Rina Wijaya" → baru: asisten dokter, D-266/D-267 a.]
 */
function walkInFixture(): array
{
    $doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $doctorUser->doctor->update(['display_name' => 'drg. Rina Wijaya']);
    $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    $practice = DoctorBranch::factory()->create(['doctor_id' => $doctorUser->doctor->id, 'branch_id' => $branch->id]);
    $staff = User::factory()->assistantOf($doctorUser->doctor, $branch)->withCurrentConsent()->create(['name' => 'Rina Wijaya']);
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

it('BOOK-18, domains/04-booking/spec.md §4.8 (dulu Q61), domains/04-booking/ui.md §3.4, design/06-accessibility.md §Tabel, kontrol, dan pemilih tanggal [D-129 butir 1B/2h]: pasien lama → sheet "Pasien terdaftar" dengan nomor antrean dan antrean sesi; "Daftarkan pasien lain" membersihkan pilihan', function () {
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

    // Hanya baris baru yang disorot + badge "Baru" (domains/04-booking/ui.md §3.4).
    expect($page->script("() => [...document.querySelectorAll('[aria-labelledby=\"booking-summary-queue-title\"] li')].map((li) => [li.textContent.includes('Baru'), li.className.includes('bg-primary-soft')])"))
        ->toBe([[false, false], [true, true]]);

    // Keputusan USER 11 Nov 2026 (D-144): badge "Baru" = isian pink muda (--brand-pink-soft) + teks gelap (--foreground),
    // terlihat di atas latar baris teal muda (--primary-soft); latar baris tidak berubah.
    expect($page->script(<<<'JS'
        () => {
            const colorOf = (cls, prop) => {
                const probe = document.createElement('span');
                probe.className = cls;
                document.body.append(probe);
                const value = getComputedStyle(probe)[prop];
                probe.remove();

                return value;
            };
            const badge = document.querySelector('[data-test="booking-summary-queue-new"]');
            const row = badge.closest('li');

            return [
                getComputedStyle(badge).backgroundColor === colorOf('bg-brand-pink-soft', 'backgroundColor'),
                getComputedStyle(badge).color === colorOf('text-foreground', 'color'),
                getComputedStyle(row).backgroundColor === colorOf('bg-primary-soft', 'backgroundColor'),
                getComputedStyle(badge).backgroundColor !== getComputedStyle(row).backgroundColor,
            ];
        }
        JS))->toBe([true, true, true, true]);

    $page->click('@booking-summary-register-another')
        ->assertMissing(WALK_IN_SHEET)
        ->assertMissing('@walk-in-selected-patient')
        ->assertSeeIn('@booking-submit-reason', 'Pilih pasien dulu')
        ->assertAttribute("@session-card-{$session->id}", 'aria-checked', 'false')
        ->assertAttribute('#booking-identity-verified', 'aria-checked', 'false');
    expect($page->script('() => new URL(location.href).searchParams.get("patient_id")'))->toBeNull();
});

it('04-security-privacy.md §Sandi awal bersama butir 5, AUTH-08, domains/04-booking/spec.md §4.8 [D-129 butir 2c/2g]: "Buat akun sementara" → sheet menampilkan pesan wajib ganti password', function () {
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

it('domains/04-booking/spec.md §4.8, AUTH-09 [D-129 butir 2c/2d]: "Pasien tanpa akun" dan "Tambah ke akun keluarga" mendaftarkan pasien baru; "Batal" kembali ke pencarian', function () {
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
        ->assertSeeIn("@walk-in-account-{$owner->id}", '0813 1111 2222')
        ->click("@walk-in-account-{$owner->id}")
        ->assertSeeIn('@walk-in-selected-account', 'Hendra Gunawan')
        ->assertSeeIn('@walk-in-selected-account', '0813 1111 2222')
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

it('BOOK-04, BOOK-18, DL-42, domains/04-booking/ui.md §2.1, §4.1 [D-129 butir 2f]: kuota penuh → alert + tombol sesi alternatif; klik memilih sesi itu dan pendaftaran berhasil', function () {
    [, $practice, $patient] = walkInFixture();
    $session = walkInSession($practice, '08:00', ['capacity' => 1]);

    $page = walkInPage();
    walkInSelectPatient($page, $patient);
    $page->click("@session-card-{$session->id}")->click('#booking-identity-verified');

    // Kuota habis saat petugas masih mengisi: server tetap memutuskan [DL-35].
    Appointment::factory()->registered()->create(['appointment_session_id' => $session->id, 'queue_number' => 1]);
    $page->click('@booking-submit');

    // Belum ada sesi lain berkuota: alert memuat pesan 422 server dan kalimat jalan keluar, tanpa daftar alternatif (domains/04-booking/ui.md §4.1, "Tidak ada sesi alternatif").
    $page->assertSeeIn(WALK_IN_DETAIL.' [role="alert"]', 'Kuota sesi ini sudah penuh. Silakan pilih sesi lain.')
        ->assertSeeIn(WALK_IN_DETAIL.' [role="alert"]', 'Belum ada sesi lain dengan kuota untuk dokter ini. Coba pilih dokter atau tanggal lain.')
        ->assertScript('document.querySelector(\'[data-test="walk-in-alternatives"]\') === null', true)
        ->assertScript(walkInSubmitDisabled(), true)
        ->assertMissing('[data-sonner-toast]');
    expect(Appointment::query()->where('patient_id', $patient->id)->exists())->toBeFalse();

    // Sesi penuh tidak bisa dipilih lagi. Sesudah itu dokter membuka sesi lain berkuota (besok) dan satu sesi hari ini yang kuotanya
    // habis saat petugas mengisi; kirim ke sesi hari ini itu kini menawarkan sesi besok. Muat ulang: pasien terbawa lewat patient_id di URL.
    $alternative = walkInSession($practice, '09:00', ['capacity' => 3], days: 2);
    $second = walkInSession($practice, '10:00', ['capacity' => 1]);
    $page->refresh();
    $page->assertSeeIn('@walk-in-selected-patient', 'Siti Aminah')
        ->click("@session-card-{$second->id}")->click('#booking-identity-verified');
    Appointment::factory()->registered()->create(['appointment_session_id' => $second->id, 'queue_number' => 1]);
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

it('domains/04-booking/ui.md §4.1 [D-118 butir 5, D-129 butir 2h]: gagal jaringan → toast error tetap, isian pasien baru tidak hilang', function () {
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

it('domains/04-booking/tests.md §2, design/06-accessibility.md §Fokus keyboard, §Tabel, kontrol, dan pemilih tanggal, D-114: alur keyboard saja — cari, pilih pasien, sesi, centang, "Daftarkan pasien", sheet, Esc', function () {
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

it('NFR-01, design/03-layout-navigation.md §6, domains/04-booking/ui.md §2.1, §6: dua panel ≥1024px, satu kolom + tombol menempel di bawah <1024px, tanpa scroll horizontal', function () {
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
            // domains/04-booking/ui.md §2.1: kolom `1fr 380px` berjarak 16px, panel kanan menempel; cari pasien di panel kanan (§2.6).
            expect($detail[1])->toBe(380, "lebar {$width}")
                ->and($detail[0] - $picker[1])->toBe(16, "lebar {$width}")
                ->and($page->script("() => getComputedStyle(document.querySelector('".WALK_IN_DETAIL."')).position"))->toBe('sticky', "lebar {$width}")
                ->and($page->script("() => document.querySelector('".WALK_IN_DETAIL."').contains(document.querySelector('".WALK_IN_PATIENT."'))"))->toBeTrue("lebar {$width}");
        } else {
            // domains/04-booking/ui.md §6: pilih pasien paling atas, lalu sesi, lalu detail; tombol menempel di bawah layar (petugas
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

/*
 * Mode ubah jadwal petugas (MT-T4.7-02): domains/04-booking/ui.md §2.1 (pasien terkunci, dokter/cabang terisi, kartu "Jadwal saat ini",
 * dialog konfirmasi "Pindahkan … ke …?" [D-35]), design/04-components/05-overlays-feedback.md §1, kontrak GET/POST D-131 (domains/04-booking/backend.md §1, §2, kuota
 * penuh pola D-128), teks D-143. Props/422/scope sudah dibuktikan Feature MT-T4.7-01; di sini hanya yang butuh browser.
 */
const RESCHEDULE_DIALOG = '[data-test="reschedule-confirm-dialog"]';

/** "Siti Aminah" terdaftar (nomor 1) di sesi esok 08.00; sesi tujuan esok 16.00. */
function walkInRescheduleFixture(array $target = []): array
{
    [, $practice, $patient] = walkInFixture();
    $old = walkInSession($practice, '08:00');
    $appointment = Appointment::factory()->registered()->create([
        'patient_id' => $patient->id, 'appointment_session_id' => $old->id, 'queue_number' => 1, 'sort_order' => 1,
    ]);

    return [$practice, $patient, $appointment, $old, walkInSession($practice, '16:00', $target)];
}

function walkInReschedulePage(Appointment $appointment, int $width = 1440, int $height = 900): mixed
{
    return visit("/staff/walk-in/create?reschedule_appointment_id={$appointment->id}")->resize($width, $height)->refresh()->assertNoJavaScriptErrors();
}

/** "Sel 10 Nov" sesi esok (domains/04-booking/ui.md §2.1). */
function walkInShortDate(int $days = 1): string
{
    return CarbonImmutable::parse(walkInDate($days), 'Asia/Jakarta')->locale('id')->isoFormat('ddd D MMM');
}

it('BOOK-10, domains/04-booking/spec.md §4.7 (dulu Q61), D-35, design/04-components/05-overlays-feedback.md §1, D-143 butir 6/7: "Ubah jadwal" → dialog pindah (fokus "Kembali", Esc tanpa perubahan) → konfirmasi → sheet "Jadwal dipindahkan"; jadwal lama dibatalkan', function () {
    [, $patient, $appointment, , $target] = walkInRescheduleFixture();

    $page = walkInReschedulePage($appointment)
        ->click("@session-card-{$target->id}")
        ->click('#booking-identity-verified');
    // Keyboard (D-114): fokus ke "Ubah jadwal", Enter membuka dialog.
    $page->script('() => document.querySelector(\'[data-test="booking-submit"]\').focus()');
    $page->keys('@booking-submit', ['Enter'])
        ->assertPresent(RESCHEDULE_DIALOG)
        ->assertSeeIn(RESCHEDULE_DIALOG, 'Pindahkan Siti Aminah ke '.walkInShortDate().' 16.00?')
        ->assertSeeIn(RESCHEDULE_DIALOG, "Jadwal lama {$appointment->reference_number} langsung dibatalkan dan pasien mendapat nomor antrean baru.")
        ->assertSeeIn('@reschedule-confirm-back', 'Kembali')
        ->assertSeeIn('@reschedule-confirm-submit', 'Ubah jadwal')
        ->assertScript('document.activeElement.dataset.test', 'reschedule-confirm-back')
        ->assertSeeIn(RESCHEDULE_DIALOG.' label', 'Alasan pindah jadwal')
        ->assertScript('document.querySelector(\'[data-test="reschedule-confirm-submit"]\').disabled', true)
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->assertScript('document.querySelector(\'[data-test="reschedule-confirm-dialog"]\').getAnimations().length === 0', true)
        ->keys(RESCHEDULE_DIALOG, ['Escape'])
        ->assertMissing(RESCHEDULE_DIALOG)
        ->assertScript('document.activeElement.dataset.test', 'booking-submit');
    expect(Appointment::query()->where('rescheduled_from_appointment_id', $appointment->id)->exists())->toBeFalse();

    // D-434: tombol "Ubah jadwal" baru aktif setelah alasan diisi.
    $page->click('@booking-submit')->type('#reason', 'Dokter berhalangan')
        ->assertScript('document.querySelector(\'[data-test="reschedule-confirm-submit"]\').disabled', false)
        ->click('@reschedule-confirm-submit')
        ->assertMissing(RESCHEDULE_DIALOG)
        ->assertSeeIn(WALK_IN_SHEET, 'Jadwal dipindahkan')
        ->assertScript('document.activeElement.dataset.test', 'booking-summary-title')
        ->assertSeeIn(WALK_IN_SHEET, 'Dipindahkan oleh Rina Wijaya')
        ->assertSeeIn('@booking-summary-queue-number', '1')
        ->assertMissing('[data-sonner-toast]');

    $replacement = Appointment::query()->where('rescheduled_from_appointment_id', $appointment->id)->sole();
    expect($replacement->status)->toBe(AppointmentStatus::Registered)
        ->and($replacement->appointment_session_id)->toBe($target->id)
        ->and($replacement->patient_id)->toBe($patient->id)
        ->and($appointment->fresh()->status)->toBe(AppointmentStatus::Cancelled);
    expect(AppointmentEvent::query()->where('appointment_id', $appointment->id)->where('to_status', AppointmentStatus::Cancelled)->sole()->reason)
        ->toBe("Dipindahkan ke {$replacement->reference_number}: Dokter berhalangan");
});

it('D-434, domains/04-booking/spec.md §4.7 butir 4: server menolak alasan kosong → dialog tetap terbuka, galat "alasan" di bawah kolom, jadwal lama tetap', function () {
    [, , $appointment, , $target] = walkInRescheduleFixture();

    $page = walkInReschedulePage($appointment)
        ->click("@session-card-{$target->id}")
        ->click('#booking-identity-verified')
        ->click('@booking-submit')
        // D-847: "Jangan kirim" agar kolom alasan tanpa petunjuk WhatsApp (D-845); jalur Kirim diuji Vitest `reschedule-confirm-dialog`.
        ->click('@whatsapp-skip')
        ->type('#reason', 'Dokter berhalangan');
    // Menyimulasikan klien lama yang mengirim alasan kosong: isi body diganti spasi sebelum terkirim.
    $page->script(<<<'JS'
        () => {
            const send = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.send = function (body) {
                return send.call(this, typeof body === 'string' ? body.replace(/"reason":"[^"]*"/, '"reason":"   "') : body);
            };
        }
        JS);
    $page->click('@reschedule-confirm-submit')
        ->assertPresent(RESCHEDULE_DIALOG)
        ->assertSeeIn('#reason-error', 'alasan')
        ->assertAttribute('#reason', 'aria-invalid', 'true')
        ->assertAttribute('#reason', 'aria-describedby', 'reason-error')
        ->assertMissing('@booking-summary-title');
    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Registered)
        ->and(Appointment::query()->where('rescheduled_from_appointment_id', $appointment->id)->exists())->toBeFalse();
});

it('BOOK-04, DL-42, D-128, D-143 butir 6: kuota penuh saat konfirmasi → dialog tertutup, alert + sesi alternatif di panel, tanpa toast, jadwal lama tetap', function () {
    [$practice, , $appointment, , $target] = walkInRescheduleFixture(['capacity' => 1]);
    $alternative = walkInSession($practice, '09:00', ['capacity' => 3], days: 2);

    $page = walkInReschedulePage($appointment)
        ->click("@session-card-{$target->id}")
        ->click('#booking-identity-verified')
        ->click('@booking-submit')
        ->assertPresent(RESCHEDULE_DIALOG);

    Appointment::factory()->registered()->create(['appointment_session_id' => $target->id, 'queue_number' => 1]);
    $page->type('#reason', 'Dokter berhalangan')->click('@reschedule-confirm-submit')
        ->assertMissing(RESCHEDULE_DIALOG)
        ->assertSeeIn(WALK_IN_DETAIL.' [role="alert"]', 'Kuota sesi ini sudah penuh. Silakan pilih sesi lain.')
        ->assertSeeIn("@walk-in-alternative-{$alternative->id}", '3 sisa')
        ->assertMissing(WALK_IN_SHEET)
        ->assertMissing('[data-sonner-toast]');
    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Registered)
        ->and(Appointment::query()->where('rescheduled_from_appointment_id', $appointment->id)->exists())->toBeFalse();
});

it('NFR-01, design/03-layout-navigation.md §6, design/04-components/05-overlays-feedback.md §1, domains/04-booking/ui.md §2.1, §6 K1: mode ubah jadwal 390/768/1440 — tanpa scroll horizontal, satu h1, kartu jadwal saat ini di atas, dialog muat ≤480px, tombol dialog 44/40px', function () {
    [, , $appointment, , $target] = walkInRescheduleFixture();
    $appointment->patient->update(['name' => 'Muhammad Abdurrahman Al-Fatih Prasetyo Wicaksono Nugraha Santoso']);

    $measure = <<<'JS'
        () => {
            const box = (selector) => document.querySelector(selector).getBoundingClientRect();
            const dialog = document.querySelector('[data-test="reschedule-confirm-dialog"]');
            const dialogRect = dialog ? dialog.getBoundingClientRect() : null;

            return {
                overflow: document.documentElement.scrollWidth > window.innerWidth,
                h1Visible: [...document.querySelectorAll('h1')].filter((h) => h.offsetParent !== null).length,
                currentAbovePicker: box('[data-test="reschedule-current"]').top < box('[data-test="booking-picker"]').top,
                clipped: [...document.querySelectorAll('main [data-test]')].filter((el) => el.scrollWidth > el.clientWidth + 1).length,
                dialogInside: dialogRect === null ? null : dialogRect.left >= 0 && dialogRect.right <= window.innerWidth && dialogRect.top >= 0 && dialogRect.bottom <= window.innerHeight,
                dialogWidth: dialogRect === null ? null : Math.round(dialogRect.width),
                buttonHeights: dialog ? [Math.round(box('[data-test="reschedule-confirm-back"]').height), Math.round(box('[data-test="reschedule-confirm-submit"]').height)] : null,
                dialogClipped: dialog ? [...dialog.querySelectorAll('h2, p, button')].filter((el) => el.scrollWidth > el.clientWidth + 1).length : null,
            };
        }
        JS;

    $page = null;
    foreach ([390, 768, 1440] as $width) {
        $phone = $width < 768;
        $page = ($page ?? visit("/staff/walk-in/create?reschedule_appointment_id={$appointment->id}"))->resize($width, 700)->refresh()->assertNoJavaScriptErrors()
            ->click("@session-card-{$target->id}")->click('#booking-identity-verified');
        $m = $page->script($measure);

        expect($m['overflow'])->toBeFalse("lebar {$width}: tanpa scroll horizontal")
            ->and($m['h1Visible'])->toBe(1, "lebar {$width}: satu h1")
            ->and($m['currentAbovePicker'])->toBeTrue("lebar {$width}: kartu jadwal saat ini di atas")
            ->and($m['clipped'])->toBe(0, "lebar {$width}: tidak ada teks terpotong");

        $page->click('@booking-submit')->assertPresent(RESCHEDULE_DIALOG)
            ->assertScript('document.querySelector(\'[data-test="reschedule-confirm-dialog"]\').getAnimations().length === 0', true);
        $m = $page->script($measure);

        expect($m['overflow'])->toBeFalse("lebar {$width}: dialog tanpa scroll horizontal")
            ->and($m['dialogInside'])->toBeTrue("lebar {$width}: dialog di dalam layar")
            ->and($m['dialogWidth'])->toBeLessThanOrEqual(480, "lebar {$width}: dialog maks 480px")
            ->and($m['buttonHeights'])->toBe($phone ? [44, 44] : [40, 40], "lebar {$width}: tinggi tombol dialog")
            ->and($m['dialogClipped'])->toBe(0, "lebar {$width}: tidak ada teks dialog terpotong");
    }
});

const SIMILAR_DIALOG = '[data-test="similar-patients-dialog"]';

/** Isi "Pasien tanpa akun" yang nama dan tanggal lahirnya sama dengan pasien lama, pilih sesi, centang, lalu kirim. */
function walkInSubmitSimilar(mixed $page, AppointmentSession $session): void
{
    walkInNewPatient($page, 'Pasien tanpa akun');
    $page->type('#walk-in-name', 'Budi Santoso')->type('#walk-in-phone', '081399990000');
    pickDate($page, '#walk-in-birth-date', '1980-05-02');
    $page->click("@session-card-{$session->id}")->click('#booking-identity-verified')->click('@booking-submit')
        ->assertPresent(SIMILAR_DIALOG)
        ->assertScript('document.querySelector(\''.SIMILAR_DIALOG.'\').getAnimations().length === 0', true);
}

it('B1, D-493, D-665, design/06-accessibility.md §Fokus keyboard: pasien mirip → dialog → "Pakai data ini" lewat keyboard mendaftarkan pasien lama', function () {
    [, $practice] = walkInFixture();
    $session = walkInSession($practice, '08:00');
    $budi = Patient::factory()->create(['name' => 'Budi Santoso', 'phone' => '6281211112222', 'birth_date' => '1980-05-02']);
    $count = Patient::query()->count();

    $page = walkInPage();
    walkInSubmitSimilar($page, $session);
    $page->assertSeeIn(SIMILAR_DIALOG, 'Kemungkinan pasien yang sama')
        ->assertSeeIn("@similar-patient-{$budi->id}", $budi->medical_record_number)
        ->assertSeeIn("@similar-patient-{$budi->id}", '0812 1111 2222')
        ->assertScript('document.activeElement.textContent', 'Kembali');

    // Esc menutup tanpa mengirim; isian tetap dan fokus kembali ke tombol kirim.
    $page->keys(SIMILAR_DIALOG, ['Escape'])->assertMissing(SIMILAR_DIALOG)
        ->assertSeeIn('#walk-in-birth-date', '2 Mei 1980')
        ->assertScript('document.activeElement.dataset.test', 'booking-submit');
    expect(Patient::query()->count())->toBe($count);

    $page->keys('@booking-submit', ['Enter'])->assertPresent(SIMILAR_DIALOG)
        ->assertScript('document.activeElement.textContent', 'Kembali')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys('html > body', ['Shift+Tab'])
        ->assertScript('document.activeElement.textContent', 'Pakai data ini')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys(SIMILAR_DIALOG.' li button', ['Enter'])
        ->assertMissing(SIMILAR_DIALOG)
        ->assertSeeIn('@walk-in-selected-patient', $budi->medical_record_number)
        ->assertAttribute('#booking-identity-verified', 'aria-checked', 'false');

    $page->click('#booking-identity-verified')->click('@booking-submit')->assertSeeIn(WALK_IN_SHEET, 'Pasien terdaftar');
    expect(Appointment::query()->sole()->patient_id)->toBe($budi->id)
        ->and(Patient::query()->count())->toBe($count);
});

it('B1, NFR-01, design/04-components/05-overlays-feedback.md §1: dialog pasien mirip 390/768/1440 — di dalam layar, tanpa scroll horizontal, tinggi tombol sesuai', function () {
    [, $practice] = walkInFixture();
    $session = walkInSession($practice, '08:00');
    foreach (['Budi Santoso', 'Budi Santoso'] as $name) {
        Patient::factory()->create(['name' => $name, 'birth_date' => '1980-05-02', 'phone' => '6281211112222',
            'account_user_id' => User::factory()->create(['name' => 'Muhammad Abdurrahman Al-Fatih Prasetyo Wicaksono'])->id, 'relationship_to_account' => FamilyRelationship::Parent]);
    }

    $page = null;
    foreach ([390, 768, 1440] as $width) {
        $page = ($page ?? visit('/staff/walk-in/create?date='.walkInDate()))->resize($width, 700)->refresh()->assertNoJavaScriptErrors();
        walkInSubmitSimilar($page, $session);
        $m = $page->script(<<<'JS'
            () => {
                const dialog = document.querySelector('[data-test="similar-patients-dialog"]');
                const rect = dialog.getBoundingClientRect();

                return {
                    overflow: document.documentElement.scrollWidth > window.innerWidth,
                    inside: rect.left >= 0 && rect.right <= window.innerWidth && rect.top >= 0 && rect.bottom <= window.innerHeight,
                    width: Math.round(rect.width),
                    heights: [...dialog.querySelectorAll('[data-slot="button"]')].map((button) => Math.round(button.getBoundingClientRect().height)),
                    clipped: [...dialog.querySelectorAll('h2, p, button')].filter((el) => el.scrollWidth > el.clientWidth + 1).length,
                };
            }
            JS);

        expect($m['overflow'])->toBeFalse("lebar {$width}: tanpa scroll horizontal")
            ->and($m['inside'])->toBeTrue("lebar {$width}: dialog di dalam layar")
            ->and($m['width'])->toBeLessThanOrEqual(480, "lebar {$width}: dialog maks 480px")
            ->and($m['heights'])->toBe(array_fill(0, 4, $width < 768 ? 44 : 40), "lebar {$width}: tinggi tombol")
            ->and($m['clipped'])->toBe(0, "lebar {$width}: tidak ada teks terpotong");
    }
});
