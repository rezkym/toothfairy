<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\FollowUp;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordVisibility;
use App\Models\OdontogramEntry;
use App\Models\Patient;
use App\Models\ToothCondition;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * MED-07, MED-11, FILE-05, ODONTO-07, PRD §11.1 Riwayat kunjungan; halaman `patient/visits/index` dan `patient/visits/show`
 * (design/06 §3) — MT-T6.9-02, D-192: tab tautan `Kunjungan | Kontrol` (juga di `patient/follow-ups/index` [D-36]), chip
 * anggota keluarga, daftar baris, kosong; detail = kartu field terlihat saja, odontogram hanya-baca bila terlihat, lampiran
 * terlihat + "Unduh", jadwal kontrol; field tersembunyi dan catatan internal tidak ada di DOM (design/07 §6); menu "Riwayat"
 * sidebar desktop + bottom nav (design/03 §2.1/§3); keyboard D-114; K1 390/768/1440. Kontrak HTTP (izin, whitelist, filter
 * 404, urutan) sudah dibuktikan `tests/Feature/Patient/VisitHistoryPrivacyTest.php`; isi komponen per elemen di Vitest
 * `resources/js/components/visits-history/*.test.tsx`: tidak diulang di sini (08 §3 [D-111]).
 */
// D-289: wadah `patient-visits` kini `<table>` (dulu `<ul>`), baris `<tr>` dengan `data-test` lama `patient-visit-{id}`.
const VISIT_LIST = '[data-test="patient-visits"]';
const HISTORY_TABS = '[data-test="patient-history-tabs"]';
const MEMBER_CHIPS = '[data-test="family-member-chips"]';

/**
 * Pemilik "Budi Pemilik" + anak "Dodi Pemilik"; "drg. Rina Wijaya" di Cabang Utama (WIB). Kunjungan Budi 10 Nov 2036 10.00
 * WIB (catatan + odontogram + lampiran + kontrol) dan kunjungan Dodi 1 Okt 2036 09.00 WIB.
 */
function patientVisitsFixture(): array
{
    Storage::fake('medical');
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(['name' => 'Budi Pemilik']);
    test()->actingAs($owner);
    $self = Patient::query()->where('account_user_id', $owner->id)->sole();
    $child = Patient::factory()->create(['account_user_id' => $owner->id, 'name' => 'Dodi Pemilik']);
    $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    $doctor = Doctor::factory()->create(['display_name' => 'drg. Rina Wijaya']);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $visitFor = function (Patient $patient, string $startedAt) use ($session): Visit {
        $appointment = Appointment::factory()->create(['patient_id' => $patient->id, 'appointment_session_id' => $session->id]);

        return Visit::factory()->create(['appointment_id' => $appointment->id, 'started_at' => $startedAt]);
    };

    return [$owner, $self, $child, $visitFor($self, '2036-11-10 03:00:00'), $visitFor($child, '2036-10-01 02:00:00')];
}

/** Catatan medis kunjungan: Ringkasan terlihat (default), Diagnosis dan catatan internal tersembunyi; odontogram sesuai `$odontogramVisible`. */
function patientVisitRecord(Visit $visit, Patient $patient, bool $odontogramVisible): void
{
    $record = MedicalRecord::factory()->create([
        'visit_id' => $visit->id, 'summary' => 'Gigi geraham kiri berlubang.', 'recommendation' => 'Sikat gigi dua kali sehari.',
        'diagnosis' => 'Diagnosis rahasia fiktif', 'internal_note' => 'Catatan privat fiktif',
    ]);
    MedicalRecordVisibility::factory()->create(['medical_record_id' => $record->id, 'field_key' => 'odontogram', 'is_visible_to_patient' => $odontogramVisible]);
    $caries = ToothCondition::factory()->create(['label' => 'Karies (berlubang)', 'code' => 'caries', 'symbol' => null]);
    OdontogramEntry::factory()->create([
        'visit_id' => $visit->id, 'patient_id' => $patient->id, 'tooth_number' => 16, 'surface' => 'occlusal',
        'tooth_condition_id' => $caries->id, 'note' => 'Lubang dalam',
    ]);
    foreach (['Rontgen panoramik' => true, 'Foto rahasia' => false] as $name => $visible) {
        $visit->addMediaFromString("%PDF-1.4\n%%EOF\n")->usingName($name)->usingFileName(Str::random(40).'.pdf')
            ->withCustomProperties(['uploaded_by_user_id' => null, 'visible_to_patient' => $visible])
            ->toMediaCollection('medical_files');
    }
}

