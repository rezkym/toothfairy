<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Models\Role;

/**
 * FILE-02, FILE-05; tab Lampiran `staff/visits/show` (design/06 §4) — MT-T6.7-03 bagian B, D-187: tab ber-URL `?tab=files`
 * (design/03 §7), unggah multi-file (isi permintaan multipart, lihat keterbatasan server uji di bawah), galat 422 nyata di
 * bawah field (design/04 §2.1), switch visibilitas per lampiran → toast + status (pola D-183), tautan unduh terotorisasi, pengguna tanpa
 * `medical-files.manage` → alert tanpa unggah/daftar/switch, keyboard + fokus D-114, K1 390/768/1440. Kontrak HTTP (props,
 * izin, validasi, audit) sudah dibuktikan `tests/Feature/MedicalFiles/*`; isi komponen per elemen di Vitest
 * `resources/js/components/medical-files/*.test.tsx`: tidak diulang di sini (08 §3 [D-111]).
 */
beforeEach(fn () => Storage::fake('medical'));

/** Dokter "drg. Rina" di Cabang Utama (WIB); kunjungan "Siti Aminah" 10 Nov 2036 10.00 WIB. */
function filesVisitFixture(): array
{
    $doctorUser = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Rina Wijaya']);
    $doctor = $doctorUser->doctor()->sole();
    $doctor->update(['display_name' => 'drg. Rina']);
    $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $patient = Patient::factory()->create(['name' => 'Siti Aminah', 'medical_record_number' => 'RM-2036-00001']);
    $appointment = Appointment::factory()->create(['patient_id' => $patient->id, 'appointment_session_id' => $session->id]);
    $visit = Visit::factory()->create(['appointment_id' => $appointment->id, 'started_at' => '2036-11-10 03:00:00']);

    return [$doctorUser, $visit, $doctor, $branch];
}

/** Lampiran PDF tersimpan (pola `StaffMedicalFilesPropsTest`), diunggah `$uploader`. */
function storedMedicalFile(Visit $visit, User $uploader, string $name = 'Rontgen panoramik', bool $visible = false): Media
{
    return $visit->addMediaFromString("%PDF-1.4\n%%EOF\n")->usingName($name)->usingFileName(Str::random(40).'.pdf')
        ->withCustomProperties(['uploaded_by_user_id' => $uploader->id, 'visible_to_patient' => $visible])
        ->toMediaCollection('medical_files');
}

