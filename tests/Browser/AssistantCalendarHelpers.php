<?php

/**
 * Helper bersama Browser test kalender asisten (F2-BR v1 dan F2-BR2 v2). Bukan berkas test (tanpa akhiran `Test.php`);
 * dimuat `require_once` oleh `AssistantCalendarTest.php` dan `AssistantCalendarV2Test.php` agar tiap berkas bisa dijalankan
 * sendiri. Fungsi v1 dipindah apa adanya dari `AssistantCalendarTest.php` (perilaku tidak berubah).
 */

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalRecord;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Pest\Browser\Playwright\Client;

const CAL_FRAME = '[data-test="calendar-frame"]';
const CAL_DETAIL = '[data-test="calendar-panel-detail"]';
const CAL_WIZARD = '[data-test="calendar-panel-wizard"]';
const CAL_HISTORY = '[data-test="calendar-panel-history"]';
const CAL_WALK_IN = '[data-test="calendar-panel-walk-in"]';
const CAL_SESSION_LIST = '[data-test="calendar-panel-session-list"]';
const CAL_MOVE_DIALOG = '[data-test="move-appointment-dialog"]';
const CAL_GHOST = '[data-test="calendar-drag-ghost"]';
const CAL_TOAST = '[data-sonner-toast]';

/**
 * Jam test kalender dibekukan ke **pukul 12.00 WIB pada tanggal WIB hari ini** (R4 putaran 3 P3-5, K4 putaran 5). Data uji
 * dibuat relatif terhadap `now()` (sesi berjalan, sesi berantai +30/60/240 menit). Dengan jam nyata, test yang dijalankan
 * sekitar 23.20–23.50 WIB membuat sesi melewati tengah malam dan pindah hari, sehingga 21–22 test gagal. Tengah hari menyisakan
 * 12 jam ke tengah malam, cukup untuk rangkaian sesi terpanjang di test (±10 jam). Harapan test tidak berubah; hanya sumber
 * waktunya.
 *
 * - **Server:** pengujian Browser Pest melayani browser dari proses PHP yang sama (`LaravelHttpServer::handleRequest` memakai
 *   `app()` test), jadi `travelTo` (= `Carbon::setTestNow`) berlaku untuk setiap permintaan browser (pola sama
 *   `WhatsappConnectionFlowTest`).
 * - **Browser:** plugin Pest tidak punya API jam untuk halaman, dan jam browser di kalender hanya dipakai garis/bubble jam
 *   sekarang (`use-now-time.ts`; tidak diperiksa test ini, label jam tetap di DOM) serta waktu kesegaran dan polling yang
 *   dibandingkan dengan jam browser itu sendiri, jadi jam browser tetap nyata. Tanggal dibekukan sama dengan tanggal WIB nyata
 *   agar tanggal browser dan server sama.
 * - **Cookie:** cookie `XSRF-TOKEN` dan sesi kedaluwarsa pada jam server + `session.lifetime` (bawaan 120 menit). Bila test
 *   berjalan setelah 14.00 nyata, browser (jam nyata) membuang cookie itu dan `json-post.ts` menolak POST ("Sesi Anda
 *   berakhir"). Karena itu masa sesi test diperpanjang ke 24 jam: cookie berlaku sampai 12.00 esok hari menurut jam server,
 *   selalu setelah jam nyata browser pada hari yang sama.
 */
const CAL_FROZEN_TIME = '12:00:00';

/** Bekukan jam test (dan server browser test) ke 12.00 WIB hari ini; dipanggil `beforeEach` di berkas test kalender. */
function calFreezeClock(): void
{
    $today = CarbonImmutable::now('Asia/Jakarta')->toDateString();

    config(['session.lifetime' => 24 * 60]);
    test()->travelTo(CarbonImmutable::parse($today.' '.CAL_FROZEN_TIME, 'Asia/Jakarta'));
}

/** Fokus saat ini: `data-test` elemen aktif (atau tag). */
const CAL_ACTIVE = '() => document.activeElement?.dataset?.test ?? document.activeElement?.tagName';

/** Teks wilayah `aria-live` milik `@dnd-kit` (pengumuman drag, design/06-accessibility.md §Kalender asisten). */
const CAL_DND_LIVE = '() => [...document.querySelectorAll(\'[id^="DndLiveRegion"]\')].map((el) => el.textContent).join(" ")';

/**
 * Asisten murni "Rina Wijaya" untuk dokter drg. Rina Wijaya di Cabang Utama WIB, sudah login; satu sesi berjalan
 * berkapasitas `$capacity`. `$patients` = nama pasien => status; nomor antrean mengikuti urutan.
 *
 * @param  array<string, AppointmentStatus>  $patients
 * @return array{0: User, 1: Doctor, 2: Branch, 3: AppointmentSession, 4: array<string, Appointment>}
 */