function patientVisitsPage(string $path = '/visits', int $width = 1440): mixed
{
    return visit($path)->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

it('MED-11, design/06 §3, design/03 §2.1/§7 [D-191 a, D-192 a/b/c/f], D-289: judul, h1, tab tautan Kunjungan aktif, chip anggota, baris tabel seluruh keluarga urut server; chip menyaring; baris membuka detail; menu "Riwayat" aktif', function () {
    [, $self, $child, $mine, $childVisit] = patientVisitsFixture();

    $page = patientVisitsPage()
        ->assertTitleContains('Riwayat kunjungan')
        ->assertScript("document.querySelector('main h1').textContent", 'Riwayat kunjungan')
        ->assertSeeIn(HISTORY_TABS.' a[aria-current="page"]', 'Kunjungan')
        ->assertAttribute(HISTORY_TABS.' a:not([aria-current])', 'href', '/follow-ups')
        ->assertSeeIn(MEMBER_CHIPS.' a[aria-current="page"]', 'Semua')
        ->assertSeeIn("@patient-visit-{$mine->id}", 'Budi Pemilik')
        ->assertSeeIn("@patient-visit-{$mine->id}", 'Senin, 10 November 2036')
        // D-289: dokter dan cabang kini dua sel (dulu satu baris "drg. Rina Wijaya · Cabang Utama").
        ->assertSeeIn("[data-test=\"patient-visit-{$mine->id}\"] td:nth-child(3)", 'drg. Rina Wijaya')
        ->assertSeeIn("[data-test=\"patient-visit-{$mine->id}\"] td:nth-child(4)", 'Cabang Utama')
        ->assertSeeIn("@patient-visit-{$childVisit->id}", 'Dodi Pemilik')
        ->assertSeeIn("@patient-visit-{$childVisit->id}", 'Rabu, 1 Oktober 2036')
        ->assertAttribute('[data-sidebar="sidebar"] [data-sidebar="menu-button"][data-active="true"]', 'data-test', 'nav-patient-visits');

    expect($page->script('() => [...document.querySelectorAll(\''.VISIT_LIST.' tbody tr\')].map((row) => row.dataset.test)'))
        ->toBe(["patient-visit-{$mine->id}", "patient-visit-{$childVisit->id}"])
        ->and($page->script('() => [...document.querySelectorAll(\''.MEMBER_CHIPS.' a\')].map((a) => a.textContent.trim())'))
        ->toBe(['Semua', 'Budi Pemilik', 'Dodi Pemilik'])
        // Tanpa tombol utama (design/06 §3 Aksi utama "—"). D-289: tombol aksi "Lihat" kini di kolom baris tabel dan tombol paginasi `« ‹ › »` (D-304, tombol outline) tidak dihitung.
        ->and($page->script('() => [...document.querySelectorAll(\'main [data-slot="button"]\')].filter((button) => !button.closest(\'form[role="search"]\') && !button.closest(\'tbody\') && !button.closest(\'[data-slot="pagination"]\')).length'))->toBe(0);

    $page->click(MEMBER_CHIPS.' a:has-text("Dodi Pemilik")')
        ->assertScript('window.location.search', "?patient={$child->id}")
        ->assertSeeIn(MEMBER_CHIPS.' a[aria-current="page"]', 'Dodi Pemilik')
        ->assertPresent("@patient-visit-{$childVisit->id}")
        ->assertMissing("@patient-visit-{$mine->id}");

    $page->click("[data-test=\"patient-visit-{$childVisit->id}\"] a")->assertPathIs("/visits/{$childVisit->id}")
        ->assertAttribute('[data-sidebar="sidebar"] [data-sidebar="menu-button"][data-active="true"]', 'data-test', 'nav-patient-visits');
    expect($self->id)->not->toBe($child->id);
});

it('design/04 §10, design/06 §3 [D-192 c/f], D-273, D-289: akun satu anggota tanpa kunjungan → "Belum ada riwayat kunjungan." di satu baris tabel, tanpa chip', function () {
    test()->actingAs(User::factory()->patientWithSelfProfile()->withCurrentConsent()->create());

    patientVisitsPage()
        ->assertSeeIn(VISIT_LIST, 'Belum ada riwayat kunjungan.')
        ->assertScript('() => document.querySelectorAll(\''.VISIT_LIST.' tbody tr\').length', 1)
        ->assertPresent(VISIT_LIST.' tbody tr [data-slot="table-empty"]')
        ->assertMissing(MEMBER_CHIPS)
        ->assertPresent(HISTORY_TABS);
});

it('MED-07, MED-12 batas, FILE-05, ODONTO-07, design/06 §3, design/07 §6 [D-181, D-191 a, D-192 d/f]: detail — header, kartu field terlihat saja, odontogram hanya-baca, lampiran terlihat + "Unduh", jadwal kontrol; field tersembunyi dan catatan internal tidak ada di DOM', function () {
    [, $self, , $mine] = patientVisitsFixture();
    patientVisitRecord($mine, $self, true);
    $followUp = FollowUp::factory()->create(['visit_id' => $mine->id, 'due_on' => '2036-11-24', 'note' => 'Kontrol tambalan.']);
    $file = $mine->getMedia('medical_files')->firstWhere('name', 'Rontgen panoramik');

    $page = patientVisitsPage("/visits/{$mine->id}")
        ->assertTitleContains('Kunjungan Senin, 10 November 2036')
        ->assertScript("document.querySelector('main h1').textContent", 'Senin, 10 November 2036')
        ->assertSeeIn('nav[aria-label="breadcrumb"] a[href="/visits"]', 'Riwayat kunjungan')
        ->assertSeeIn('nav[aria-label="breadcrumb"] [aria-current="page"]', 'Kunjungan')
        ->assertSeeIn('@patient-visit-meta', 'Budi Pemilik · drg. Rina Wijaya · Cabang Utama')
        ->assertSeeIn('@patient-visit-field-summary', 'Ringkasan pemeriksaan')
        ->assertSeeIn('@patient-visit-field-summary', 'Gigi geraham kiri berlubang.')
        ->assertSeeIn('@patient-visit-field-recommendation', 'Sikat gigi dua kali sehari.')
        ->assertSeeIn('@patient-visit-odontogram', 'Odontogram')
        ->assertSeeIn('@tooth-16', 'CAR')
        ->assertSeeIn('@patient-visit-files', 'Rontgen panoramik')
        ->assertAttribute("@patient-visit-file-download-{$file->id}", 'href', "/files/{$file->id}/download")
        ->assertSeeIn("@patient-visit-follow-up-{$followUp->id}", 'Kontrol Senin, 24 November 2036');

    $page->click('@tooth-16')->assertMissing('[role="dialog"]');

    $html = $page->script('() => document.documentElement.outerHTML');
    foreach (['Diagnosis', 'Diagnosis rahasia fiktif', 'Catatan internal', 'Catatan privat fiktif', 'Foto rahasia', 'Tersembunyi', 'Terlihat pasien'] as $hidden) {
        expect($html)->not->toContain($hidden);
    }
});

it('ODONTO-07, design/06 §3 [D-36, D-192 d]: odontogram yang tidak ditandai terlihat tidak disebut sama sekali; ponsel memakai tombol Kembali ke Riwayat', function () {
    [, $self, , $mine] = patientVisitsFixture();
    patientVisitRecord($mine, $self, false);

    $page = patientVisitsPage("/visits/{$mine->id}")
        ->assertPresent('@patient-visit-field-summary')
        ->assertMissing('@patient-visit-odontogram')
        ->assertMissing('@odontogram-chart');
    expect($page->script('() => document.querySelector("main").textContent.includes("Odontogram")'))->toBeFalse();

    $page->resize(390, 900)->refresh()
        ->assertSeeIn('[data-test="patient-top-bar"] h1', 'Kunjungan')
        ->assertAttribute('@patient-top-bar-back', 'href', '/visits')
        ->assertAttribute('[data-test="patient-bottom-nav"] a[aria-current="page"]', 'href', '/visits');
});

it('design/06 §3 `patient/follow-ups/index` [D-36, D-192 a/b]: tab tautan "Kunjungan" di halaman Kontrol menuju Riwayat; bottom nav "Riwayat" aktif di halaman Kontrol', function () {
    patientVisitsFixture();

    patientVisitsPage('/follow-ups', 390)
        ->assertSeeIn(HISTORY_TABS.' a[aria-current="page"]', 'Kontrol')
        ->assertAttribute('[data-test="patient-bottom-nav"] a[aria-current="page"]', 'href', '/visits')
        ->click(HISTORY_TABS.' a:has-text("Kunjungan")')
        ->assertPathIs('/visits')
        ->assertSeeIn(HISTORY_TABS.' a[aria-current="page"]', 'Kunjungan');
});

it('08-testing §5A, design/07 §5, D-114 [D-192], D-287, D-289, D-291: keyboard saja — tab "Kontrol", chip, baris kunjungan bercincin fokus; Enter membuka detail; di detail Tab ke gigi dan "Unduh"', function () {
    [, $self, $child, $mine] = patientVisitsFixture();
    patientVisitRecord($mine, $self, true);
    $file = $mine->getMedia('medical_files')->firstWhere('name', 'Rontgen panoramik');

    $page = patientVisitsPage();
    $page->script("() => document.querySelector('".HISTORY_TABS." a[aria-current=\"page\"]').focus()");
    $page->keys(HISTORY_TABS.' a[aria-current="page"]', ['Tab'])
        ->assertScript('document.activeElement.textContent', 'Kontrol')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys(HISTORY_TABS.' a:has-text("Kontrol")', ['Tab'])
        ->assertScript('document.activeElement.textContent', 'Semua')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->script("() => document.querySelector('".MEMBER_CHIPS." li:last-child a').focus()");
    // Dua langkah ditambah atas izin orchestrator (D-255, kolom cari baru): kolom cari lalu perhentian berikutnya; harapan lain tetap.
    // D-287: tombol "Cari" dihapus; D-331: bar atas dua baris — "Baris per halaman" (kiri) mendahului kolom cari (kanan) di baris
    // yang sama, jadi setelah chip anggota: "Baris per halaman" → kolom cari → baris kunjungan (harapan letak lama diubah atas
    // izin user, D-331; sebelumnya D-304: "Baris per halaman" sesudah tabel).
    $page->keys(MEMBER_CHIPS.' li:last-child a', ['Tab'])
        ->assertScript('document.querySelector(`label[for="${document.activeElement.id}"]`).textContent', 'Baris per halaman')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('[data-slot="data-table-per-page"] [role="combobox"]', ['Tab'])
        ->assertScript('document.activeElement.id', 'visit-search')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    // D-289: baris kini `<tr>` (dulu `<li>`).
    $page->keys('#visit-search', ['Tab'])
        ->assertScript('document.activeElement.closest("tr")?.dataset.test', "patient-visit-{$mine->id}")
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    // Riwayat berisi dua baris (kunjungan sendiri dan anggota keluarga): Tab berikutnya = baris terakhir ("Baris per halaman"
    // tidak lagi menyusul sesudah tabel, D-331).
    $page->keys("[data-test=\"patient-visit-{$mine->id}\"] a", ['Tab'])
        ->assertScript('document.activeElement.closest("tbody tr:last-child") !== null', true)
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys("[data-test=\"patient-visit-{$mine->id}\"] a", ['Enter'])->assertPathIs("/visits/{$mine->id}");

    $page->script("() => document.querySelector('[data-test=\"odontogram-mode\"] button:last-child').focus()");
    $page->keys('[data-test="odontogram-mode"] button:last-child', ['Tab'])
        ->assertScript('document.activeElement.dataset.test?.startsWith("tooth-")', true)
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->script("() => document.querySelector('[data-test=\"patient-visit-files\"] h2').scrollIntoView()");
    $page->script("() => document.querySelector('[data-test=\"patient-visit-file-download-{$file->id}\"]').focus()");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    expect($child->name)->toBe('Dodi Pemilik');
});

it('NFR-01, design/03 §6/§7, design/04 §7.2 (K1) [D-192], D-298: daftar dan detail rapi di 390/768/1440 tanpa scroll horizontal; chip, tab, "Unduh" ≥ 44px ponsel / 40px; baris tabel ≥ 64px ponsel / 48px mulai 768px', function () {
    [, $self, , $mine] = patientVisitsFixture();
    patientVisitRecord($mine, $self, true);
    $file = $mine->getMedia('medical_files')->firstWhere('name', 'Rontgen panoramik');

    $page = patientVisitsPage();
    foreach ([390, 768, 1440] as $width) {
        $min = $width < 768 ? 44 : 40;
        $page->resize($width, 900)->refresh()->assertPresent("@patient-visit-{$mine->id}");
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}")
            ->and($page->script('() => Math.min(...[...document.querySelectorAll(\''.MEMBER_CHIPS.' a, '.HISTORY_TABS.' a\')].map((a) => Math.round(a.getBoundingClientRect().height)))'))->toBeGreaterThanOrEqual(40, "lebar {$width}")
            // D-298: tinggi diukur pada baris `tr` (dulu tautan `a` di dalam `<li>`): ≥64px di ponsel, 48px mulai 768px.
            ->and($page->script("() => Math.round(document.querySelector('tr[data-test=\"patient-visit-{$mine->id}\"]').getBoundingClientRect().height)"))->toBeGreaterThanOrEqual($width < 768 ? 64 : 48, "lebar {$width}");
        if ($width < 768) {
            expect($page->script('() => Math.min(...[...document.querySelectorAll(\''.MEMBER_CHIPS.' a\')].map((a) => Math.round(a.getBoundingClientRect().height)))'))->toBeGreaterThanOrEqual(44, "lebar {$width}");
        }

        $detail = patientVisitsPage("/visits/{$mine->id}", $width)->assertPresent('@odontogram-chart');
        expect($detail->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width} detail")
            ->and($detail->script("() => Math.round(document.querySelector('[data-test=\"patient-visit-file-download-{$file->id}\"]').getBoundingClientRect().height)"))->toBeGreaterThanOrEqual($min, "lebar {$width} detail");
        $page = patientVisitsPage('/visits', $width);
    }
});