function filesPage(Visit $visit, int $width = 1440): mixed
{
    return visit("/staff/visits/{$visit->id}?tab=files")->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

/**
 * Memilih beberapa file sekaligus di input `#medical-files` (Pest `attach()` hanya mengirim satu file): file dibuat di
 * browser lewat DataTransfer lalu event `change` dikirim. `$files` = [nama, base64 isi, MIME].
 */
function chooseMedicalFiles(mixed $page, array $files): void
{
    $json = json_encode($files);
    $page->script(<<<JS
        () => {
            const transfer = new DataTransfer();
            for (const [name, base64, type] of {$json}) {
                transfer.items.add(new File([Uint8Array.from(atob(base64), (c) => c.charCodeAt(0))], name, { type }));
            }
            const input = document.querySelector('#medical-files');
            input.files = transfer.files;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }
        JS);
}

/** PNG 1×1 dan PDF minimal (isi asli, karena server memeriksa MIME dari isi file, D-184 b). */
const TINY_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

function tinyPdf(): string
{
    return base64_encode("%PDF-1.4\n%%EOF\n");
}

/**
 * Merekam permintaan unggah di browser: bagian FormData (nama → nama file) dan URL tiap XHR/fetch, serta apakah tombol
 * "Unggah lampiran" sempat memuat (nonaktif + spinner, design/04 §1).
 */
const UPLOAD_RECORDER_JS = <<<'JS'
    () => {
        window.__uploads = [];
        window.__uploadBusy = false;
        const record = (url, body) => {
            if (body instanceof FormData) {
                window.__uploads.push({ url: String(url), parts: [...body.entries()].map(([key, value]) => [key, value instanceof File ? value.name : value]) });
            }
        };
        const open = XMLHttpRequest.prototype.open;
        XMLHttpRequest.prototype.open = function (method, url, ...rest) { this.__url = url; return open.call(this, method, url, ...rest); };
        const send = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.send = function (body) { record(this.__url, body); return send.call(this, body); };
        const nativeFetch = window.fetch;
        window.fetch = function (input, init) { record(input instanceof Request ? input.url : input, init?.body); return nativeFetch.apply(this, arguments); };
        const button = document.querySelector('[data-test="medical-file-upload-button"]');
        new MutationObserver(() => {
            if (button.disabled && button.querySelector('svg.animate-spin') !== null) {
                window.__uploadBusy = true;
            }
        }).observe(button, { attributes: true, childList: true, subtree: true });
    }
    JS;

/*
 * Keterbatasan server uji Pest Browser [VERIFIKASI, D-187]: `LaravelHttpServer::parseMultipartBody` (vendor) membiarkan
 * nama bertingkat `files[0]`/`files[1]` datar, sehingga server uji tidak pernah menerima array `files` dan selalu
 * membalas 422 key `files`. Karena itu Browser hanya membuktikan isi permintaan dari sisi browser dan tampilan 422 nyata;
 * multi-file + toast sukses dibuktikan Feature `UploadMedicalFileTest`, urutan pesan `files.N` di Vitest
 * `medical-file-upload.test.tsx`, dan unggah nyata dicek manual saat UAT.
 */
it('FILE-02, design/06 §4, design/03 §7 [D-187 a/d/e]: tab "Lampiran" ber-URL, kosong; dua file dipilih sekaligus → "Unggah lampiran" memuat dan mengirim multipart files[0]/files[1] bernama asli ke staff.visits.files.store', function () {
    [$doctorUser, $visit] = filesVisitFixture();
    test()->actingAs($doctorUser);

    $page = visit("/staff/visits/{$visit->id}")->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->click('[data-test="visit-tabs"] a:has-text("Lampiran")')
        ->assertSeeIn('[data-test="visit-tabs"] a[aria-current="page"]', 'Lampiran')
        ->assertScript('window.location.search', '?tab=files')
        ->assertSeeIn('[data-test="medical-file-upload"] h2', 'Unggah lampiran')
        ->assertSeeIn('[data-test="medical-file-list"] h2', 'Lampiran kunjungan')
        ->assertSeeIn('@medical-file-list', 'Belum ada lampiran untuk kunjungan ini.')
        ->assertMissing('@medical-files-no-permission')
        ->assertScript('document.querySelector(\'[data-test="medical-file-upload-button"]\').disabled', true);

    $page->script(UPLOAD_RECORDER_JS);
    chooseMedicalFiles($page, [['rontgen.png', TINY_PNG, 'image/png'], ['rujukan.pdf', tinyPdf(), 'application/pdf']]);
    $page->assertScript('document.querySelector(\'[data-test="medical-file-upload-button"]\').disabled', false)
        ->click('@medical-file-upload-button')
        ->assertScript('window.__uploads.length', 1)
        ->assertScript('new URL(window.__uploads[0].url, location.href).pathname', "/staff/visits/{$visit->id}/files")
        ->assertScript('JSON.stringify(window.__uploads[0].parts)', '[["files[0]","rontgen.png"],["files[1]","rujukan.pdf"]]')
        ->assertScript('window.__uploadBusy', true)
        ->assertScript('window.location.search', '?tab=files');
});

it('design/04 §2.1 [D-187 a]: galat 422 nyata dari server tampil di bawah field, aria-invalid/aria-describedby, fokus ke field, tanpa toast, tanpa lampiran tersimpan', function () {
    [$doctorUser, $visit] = filesVisitFixture();
    test()->actingAs($doctorUser);

    $page = filesPage($visit);
    chooseMedicalFiles($page, [['rujukan.pdf', tinyPdf(), 'application/pdf']]);
    // Server uji membalas 422 key `files` (lihat keterbatasan di atas): pesan D-184 "Pilih minimal satu file untuk diunggah."
    $page->click('@medical-file-upload-button')
        ->assertSeeIn('@medical-file-upload-error', 'Pilih minimal satu file untuk diunggah.')
        ->assertAttribute('#medical-files', 'aria-invalid', 'true')
        ->assertScript('document.querySelector("#medical-files").getAttribute("aria-describedby").includes("medical-file-upload-errors")', true)
        ->assertScript('document.activeElement.id', 'medical-files')
        ->assertDontSee('berhasil diunggah');

    expect(Media::query()->count())->toBe(0);
});

it('FILE-05, design/06 §4 [D-187 c]: switch per lampiran → toast server, status "Terlihat pasien", nilai tersimpan; kembali tersembunyi', function () {
    [$doctorUser, $visit] = filesVisitFixture();
    $file = storedMedicalFile($visit, $doctorUser);
    test()->actingAs($doctorUser);

    $page = filesPage($visit)
        ->assertSeeIn("@medical-file-{$file->id}", 'Rontgen panoramik')
        // Pengunggah = nama akun pengguna (`uploaded_by_name`, D-186 a).
        ->assertSeeIn("@medical-file-{$file->id}", 'Rina Wijaya')
        ->assertAttribute("@medical-file-switch-{$file->id}", 'aria-label', 'Tampilkan Rontgen panoramik ke pasien')
        ->assertAttribute("@medical-file-switch-{$file->id}", 'aria-checked', 'false');

    $page->click("@medical-file-switch-{$file->id}")
        ->assertSee('Lampiran Rontgen panoramik untuk Siti Aminah sekarang terlihat oleh pasien.')
        ->assertSeeIn("@medical-file-status-{$file->id}", 'Terlihat pasien')
        ->assertAttribute("@medical-file-switch-{$file->id}", 'aria-checked', 'true');
    expect($file->refresh()->getCustomProperty('visible_to_patient'))->toBeTrue();

    $page->click("@medical-file-switch-{$file->id}")
        ->assertSee('Lampiran Rontgen panoramik untuk Siti Aminah disembunyikan dari pasien.')
        ->assertSeeIn("@medical-file-status-{$file->id}", 'Tersembunyi');
    expect($file->refresh()->getCustomProperty('visible_to_patient'))->toBeFalse();

    // Tautan unduh terotorisasi bekerja untuk dokter pemilik (FILE-04, D-185).
    $page->assertAttribute("@medical-file-download-{$file->id}", 'href', "/files/{$file->id}/download")
        ->assertScript("fetch('/files/{$file->id}/download').then((r) => r.status)", 200);
});

it('FILE-03, D-186 c [D-187 b]: asisten tanpa medical-files.manage melihat tab Lampiran dengan alert saja — tanpa unggah, daftar, switch, nama file', function () {
    [$doctorUser, $visit, $doctor, $branch] = filesVisitFixture();
    storedMedicalFile($visit, $doctorUser);
    $assistant = User::factory()->assistantOf($doctor, $branch)->withCurrentConsent()->create(['name' => 'Sari Asisten']);
    Role::findByName('assistant')->revokePermissionTo('medical-files.manage');
    test()->actingAs($assistant);

    filesPage($visit)
        ->assertSeeIn('[data-test="visit-tabs"] a[aria-current="page"]', 'Lampiran')
        ->assertSeeIn('@medical-files-no-permission', 'Anda belum punya izin melihat atau mengelola lampiran medis.')
        ->assertMissing('@medical-file-upload')
        ->assertMissing('@medical-file-list')
        ->assertMissing('[role="switch"]')
        ->assertDontSee('Rontgen panoramik')
        ->assertDontSee('Belum ada lampiran');
});

it('08-testing §5A, design/07 §5, D-114 [D-187]: alur keyboard — Tab ke tab "Lampiran" + Enter, Tab ke field file, tombol nonaktif dilewati, Spasi pada switch menyimpan, Tab ke "Unduh"; fokus terlihat', function () {
    [$doctorUser, $visit] = filesVisitFixture();
    $file = storedMedicalFile($visit, $doctorUser);
    test()->actingAs($doctorUser);

    $page = visit("/staff/visits/{$visit->id}")->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();

    $page->script("() => document.querySelector('[data-test=\"visit-tabs\"] a[aria-current=\"page\"]').focus()");
    $page->keys('[data-test="visit-tabs"] a[aria-current="page"]', ['Tab']);
    $page->keys('[data-test="visit-tabs"] a:has-text("Odontogram")', ['Tab'])
        ->assertScript('document.activeElement.textContent', 'Lampiran')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('[data-test="visit-tabs"] a:has-text("Lampiran")', ['Enter'])
        ->assertScript('window.location.search', '?tab=files')
        ->assertPresent('@medical-file-upload');

    $page->script("() => document.querySelector('[data-test=\"visit-tabs\"] a[aria-current=\"page\"]').focus()");
    $page->keys('[data-test="visit-tabs"] a[aria-current="page"]', ['Tab']);
    $page->keys('[data-test="visit-tabs"] a:has-text("Visibilitas")', ['Tab'])
        ->assertScript('document.activeElement.id', 'medical-files')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    // "Unggah lampiran" nonaktif sebelum ada file → dilewati; berikutnya switch lampiran.
    $page->keys('#medical-files', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', "medical-file-switch-{$file->id}")
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys("@medical-file-switch-{$file->id}", ['Space'])
        ->assertSee('Lampiran Rontgen panoramik untuk Siti Aminah sekarang terlihat oleh pasien.')
        ->assertAttribute("@medical-file-switch-{$file->id}", 'aria-checked', 'true')
        ->assertScript('document.activeElement.dataset.test', "medical-file-switch-{$file->id}");
    $page->keys("@medical-file-switch-{$file->id}", ['Tab'])
        ->assertScript('document.activeElement.dataset.test', "medical-file-download-{$file->id}")
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('NFR-01, design/03 §5/§7, design/04 §2.2/§7.2 (K1) [D-187], D-297: kartu unggah dan daftar lampiran rapi di 390/768/1440 tanpa scroll horizontal; kontrol 44/40px, tombol baris tabel 44/32px; tombol unggah penuh lebar di ponsel', function () {
    [$doctorUser, $visit] = filesVisitFixture();
    $file = storedMedicalFile($visit, $doctorUser, 'Rontgen panoramik rahang atas dan bawah sebelum perawatan saluran akar');
    test()->actingAs($doctorUser);

    $page = visit("/staff/visits/{$visit->id}?tab=files");

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent("@medical-file-{$file->id}");

        $box = fn (string $selector) => $page->script("() => { const r = document.querySelector('{$selector}').getBoundingClientRect(); return [Math.round(r.width), Math.round(r.height), Math.round(r.right)]; }");
        [$buttonWidth, $buttonHeight] = $box('[data-test="medical-file-upload-button"]');
        [, $inputHeight] = $box('#medical-files');
        [, $downloadHeight, $downloadRight] = $box("[data-test=\"medical-file-download-{$file->id}\"]");

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}")
            ->and($buttonHeight)->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($inputHeight)->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            // D-297: "Unduh" kini tombol aksi di baris tabel `h-11 md:h-8` (dulu ≥40px di 768px); kontrol unggah tetap 44/40.
            ->and($downloadHeight)->toBeGreaterThanOrEqual($width < 768 ? 44 : 32, "lebar {$width}")
            ->and($downloadRight)->toBeLessThanOrEqual($width, "lebar {$width}");

        if ($width < 768) {
            expect($buttonWidth)->toBeGreaterThan($width - 120, "lebar {$width}");
        } else {
            expect($buttonWidth)->toBeLessThan(260, "lebar {$width}");
        }
    }
});
