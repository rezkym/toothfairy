<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalRecord;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;

/**
 * F2-BR: alur ujung-ke-ujung kalender dashboard asisten (D-306..D-312; 03-system-design §2.2, design/04 §14–§19,
 * design/07 §5). Kontrak data (props, JSON detail/riwayat, Policy, query) sudah dibuktikan Feature `tests/Feature/Calendar`
 * dan komponen oleh Vitest: di sini hanya yang butuh browser nyata (tampilan terhitung, keyboard/fokus, tumpukan panel,
 * perilaku Inertia di P-LAPORAN §4). Waktu nyata (browser tidak memakai travelTo): sesi dibuat berjalan di hari lokal
 * cabang WIB (mulai ≤ 30 menit lalu tetapi tidak sebelum 00.00 lokal, pola QueuePollingTest).
 */
const CAL_FRAME = '[data-test="calendar-frame"]';
const CAL_DETAIL = '[data-test="calendar-panel-detail"]';
const CAL_WIZARD = '[data-test="calendar-panel-wizard"]';
const CAL_HISTORY = '[data-test="calendar-panel-history"]';
const CAL_WALK_IN = '[data-test="calendar-panel-walk-in"]';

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

function calPage(int $width = 1440, int $height = 900): mixed
{
    return visit('/dashboard')->resize($width, $height)->refresh()->assertNoJavaScriptErrors();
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

/** Fokus saat ini: `data-test` elemen aktif (atau tag). */
const CAL_ACTIVE = '() => document.activeElement?.dataset?.test ?? document.activeElement?.tagName';

it('D-307, design/04 §14: asisten murni membuka /dashboard dan melihat kalender (toolbar, kolom dokter, blok sesi, kartu)', function () {
    [, $doctor, , $session, $appointments] = calFixture(['Siti Aminah' => AppointmentStatus::Registered, 'Budi Santoso' => AppointmentStatus::Waiting]);

    $page = calPage()
        ->assertTitleContains('Dashboard')
        ->assertPresent(CAL_FRAME)
        ->assertPresent('@calendar-filter-date')
        ->assertPresent('@calendar-view')
        ->assertPresent('@calendar-filter-doctor')
        ->assertSeeIn('@calendar-count', '2 janji temu')
        ->assertPresent("@calendar-column-header-doctor-{$doctor->id}")
        ->assertSeeIn("@calendar-column-header-doctor-{$doctor->id}", 'drg. Rina Wijaya')
        ->assertPresent("@calendar-session-{$session->id}")
        ->assertSeeIn("@calendar-session-{$session->id}", 'Cabang Utama')
        ->assertSeeIn("@calendar-session-{$session->id}", 'Terisi 2/5')
        ->assertSeeIn(calCard($appointments['Siti Aminah']), 'Siti Aminah')
        ->assertSeeIn(calCard($appointments['Siti Aminah']), 'Terdaftar')
        ->assertSeeIn(calCard($appointments['Budi Santoso']), 'Budi Santoso');

    expect($page->script('() => location.pathname'))->toBe('/staff/dashboard')
        ->and($page->script('() => document.querySelector(\'[role="region"][aria-label="Kalender sesi"]\') !== null'))->toBeTrue()
        ->and($page->script('() => document.querySelectorAll("main h1").length'))->toBe(1);
});

it('D-307: dokter dan admin tetap melihat dashboard lama, bukan kalender', function (string $role) {
    $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    $user = $role === 'doctor'
        ? User::factory()->doctor()->withCurrentConsent()->create()
        : User::factory()->adminOf($branch)->withCurrentConsent()->create();
    if ($role === 'doctor') {
        DoctorBranch::factory()->create(['doctor_id' => $user->doctor->id, 'branch_id' => $branch->id]);
    }
    test()->actingAs($user);

    $page = calPage()->assertMissing(CAL_FRAME)->assertMissing('@calendar-view');

    expect($page->script('() => document.querySelector("main h1").textContent'))->toBe('Dashboard');
})->with(['doctor', 'admin']);

it('NFR-01, design/04 §14.3, §14.5: 390/768/1440 tanpa scroll horizontal halaman; di 390 kalender bergeser di bingkainya; kartu ≥44px di ponsel', function () {
    [$assistant, , $branch, $session, $appointments] = calFixture(['Siti Aminah' => AppointmentStatus::Registered, 'Budi Santoso' => AppointmentStatus::Waiting]);
    calSecondDoctor($assistant, $branch, $session);

    foreach ([390 => 844, 768 => 1024, 1440 => 900] as $width => $height) {
        $page = calPage($width, $height)->assertPresent(CAL_FRAME);

        expect($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue("lebar {$width}: halaman tanpa scroll horizontal")
            ->and($page->script('() => document.body.scrollWidth <= window.innerWidth'))->toBeTrue("lebar {$width}: body tanpa scroll horizontal");

        $frame = $page->script('() => { const f = document.querySelector(\'[data-test="calendar-frame"]\'); return { scroll: f.scrollWidth, client: f.clientWidth, inside: f.getBoundingClientRect().right <= window.innerWidth }; }');
        expect($frame['inside'])->toBeTrue("lebar {$width}: bingkai kalender di dalam layar");

        if ($width === 390) {
            expect($frame['scroll'])->toBeGreaterThan($frame['client'], 'lebar 390: isi kalender lebih lebar dari bingkai');
            $page->script('() => { document.querySelector(\'[data-test="calendar-frame"]\').scrollLeft = 120; }');
            expect($page->script('() => document.querySelector(\'[data-test="calendar-frame"]\').scrollLeft'))->toBeGreaterThan(0, 'lebar 390: bingkai bergeser mendatar')
                ->and($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue('lebar 390: halaman tetap tanpa scroll horizontal setelah kalender digeser');

            $heights = $page->script('() => [...document.querySelectorAll(\'[data-test^="calendar-card-"]\')].map((card) => card.getBoundingClientRect().height)');
            expect($heights)->not->toBeEmpty('lebar 390: ada kartu');
            foreach ($heights as $cardHeight) {
                expect($cardHeight)->toBeGreaterThanOrEqual(44, 'lebar 390: target sentuh kartu ≥44px');
            }
        }
    }
});

it('design/07 §5, design/04 §14.5, §16.4: Tab ke kartu, panah antar-kartu, Enter membuka detail; Esc menutup panel teratas saja dan fokus kembali ke kartu', function () {
    [, , , , $appointments] = calFixture(['Siti Aminah' => AppointmentStatus::InService, 'Budi Santoso' => AppointmentStatus::Waiting]);
    $first = $appointments['Siti Aminah'];
    $second = $appointments['Budi Santoso'];
    // Wizard aktif hanya bila kunjungan + catatan ada.
    MedicalRecord::factory()->create(['visit_id' => Visit::factory()->create(['appointment_id' => $first->id])->id, 'complaint' => 'Sakit gigi']);

    $page = calPage();

    // Tab dari awal halaman sampai fokus mendarat di kartu aktif (roving tabindex: tepat satu kartu di urutan Tab).
    expect($page->script('() => document.querySelectorAll(\'[data-test^="calendar-card-"]:not([tabindex="-1"])\').length'))->toBe(1);
    $landed = false;
    for ($i = 0; $i < 40 && ! $landed; $i++) {
        $page->keys('html > body', ['Tab']);
        $landed = str_starts_with((string) $page->script(CAL_ACTIVE), 'calendar-card-');
    }
    expect($landed)->toBeTrue('Tab mencapai kartu kalender');
    $page->assertScript(CAL_ACTIVE, "calendar-card-{$first->id}");

    // Panah bawah/atas pindah antar-kartu dalam kolom; fokus terlihat (cincin) di kartu tujuan.
    $page->keys(calCard($first), ['ArrowDown'])->assertScript(CAL_ACTIVE, "calendar-card-{$second->id}")
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys(calCard($second), ['ArrowUp'])->assertScript(CAL_ACTIVE, "calendar-card-{$first->id}");

    // Enter membuka panel detail; fokus awal ke judul panel; kartu bertanda terbuka.
    $page->keys(calCard($first), ['Enter'])
        ->assertPresent(CAL_DETAIL)
        ->assertScript(calHas(CAL_DETAIL, 'Siti Aminah'), true)
        ->assertAttribute(calCard($first), 'aria-expanded', 'true')
        ->assertScript('() => document.activeElement?.tagName', 'H2');

    // Tumpukan dua panel: Esc menutup hanya panel teratas (wizard), detail tetap terbuka.
    $page->click('button:has-text("Edit catatan pemeriksaan")')->assertPresent(CAL_WIZARD)->assertSeeIn(CAL_WIZARD, 'Catatan Pemeriksaan');
    // Esc baru dikirim setelah fokus awal mendarat di judul wizard (tanda lapisan Radix sudah siap), bukan sekadar DOM ada.
    $page->assertScript('() => document.activeElement?.closest(\'[data-test="calendar-panel-wizard"]\') !== null && document.activeElement?.tagName === "H2"', true);
    $page->keys(CAL_WIZARD.' h2', ['Escape'])->assertMissing(CAL_WIZARD)->assertPresent(CAL_DETAIL);
    $page->assertScript('() => document.activeElement?.textContent?.includes("Edit catatan pemeriksaan") ?? false', true);

    // Esc lagi menutup detail; fokus kembali ke kartu pemicu.
    $page->keys(CAL_DETAIL.' h2', ['Escape'])->assertMissing(CAL_DETAIL)
        ->assertScript(CAL_ACTIVE, "calendar-card-{$first->id}")
        ->assertAttribute(calCard($first), 'aria-expanded', 'false');
});

it('design/04 §15–§17, D-312 U2/U3: klik kartu → detail (skeleton lalu isi) → wizard langkah 1 → Lanjut → langkah 2 → riwayat bertumpuk → ">" → Batal/Esc + dialog buang isian', function () {
    [, , , , $appointments] = calFixture(['Siti Aminah' => AppointmentStatus::InService]);
    $appointment = $appointments['Siti Aminah'];
    // Wizard aktif: kunjungan + catatan ada; tanpa delegasi asisten hanya mengirim permintaan (request_change).
    $visit = Visit::factory()->create(['appointment_id' => $appointment->id]);
    MedicalRecord::factory()->create(['visit_id' => $visit->id, 'complaint' => 'Sakit gigi', 'findings' => 'Karies']);

    $page = calPage();
    // Skeleton hanya sesaat: dicatat oleh pengamat DOM sebelum klik, lalu dibuktikan pernah muncul.
    $page->script('() => { window.__skeletonSeen = false; new MutationObserver(() => { if (document.querySelector(\'[data-test="appointment-detail-loading"]\')) { window.__skeletonSeen = true; } }).observe(document.body, { childList: true, subtree: true }); return true; }');

    $page->click(calCard($appointment))
        ->assertPresent(CAL_DETAIL)
        ->assertSeeIn(CAL_DETAIL, 'Detail Pendaftaran')
        ->assertSeeIn(CAL_DETAIL, $appointment->reference_number)
        ->assertScript(calHas(CAL_DETAIL, 'Siti Aminah'), true)
        ->assertMissing('@appointment-detail-loading')
        ->assertScript('() => window.__skeletonSeen', true);

    $page->click('button:has-text("Edit catatan pemeriksaan")');
    // Catatan sudah berisi → tombol hijau "Edit…"; langkah 1 terbuka dengan stepper.
    $page->assertPresent(CAL_WIZARD)
        ->assertSeeIn(CAL_WIZARD.' [aria-label="Langkah catatan pemeriksaan"]', 'LANGKAH 1')
        ->assertScript('() => document.querySelector(\'[data-test="calendar-panel-wizard"] [aria-label="Langkah catatan pemeriksaan"] li[aria-current="step"]\')?.textContent.includes("Langkah 1") ?? false', true)
        ->assertScript('() => document.querySelectorAll(\'[data-test="calendar-panel-wizard"] [aria-label="Langkah catatan pemeriksaan"] li[aria-current="step"]\').length', 1)
        ->assertPresent('#wizard-complaint');
    $page->click(CAL_WIZARD.' button:has-text("Lanjut")')
        ->assertScript('() => document.querySelector(\'[data-test="calendar-panel-wizard"] [aria-label="Langkah catatan pemeriksaan"] li[aria-current="step"]\')?.textContent.includes("Langkah 2") ?? false', true)
        ->assertPresent('#wizard-diagnosis');

    // Panel ketiga: riwayat kunjungan menumpuk di atas wizard; wizard menjadi inert.
    $page->click(CAL_WIZARD.' button:has-text("Lihat riwayat kunjungan")')
        ->assertPresent(CAL_HISTORY)
        ->assertSeeIn(CAL_HISTORY, 'Riwayat Kunjungan')
        ->assertScript('() => document.querySelector(\'[data-test="calendar-panel-wizard"]\').inert', true);
    expect($page->script('() => document.querySelectorAll(\'[data-test^="calendar-panel-"]:not([data-test="calendar-panel-overlay"])\').length'))->toBe(3);

    // ">" (Tutup panel) menutup hanya riwayat; wizard tetap di langkah 2.
    $page->click(CAL_HISTORY.' button[aria-label="Tutup panel"]')->assertMissing(CAL_HISTORY)->assertPresent(CAL_WIZARD)
        ->assertPresent('#wizard-diagnosis')
        ->assertScript('() => document.querySelector(\'[data-test="calendar-panel-wizard"]\').inert', false);

    // Isian tidak berubah: Batal menutup wizard tanpa dialog. Lalu buka lagi, ubah isian → Batal memunculkan dialog buang.
    $page->click(CAL_WIZARD.' button:has-text("Batal")')->assertMissing(CAL_WIZARD)->assertMissing('@discard-changes-dialog');
    $page->click('button:has-text("Edit catatan pemeriksaan")')->assertPresent(CAL_WIZARD)
        ->type('#wizard-complaint', ' kambuh')
        ->click(CAL_WIZARD.' button:has-text("Batal")')
        ->assertPresent('@discard-changes-dialog')
        ->assertSeeIn('@discard-changes-dialog', 'Buang isian yang belum disimpan?');
    // "Kembali" menutup dialog saja; wizard dan isiannya utuh. Esc pada wizard berisi menampilkan dialog lagi; "Buang" menutup wizard.
    $page->click('[data-test="discard-changes-dialog"] button:has-text("Kembali")')->assertMissing('@discard-changes-dialog')->assertPresent(CAL_WIZARD);
    expect($page->script('() => document.getElementById("wizard-complaint").value'))->toContain('kambuh');
    $page->keys('#wizard-complaint', ['Escape'])->assertPresent('@discard-changes-dialog');
    $page->click('[data-test="discard-changes-dialog"] button:has-text("Buang")')->assertMissing(CAL_WIZARD)->assertMissing('@discard-changes-dialog')->assertPresent(CAL_DETAIL);
    expect(MedicalRecord::query()->where('visit_id', $visit->id)->value('complaint'))->toBe('Sakit gigi');
});

it('03 §2.2 "Penyimpanan wizard", D-308, D-312 U2: simpan wizard direct sebagian → PATCH lalu permintaan perubahan; DB berubah; tombol menjadi "Edit catatan pemeriksaan ✓"', function () {
    [$assistant, $doctor, , , $appointments] = calFixture(['Siti Aminah' => AppointmentStatus::InService]);
    $appointment = $appointments['Siti Aminah'];
    // Delegasi hanya keluhan + hasil pemeriksaan (langsung); diagnosis dkk. lewat permintaan perubahan.
    [$visit, $record] = calExamFixture($assistant, $doctor, $appointment, ['complaint', 'findings']);
    $versionBefore = $record->version;

    $page = calPage()->click(calCard($appointment))->assertPresent(CAL_DETAIL)
        ->assertSeeIn(CAL_DETAIL, 'Edit catatan pemeriksaan');

    $page->click('button:has-text("Edit catatan pemeriksaan")')->assertPresent(CAL_WIZARD)
        ->assertSeeIn(CAL_WIZARD, 'langsung disimpan')
        ->assertPresent('#wizard-complaint')
        ->type('#wizard-complaint', 'Sakit gigi geraham kanan');
    $page->click(CAL_WIZARD.' button:has-text("Lanjut")')->assertPresent('#wizard-diagnosis')
        ->assertScript(calHas(CAL_WIZARD, 'Dikirim ke dokter sebagai permintaan.'), true)
        ->type('#wizard-diagnosis', 'Pulpitis irreversibel');
    $page->assertSeeIn(CAL_WIZARD, 'Menunggu dokter');
    $page->click(CAL_WIZARD.' button:has-text("Lanjut")')->click(CAL_WIZARD.' button:has-text("Lanjut")')
        ->assertPresent('#wizard-reason')
        ->type('#wizard-reason', 'Hasil pemeriksaan ulang')
        ->click(CAL_WIZARD.' button:has-text("Simpan")');

    // Wizard menutup; detail memuat ulang dengan ringkasan simpan dan tombol hijau tetap "Edit … ✓".
    $page->assertMissing(CAL_WIZARD)->assertPresent(CAL_DETAIL)
        ->assertSeeIn('@save-summary', 'Tersimpan:')
        ->assertSeeIn('@save-summary', 'Menunggu persetujuan dokter:')
        ->assertSeeIn(CAL_DETAIL.' button:has-text("Edit catatan pemeriksaan")', 'Edit catatan pemeriksaan');
    expect($page->script('() => document.querySelector(\'[data-test="calendar-panel-detail"] button.bg-success-solid\')?.textContent ?? null'))->toContain('Edit catatan pemeriksaan');

    $record->refresh();
    expect($record->complaint)->toBe('Sakit gigi geraham kanan')
        ->and($record->diagnosis)->toBe('Pulpitis') // di luar delegasi: tidak ditimpa langsung, hanya diusulkan
        ->and($record->version)->toBeGreaterThan($versionBefore);
    $request = MedicalChangeRequest::query()->where('medical_record_id', $record->id)->sole();
    expect($request->requested_by_user_id)->toBe($assistant->id)
        ->and($request->proposed_values)->toMatchArray(['diagnosis' => 'Pulpitis irreversibel'])
        ->and($request->reason)->toBe('Hasil pemeriksaan ulang');
});

it('design/04 §17, 03 §2.2: aksi status dari dropdown (check-in) mengubah status kartu tanpa pindah halaman', function () {
    [, , , , $appointments] = calFixture(['Siti Aminah' => AppointmentStatus::Registered]);
    $appointment = $appointments['Siti Aminah'];

    $page = calPage();
    $page->script('() => { window.__calendarMark = "tetap"; return true; }');
    $page->click(calCard($appointment))->assertPresent(CAL_DETAIL)
        ->assertScript(calHas(CAL_DETAIL, 'Terdaftar'), true)
        ->click(CAL_DETAIL.' button[aria-label="Status: Terdaftar"]')
        ->assertSeeIn('[role="menu"]', 'Check-in')
        ->click('[role="menuitem"]:has-text("Check-in")');

    // Kartu di kalender dan badge di panel berganti; tanpa navigasi (penanda window tetap, path sama, panel tetap terbuka).
    $page->assertSeeIn(calCard($appointment), 'Menunggu')
        ->assertPresent(CAL_DETAIL)
        ->assertScript('() => window.__calendarMark ?? null', 'tetap')
        ->assertScript('() => location.pathname', '/staff/dashboard');
    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Waiting);
});

it('N2, design/04 §14.4, §16.3, §19, D-309, D-312 U5: ruang kosong → panel walk-in → daftar pasien → ringkasan sukses → "Selesai" → kartu baru tersorot "Baru"', function () {
    [, , , $session] = calFixture(['Budi Santoso' => AppointmentStatus::Registered]);
    $patient = Patient::factory()->create(['name' => 'Siti Aminah', 'phone' => '6281234567890']);

    $page = calPage()->assertPresent('@calendar-free-space')
        ->assertSeeIn('@calendar-free-space', 'Daftarkan pasien (sisa 4)')
        ->click('@calendar-free-space')
        ->assertPresent(CAL_WALK_IN)
        ->assertSeeIn(CAL_WALK_IN.' h2', 'Daftarkan pasien')
        ->assertSeeIn('@walk-in-session', 'drg. Rina Wijaya')
        ->assertSeeIn('@walk-in-session', 'Cabang Utama')
        ->assertSeeIn('@walk-in-session', 'Sisa kuota 4');

    // Tombol daftar nonaktif beralasan sampai pasien dipilih dan identitas dicek (pola halaman walk-in).
    $page->assertSeeIn('#walk-in-reason', 'Pilih pasien dulu');
    $page->type('#walk-in-search', 'Siti')->click('@walk-in-search-submit')
        ->click("@walk-in-result-{$patient->id}")
        ->assertSeeIn('@walk-in-selected-patient', 'Siti Aminah')
        ->assertSeeIn('#walk-in-reason', 'Centang "Identitas pasien sudah dicek" dulu');
    $page->click('#booking-identity-verified')->assertMissing('#walk-in-reason')
        ->click(CAL_WALK_IN.' footer button:has-text("Daftarkan pasien")');

    // Ringkasan sukses di panel yang sama; fokus pindah ke judul sukses; kuota di kalender sudah berkurang oleh reload.
    $page->assertPresent('@walk-in-success')
        ->assertSeeIn('@walk-in-success', 'Pasien terdaftar')
        ->assertSeeIn('@walk-in-success', 'Siti Aminah')
        ->assertSeeIn('@walk-in-success', 'Nomor antrean 2')
        ->assertScript('() => document.activeElement?.tagName', 'H3');
    $appointment = Appointment::query()->where('patient_id', $patient->id)->sole();
    expect($appointment->status)->toBe(AppointmentStatus::Registered)->and($appointment->queue_number)->toBe(2);

    // "Selesai" menutup panel; kartu baru ada dan tersorot "Baru"; kartu lama tidak.
    $page->click('[data-test="walk-in-success"] ~ footer button:has-text("Selesai")')->assertMissing(CAL_WALK_IN)
        ->assertPresent(calCard($appointment))
        ->assertSeeIn(calCard($appointment), 'Baru')
        ->assertSeeIn("@calendar-session-{$session->id}", 'Terisi 2/5');
    // N2 (pengecualian §16.3): fokus ada di KARTU BARU, bukan di tombol walk-in.
    $page->assertScript(CAL_ACTIVE, "calendar-card-{$appointment->id}");
    expect($page->script('() => [...document.querySelectorAll(\'[data-test^="calendar-card-"]\')].filter((card) => card.textContent.includes("Baru")).length'))->toBe(1);
});

it('D-309, 03 §2.2: ruang kosong saat kuota penuh menampilkan alasan dari server dan tidak bisa membuka walk-in', function () {
    [, , , $session] = calFixture(['Siti Aminah' => AppointmentStatus::Registered, 'Budi Santoso' => AppointmentStatus::Waiting], 2);

    $page = calPage()
        ->assertSeeIn("@calendar-session-header-{$session->id}", 'Penuh')
        ->assertSeeIn('@calendar-free-space', 'Kuota penuh.')
        ->assertAttribute('@calendar-free-space', 'aria-disabled', 'true');

    expect($page->script('() => document.querySelector(\'[data-test="calendar-free-space"]\').tagName'))->not->toBe('BUTTON');
    $page->click('@calendar-free-space')->assertMissing(CAL_WALK_IN);
});

it('P-LAPORAN §4, 03 §2.2 "Polling": reload berkala tidak memutus panel yang terbuka dan kartu di belakangnya diperbarui', function () {
    [, , , $session, $appointments] = calFixture(['Siti Aminah' => AppointmentStatus::Registered]);
    $appointment = $appointments['Siti Aminah'];

    $page = calPage()->assertSeeIn('@calendar-count', '1 janji temu');
    $page->script('() => { window.__pollingMark = "tetap"; return true; }');
    $page->click(calCard($appointment))->assertPresent(CAL_DETAIL)->assertScript(calHas(CAL_DETAIL, 'Siti Aminah'), true);

    // Pendaftaran baru muncul di server saat panel terbuka. Interval polling kalender 10 dtk (POLLING_INTERVAL_SLOW_MS)
    // lebih lama dari batas assertion 5 dtk, jadi satu `wait(11)` menunggu satu siklus penuh (08 §3 butir 6: alasan ditulis).
    $other = calAppointment($session, 'Budi Santoso', AppointmentStatus::Waiting, 2);
    $page->wait(11);

    $page->assertSeeIn('@calendar-count', '2 janji temu')
        ->assertPresent(calCard($other))
        ->assertPresent(CAL_DETAIL)
        ->assertScript(calHas(CAL_DETAIL, 'Siti Aminah'), true)
        ->assertAttribute(calCard($appointment), 'aria-expanded', 'true')
        ->assertScript('() => document.activeElement?.tagName', 'H2')
        ->assertScript('() => window.__pollingMark ?? null', 'tetap')
        ->assertScript('() => location.pathname', '/staff/dashboard');
    expect($page->script('() => document.querySelector(\'[data-test="calendar-panel-detail"]\').inert'))->toBeFalse();
});

it('N2, design/04 §16.3, D-312 U6: sesi 30 menit — setelah walk-in sukses dan "Selesai", fokus di kartu baru "Baru" dan kartu itu terlihat di area tampak blok', function () {
    [, , , $session, $appointments] = calFixture([
        'Budi Santoso' => AppointmentStatus::Registered, 'Dewi Lestari' => AppointmentStatus::Waiting, 'Rahmat Hidayat' => AppointmentStatus::Registered,
    ], 6, 30);
    $patient = Patient::factory()->create(['name' => 'Siti Aminah', 'phone' => '6281234567890']);

    $page = calPage()->assertPresent('@calendar-free-space')->click('@calendar-free-space')->assertPresent(CAL_WALK_IN);
    $page->type('#walk-in-search', 'Siti')->click('@walk-in-search-submit')
        ->click("@walk-in-result-{$patient->id}")->assertSeeIn('@walk-in-selected-patient', 'Siti Aminah')
        ->click('#booking-identity-verified')
        ->click(CAL_WALK_IN.' footer button:has-text("Daftarkan pasien")')
        ->assertPresent('@walk-in-success');
    $appointment = Appointment::query()->where('patient_id', $patient->id)->sole();

    $page->click('[data-test="walk-in-success"] ~ footer button:has-text("Selesai")')->assertMissing(CAL_WALK_IN)
        ->assertPresent(calCard($appointment))
        ->assertSeeIn(calCard($appointment), 'Baru')
        ->assertScript(CAL_ACTIVE, "calendar-card-{$appointment->id}");

    // Terlihat penuh di area isi blok (wadah gulir kartu), setelah gulir "nearest" selesai.
    $page->assertScript(<<<'JS'
        () => {
            const card = document.activeElement;
            const body = card?.closest('[aria-label^="Pasien sesi"]');
            if (! card || ! body) {
                return false;
            }
            const c = card.getBoundingClientRect();
            const b = body.getBoundingClientRect();

            return c.height > 0 && c.top >= b.top - 0.5 && c.bottom <= b.bottom + 0.5;
        }
        JS, true);
    expect($page->script('() => document.querySelectorAll(\'[data-test^="calendar-card-"]\').length'))->toBe(4)
        ->and(count($appointments))->toBe(3)
        ->and($session->fresh()->capacity)->toBe(6);
});