it('MED-12, OQ-10, design/06 §3 `patient/visits/show`, design/04 §4, design/07 §5 [D-36, D-194]: alert info "Untuk informasi medis lengkap, silakan minta ke petugas klinik." di bawah header, sebelum kartu pertama; role status, tanpa tombol/tautan/alur permintaan data; rapi di 390/768/1440; data tersembunyi tidak ada di DOM', function () {
    [, $self, , $mine] = patientVisitsFixture();
    patientVisitRecord($mine, $self, true);
    $notice = '[data-test="patient-visit-info-notice"]';

    $page = patientVisitsPage("/visits/{$mine->id}")
        ->assertSeeIn($notice, 'Untuk informasi medis lengkap, silakan minta ke petugas klinik.')
        ->assertAttribute($notice, 'role', 'status');
    expect($page->script("() => document.querySelector('{$notice}').textContent.trim()"))->toBe('Untuk informasi medis lengkap, silakan minta ke petugas klinik.')
        ->and($page->script("() => document.querySelectorAll('{$notice} a, {$notice} button, {$notice} input, {$notice} form').length"))->toBe(0)
        // Kontrol di halaman hanya "Sembunyikan" (melipat legenda "Keterangan" odontogram, LAPORAN eksperimen R6 temuan 6,
        // D-252) dan "Unduh" lampiran (FILE-05) menurut urutan halaman; tanpa form atau tombol permintaan data [D-254 a].
        ->and($page->script('() => [...document.querySelectorAll("main [data-slot=\"button\"]")].map((b) => b.textContent.trim())'))->toBe(['Sembunyikan', 'Unduh'])
        ->and($page->script('() => document.querySelectorAll("main form").length'))->toBe(0);

    foreach ([390, 768, 1440] as $width) {
        $page = patientVisitsPage("/visits/{$mine->id}", $width)->assertPresent($notice);
        // Urutan vertikal: header objek → alert → kartu field pertama.
        expect($page->script("() => { const top = (s) => document.querySelector(s).getBoundingClientRect(); const h = top('[data-test=\"patient-visit-header\"]'); const a = top('{$notice}'); const f = top('[data-test=\"patient-visit-field-summary\"]'); return h.bottom <= a.top && a.bottom <= f.top; }"))->toBeTrue("lebar {$width} urutan")
            ->and($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width} scroll horizontal")
            ->and($page->script("() => { const r = document.querySelector('{$notice}').getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth; }"))->toBeTrue("lebar {$width} dalam layar");
    }

    $html = $page->script('() => document.documentElement.outerHTML');
    foreach (['Diagnosis rahasia fiktif', 'Catatan privat fiktif', 'Foto rahasia'] as $hidden) {
        expect($html)->not->toContain($hidden);
    }
});