function calFixture(array $patients = [], int $capacity = 5, int $minutes = 240): array
{
    $doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $doctor = $doctorUser->doctor;
    $doctor->update(['display_name' => 'drg. Rina Wijaya']);
    $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $assistant = User::factory()->assistantOf($doctor, $branch)->withCurrentConsent()->create(['name' => 'Rina Wijaya']);

    $startOfDay = CarbonImmutable::now('Asia/Jakarta')->startOfDay()->utc();
    // Sesi pendek mulai 10 menit lalu agar belum selesai (walk-in masih tersedia).
    $startsAt = CarbonImmutable::now('UTC')->subMinutes($minutes < 60 ? 10 : 30)->startOfMinute()->max($startOfDay);
    $session = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'capacity' => $capacity,
        'starts_at' => $startsAt, 'ends_at' => $startsAt->addMinutes($minutes),
    ]);

    $appointments = [];
    $queue = 0;
    foreach ($patients as $name => $status) {
        $queue++;
        $appointments[$name] = calAppointment($session, $name, $status, $queue);
    }
    test()->actingAs($assistant);

    return [$assistant, $doctor, $branch, $session, $appointments];
}

function calAppointment(AppointmentSession $session, string $name, AppointmentStatus $status, int $queue): Appointment
{
    return Appointment::factory()->registered()->create([
        'appointment_session_id' => $session->id, 'status' => $status, 'queue_number' => $queue, 'sort_order' => $queue,
        'checked_in_at' => in_array($status, [AppointmentStatus::Registered, AppointmentStatus::Late], true) ? null : now(),
        'patient_id' => Patient::factory()->create(['name' => $name])->id,
    ]);
}

/** Pendaftaran menunggu persetujuan (tanpa nomor antrean, BOOK-14) di `$session`; `$attributes` menimpa bawaan. */
function calPending(AppointmentSession $session, string $name, array $attributes = []): Appointment
{
    return Appointment::factory()->pendingApproval()->create([
        'appointment_session_id' => $session->id,
        'patient_id' => $attributes['patient_id'] ?? Patient::factory()->create(['name' => $name])->id,
        ...$attributes,
    ]);
}

/** Dokter kedua dengan satu sesi sendiri, dan asisten ini ditugaskan ke dokter itu (kolom ke-2 di kalender). */
function calSecondDoctor(User $assistant, Branch $branch, AppointmentSession $like): Doctor
{
    $doctor = User::factory()->doctor()->withCurrentConsent()->create()->doctor;
    $doctor->update(['display_name' => 'drg. Budi Hartono']);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    DoctorAssistantAssignment::factory()->create([
        'assistant_user_id' => $assistant->id, 'doctor_id' => $doctor->id, 'branch_id' => $branch->id,
        'status' => 'active', 'configured_at' => now(),
    ]);
    AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'capacity' => 5,
        'starts_at' => $like->starts_at, 'ends_at' => $like->ends_at,
    ]);

    return $doctor;
}

/** Sesi satu-satunya milik dokter `$doctor` (mis. dokter kedua dari `calSecondDoctor`). */
function calSessionOf(Doctor $doctor): AppointmentSession
{
    return AppointmentSession::query()->where('doctor_id', $doctor->id)->sole();
}

/**
 * Halaman kalender `$url` di `$width`×`$height`. Pola K1 (06-testing-pola-browser.md §Pola K1: satu kunjungan, tiga lebar [D-111]): loop lebar memanggilnya dengan `$page = null`
 * pada putaran pertama (satu `visit`), lalu menyerahkan `$page` itu kembali pada putaran berikutnya: `resize` + `navigate`
 * (pemuatan ulang penuh di ukuran baru; `$url` boleh berbeda per putaran). Pemanggil tanpa `$page` tidak berubah.
 */
function calPage(int $width = 1440, int $height = 900, string $url = '/dashboard', mixed $page = null): mixed
{
    $page = $page === null
        ? visit($url)->resize($width, $height)->refresh()
        : $page->resize($width, $height)->navigate($url);

    return $page->assertNoJavaScriptErrors();
}

function calCard(Appointment $appointment): string
{
    return "@calendar-card-{$appointment->id}";
}

