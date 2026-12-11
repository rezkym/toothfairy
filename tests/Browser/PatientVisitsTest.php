<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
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
 * MED-07, MED-11, MED-12, FILE-05, ODONTO-07, domains/06-clinical-records/ui.md §1 Riwayat kunjungan; halaman `patient/visits/index` dan `patient/visits/show`
 * (domains/06-clinical-records/ui.md §2.7) — D-192, D-194. Isi halaman (judul, h1, tab, chip, baris, kosong, kartu field, odontogram, lampiran, kontrol,
 * alert MED-12, data tersembunyi tidak ada di DOM) dibuktikan Vitest `pages/patient/visits/{index,show}.test.tsx` dan komponen
 * `components/visits-history/*.test.tsx` [D-402]; kontrak HTTP (izin, whitelist, filter 404, urutan) oleh
 * `tests/Feature/Patient/VisitHistoryPrivacyTest.php`. Di sini hanya yang butuh browser: keyboard D-114 dan K1 390/768/1440.
 */
// D-289: wadah `patient-visits` kini `<table>` (dulu `<ul>`), baris `<tr>` dengan `data-test` lama `patient-visit-{id}`.
const VISIT_LIST = '[data-test="patient-visits"]';
const HISTORY_TABS = '[data-test="patient-history-tabs"]';
const MEMBER_CHIPS = '[data-test="family-member-chips"]';
const VISIT_NOTICE = '[data-test="patient-visit-info-notice"]';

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

it('06-testing-pola-browser.md §Keyboard saja, design/06-accessibility.md §Fokus keyboard, D-114 [D-192], D-287, D-289, D-291: keyboard saja — tab "Kontrol", chip, baris kunjungan bercincin fokus; Enter membuka detail; di detail Tab ke gigi dan "Unduh"', function () {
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

it('NFR-01, design/03-layout-navigation.md §6, design/03-layout-navigation-tab.md §7, design/04-components/04-data-table.md §Pemakaian dan fitur, design/04-components/03-tables-lists.md §Daftar baris dan ringkasan (K1) [D-192], D-298: daftar dan detail rapi di 390/768/1440 tanpa scroll horizontal; chip, tab, "Unduh" ≥ 44px ponsel / 40px; baris tabel ≥ 64px ponsel / 48px mulai 768px', function () {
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

        $detail = patientVisitsPage("/visits/{$mine->id}", $width)->assertPresent('@odontogram-chart')->assertPresent(VISIT_NOTICE);
        expect($detail->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width} detail")
            ->and($detail->script("() => Math.round(document.querySelector('[data-test=\"patient-visit-file-download-{$file->id}\"]').getBoundingClientRect().height)"))->toBeGreaterThanOrEqual($min, "lebar {$width} detail")
            // MED-12 [D-194]: urutan vertikal header objek → alert info → kartu field pertama, dan alert di dalam layar.
            ->and($detail->script('() => { const top = (s) => document.querySelector(s).getBoundingClientRect(); const h = top(\'[data-test="patient-visit-header"]\'); const a = top(\''.VISIT_NOTICE.'\'); const f = top(\'[data-test="patient-visit-field-summary"]\'); return h.bottom <= a.top && a.bottom <= f.top; }'))->toBeTrue("lebar {$width} urutan alert")
            ->and($detail->script('() => { const r = document.querySelector(\''.VISIT_NOTICE.'\').getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth; }'))->toBeTrue("lebar {$width} alert dalam layar");
        $page = patientVisitsPage('/visits', $width);
    }
});