/** Kunjungan + catatan terisi untuk pendaftaran `in_service`, dengan delegasi `$allowed` (langsung) dari dokter. */
function calExamFixture(User $assistant, Doctor $doctor, Appointment $appointment, array $allowed): array
{
    $visit = Visit::factory()->create(['appointment_id' => $appointment->id]);
    $record = MedicalRecord::factory()->create([
        'visit_id' => $visit->id, 'complaint' => 'Sakit gigi lama', 'findings' => 'Karies', 'diagnosis' => 'Pulpitis',
        'treatment' => 'Rencana tambal', 'medication' => null, 'summary' => null, 'recommendation' => null,
    ]);
    MedicalEditDelegation::factory()->create([
        'doctor_id' => $doctor->id, 'assistant_user_id' => $assistant->id, 'branch_id' => $appointment->session->branch_id,
        'allowed_fields' => $allowed, 'can_manage_visibility' => false, 'valid_until' => now()->addDay(),
    ]);

    return [$visit, $record];
}

/** Ekspresi JS: teks elemen pertama `$selector` memuat `$text` (menghindari strict mode Playwright bila teks tampil di beberapa tempat). */
function calHas(string $selector, string $text): string
{
    return '() => (document.querySelector('.json_encode($selector).')?.textContent ?? "").includes('.json_encode($text).')';
}

/** Ekspresi JS: id pendaftaran kotak di pita sesi `$sessionId`, urut DOM (berantrean lalu menunggu). */
function calBoxOrder(int $sessionId): string
{
    return '() => [...document.querySelectorAll(\'[data-test="calendar-session-'.$sessionId.'"] [data-test^="calendar-card-"]\')].map((el) => Number(el.dataset.test.replace("calendar-card-", "")))';
}

/** Ekspresi JS: salah satu toast Sonner memuat `$text`. */
function calToast(string $text): string
{
    return '() => [...document.querySelectorAll(\'[data-sonner-toast]\')].some((toast) => toast.textContent.includes('.json_encode($text).'))';
}

/**
 * Kirim satu perintah protokol Playwright ke halaman (mis. `mouseMove`, `mouseDown`, `mouseUp`, `emulateMedia`). API Pest
 * Browser tidak membuka mouse atau emulasi media, padahal drag pointer `@dnd-kit` (`MouseSensor`, ≥ 4px) butuh tekan → gerak
 * bertahap → lepas yang bisa diperiksa di tengah jalan. Ini input pointer nyata dari Playwright (bukan event sintetis JS).
 */
function calPlaywright(mixed $webpage, string $method, array $params = []): void
{
    $page = (fn () => $this->page)->call($webpage);
    $guid = (fn () => $this->guid)->call($page);

    iterator_to_array(Client::instance()->execute($guid, $method, $params));
}

/** Titik tengah (atau titik dengan `$dy` dari atas) elemen `$selector` dalam koordinat viewport. */
function calPoint(mixed $webpage, string $selector, ?float $dy = null): array
{
    $rect = $webpage->script('() => { const r = document.querySelector('.json_encode($selector).').getBoundingClientRect(); return { x: r.left + r.width / 2, top: r.top, y: r.top + r.height / 2 }; }');

    return ['x' => $rect['x'], 'y' => $dy === null ? $rect['y'] : $rect['top'] + $dy];
}

/** Mulai drag pointer: tekan di tengah `$from`, lalu gerak bertahap ke titik `$to` (tanpa melepas). */
function calPointerDragTo(mixed $webpage, string $from, array $to): void
{
    $start = calPoint($webpage, $from);
    calPlaywright($webpage, 'mouseMove', ['x' => $start['x'], 'y' => $start['y'], 'steps' => 1]);
    calPlaywright($webpage, 'mouseDown', ['button' => 'left', 'clickCount' => 1]);
    // Langkah kecil pertama melewati ambang 4px MouseSensor, lalu gerak bertahap agar `over` dihitung di tiap langkah.
    calPlaywright($webpage, 'mouseMove', ['x' => $start['x'], 'y' => $start['y'] + 8, 'steps' => 2]);
    calPlaywright($webpage, 'mouseMove', ['x' => $to['x'], 'y' => $to['y'], 'steps' => 12]);
}

function calPointerUp(mixed $webpage): void
{
    calPlaywright($webpage, 'mouseUp', ['button' => 'left', 'clickCount' => 1]);
}

/**
 * Ekspresi JS: daftar pelanggaran "tanpa gulir di dalam pita" [D-313, domains/08-assistant-calendar/ui-calendar-grid.md §3.1] untuk pita sesi `$sessionId`: elemen
 * pita atau turunannya yang `overflow-y` auto/scroll, yang isinya melebihi tingginya, atau region `tabindex="0"` non-kontrol.
 */
function calBandScroll(int $sessionId): string
{
    return '() => { const band = document.querySelector(\'[data-test="calendar-session-'.$sessionId.'"]\'); return [band, ...band.querySelectorAll("*")].flatMap((el) => { const s = getComputedStyle(el); const problems = []; if (["auto", "scroll"].includes(s.overflowY)) problems.push(`overflow-y ${s.overflowY}: ${el.dataset.test ?? el.tagName}`); if (el.scrollHeight > el.clientHeight + 1 && s.overflowY !== "visible") problems.push(`isi tergulir: ${el.dataset.test ?? el.tagName}`); if (el.getAttribute("tabindex") === "0" && ! ["BUTTON", "A"].includes(el.tagName)) problems.push(`region tabindex: ${el.dataset.test ?? el.tagName}`); return problems; }); }';
}

/**
 * Ekspresi JS: dialog Pindahkan sudah diam (animasi buka milik dialog dan subtreenya selesai, hantu drag sudah dilepas).
 * Isian yang dikirim selama dialog masih beranimasi setelah drag pointer kadang hilang (BR2-LAPORAN §3), jadi test menunggu
 * kondisi ini sebelum mengetik, bukan jeda tetap. Hanya animasi dialog yang diperiksa (R2b S2): animasi lain di halaman
 * (skeleton `animate-pulse`, indikator) tidak boleh membuat kondisi ini tak pernah benar.
 */
const CAL_DIALOG_SETTLED = '() => { const dialog = document.querySelector(\'[data-test="move-appointment-dialog"]\'); return dialog !== null && document.querySelector(\'[data-test="calendar-drag-ghost"]\') === null && dialog.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running"); }';
// Dialog setujui berisi pilihan Kirim WhatsApp (D-847): terbuka, animasi selesai, dan pratinjau penerima sudah dimuat.
const CAL_WHATSAPP_DIALOG_SETTLED = '() => { const dialogs = document.querySelectorAll(\'[data-test="whatsapp-send-dialog"]\'); if (dialogs.length !== 1) { return false; } const dialog = dialogs[0]; return dialog.dataset.state === "open" && dialog.querySelector(\'[data-test="whatsapp-recipients-loading"]\') === null && dialog.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running"); }';

/**
 * Ekspresi JS: wilayah `aria-live` `@dnd-kit` memuat teks yang cocok dengan `$pattern` (regex JS). Dipakai karena teks
 * `07` §2d menulis "{jam}–{jam}" tanpa menyebut singkatan zona; zona " WIB" diterima opsional.
 */
function calLive(string $pattern): string
{
    return '() => new RegExp('.json_encode($pattern).').test([...document.querySelectorAll(\'[id^="DndLiveRegion"]\')].map((el) => el.textContent).join(" "))';
}

/** Regex JS untuk "{jam}–{jam}" sesi (zona opsional). */
function calRangePattern(string $range): string
{
    return preg_quote($range, '/').'(?: WIB)?';
}

/** Fungsi JS: warna CSS apa pun (oklch/oklab/rgb) → "r,g,b,a" lewat kanvas, untuk membandingkan warna terhitung dengan token. */
const CAL_RGBA = '((color) => { const context = document.createElement("canvas").getContext("2d", { willReadFrequently: true }); context.fillStyle = "#000"; context.fillStyle = color; context.fillRect(0, 0, 1, 1); return [...context.getImageData(0, 0, 1, 1).data].join(","); })';

/**
 * Ekspresi JS: panel `$panel` (mis. CAL_WIZARD) sudah menjadi lapisan teratas Radix dan siap menerima Esc (BR2 putaran 3,
 * R2c S1). `@radix-ui/react-dismissable-layer` 1.2.1 memasang pendengar Esc lapisan baru baru setelah render paksa
 * (`CONTEXT_UPDATE`) sesudah fokus awal mendarat di `h2`; sebelum render itu, Esc ditelan lapisan di bawahnya. Render yang
 * sama mengubah `style.pointerEvents` lapisan: teratas "auto", lapisan di bawahnya "none". Jadi tanda siap = panel ini
 * "auto" dan semua panel kalender lain "none". Fokus tidak termasuk (diperiksa terpisah di test yang mengaturnya; setelah
 * dialog buang isian ditutup fokus jatuh ke BODY, temuan BR2 putaran 3). Bukti: BR2-LAPORAN "Putaran 3".
 */
function calPanelReady(string $panel): string
{
    return '() => { const target = document.querySelector('.json_encode($panel).'); if (target === null || target.style.pointerEvents !== "auto") return false; return [...document.querySelectorAll(\'[data-test^="calendar-panel-"]\')].every((panel) => panel === target || panel.style.pointerEvents === "none"); }';
}
