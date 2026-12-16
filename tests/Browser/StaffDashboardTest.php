<?php

use App\Enums\AppointmentStatus;
use App\Enums\SessionAttentionReason;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;

require_once __DIR__.'/AssistantCalendarHelpers.php';

/**
 * BOOK-17; halaman `staff/dashboard` bagian pengingat (domains/04-booking/ui.md §2.7 butir 1, kontrak D-123, teks D-124): alert warning
 * "N pendaftaran menunggu untuk sesi hari ini" + "Tinjau" ke `staff.approvals.index`, h1/judul "Dashboard", tanpa
 * alert pada 0, pengalihan `/dashboard` untuk staf, menu Dashboard aktif, keyboard D-114, K1 390/768/1440 (06-testing-pola-browser.md §Pola K1: satu kunjungan, tiga lebar, D-111).
 * Waktu nyata: browser tidak memakai travelTo. Isi lain (kartu angka, sesi hari ini) adalah T5.7, bukan di sini.
 */
const DASHBOARD_ALERT = '[data-test="dashboard-pending-alert"]';
const DASHBOARD_REVIEW = '[data-test="dashboard-review"]';
const DASHBOARD_ATTENTION = '[data-test="dashboard-needs-attention"]';
// Dialog Tandai Tidak Hadir sudah terbuka dan diam (satu dialog, `data-state` open, tanpa animasi berjalan); pola sama dengan `NO_SHOW_DIALOG_SETTLED` di StaffQueueShowTest.php.
const DASHBOARD_NO_SHOW_SETTLED = '() => { const dialogs = document.querySelectorAll(\'[data-test="mark-no-show-dialog"]\'); if (dialogs.length !== 1) { return false; } const dialog = dialogs[0]; const overlay = document.querySelector(\'[data-slot="dialog-overlay"]\'); const animations = [...dialog.getAnimations({ subtree: true }), ...(overlay === null ? [] : overlay.getAnimations({ subtree: true }))]; return dialog.dataset.state === "open" && animations.every((animation) => animation.playState !== "running"); }';
const DASHBOARD_NO_SHOW_CLOSED = '() => document.querySelectorAll(\'[role="dialog"]\').length === 0';

/** Dokter pemilik praktik di satu cabang WIB. */
function dashboardDoctor(): User
{
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create(['name' => 'Cabang Cempaka', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    test()->actingAs($owner);

    return $owner;
}

/** Sesi berjalan (prioritas) dengan sejumlah pendaftaran menunggu. */
function dashboardPending(User $owner, int $count): void
{
    $practice = DoctorBranch::query()->where('doctor_id', $owner->doctor->id)->firstOrFail();
    $now = CarbonImmutable::now('UTC');
    $session = AppointmentSession::factory()->create([
        'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id, 'capacity' => 10,
        'starts_at' => $now->subMinutes(10), 'ends_at' => $now->addMinutes(50),
    ]);
    Appointment::factory()->count($count)->create(['appointment_session_id' => $session->id]);
}

function dashboardPage(int $width = 1440, int $height = 900): mixed
{
    return visit('/dashboard')->resize($width, $height)->refresh()->assertNoJavaScriptErrors();
}

it('D-114, BOOK-17: keyboard saja — Tab sampai Tinjau dengan cincin fokus, Enter membuka daftar persetujuan', function () {
    dashboardPending(dashboardDoctor(), 1);

    $page = dashboardPage()->assertSeeIn(DASHBOARD_ALERT, '1 pendaftaran menunggu untuk sesi hari ini');

    // Tab dari awal halaman sampai "Tinjau" terfokus (batas atas 80, berhenti begitu tercapai; 06-testing-pola-browser.md §Keyboard saja, D-114).
    tabUntilFocused($page, 'dashboard-review');

    $page->assertScript('() => document.activeElement.dataset.test', 'dashboard-review')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('html > body', ['Enter']);
    $page->assertPathIs('/staff/approvals');
});

it('BOOK-17, D-124, domains/04-booking/ui.md §2.7, K1: alert dan tombol Tinjau rapi di 390/768/1440 tanpa scroll horizontal', function () {
    dashboardPending(dashboardDoctor(), 3);

    $page = visit('/dashboard')->assertNoJavaScriptErrors();
    foreach ([390 => 844, 768 => 1024, 1440 => 900] as $width => $height) {
        $page->resize($width, $height)->refresh()->assertNoJavaScriptErrors()->assertSeeIn(DASHBOARD_ALERT, '3 pendaftaran menunggu untuk sesi hari ini');

        $box = $page->script(<<<'JS'
            () => {
                const alert = document.querySelector('[data-test="dashboard-pending-alert"]').getBoundingClientRect();
                const button = document.querySelector('[data-test="dashboard-review"]').getBoundingClientRect();
                return {
                    overflow: document.documentElement.scrollWidth > window.innerWidth,
                    alertInside: alert.left >= 0 && alert.right <= window.innerWidth,
                    buttonInsideAlert: button.left >= alert.left && button.right <= alert.right && button.bottom <= alert.bottom,
                    buttonHeight: Math.round(button.height),
                    buttonWidth: Math.round(button.width),
                    alertWidth: Math.round(alert.width),
                };
            }
            JS);

        expect($box['overflow'])->toBeFalse("lebar {$width}: scroll horizontal")
            ->and($box['alertInside'])->toBeTrue("lebar {$width}: alert keluar layar")
            ->and($box['buttonInsideAlert'])->toBeTrue("lebar {$width}: tombol keluar dari alert")
            ->and($box['buttonHeight'])->toBeGreaterThanOrEqual($width === 390 ? 44 : 40, "lebar {$width}: tinggi tombol");

        if ($width === 390) {
            // Ponsel: tombol utama melebar mengikuti isi alert (domains/04-booking/ui.md §2.7 butir 1, ponsel).
            expect($box['buttonWidth'])->toBeGreaterThan(200, "lebar {$width}: tombol tidak melebar");
        }
    }
});

/**
 * Admin cabang (memegang `schedules.manage` dan `queue.manage`) dengan dua jenis kartu "perlu ditangani" (D-698, domains/04-booking/ui.md §2.7 butir 1b):
 * satu sesi berpasien yang jadwalnya berubah, dan dua pasien tersisa di sesi yang sudah lewat, satu bernama panjang agar baris membungkus.
 * Nama dan jam tetap (jam dibekukan ke 12.00 WIB, `calFreezeClock`).
 *
 * @return array{long: string, short: string, attention: AppointmentSession}
 */
function dashboardAttention(): array
{
    $branch = Branch::factory()->create(['name' => 'Cabang Cempaka', 'timezone' => 'Asia/Jakarta']);
    $doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $doctorUser->doctor->update(['display_name' => 'drg. Sari']);
    DoctorBranch::factory()->create(['doctor_id' => $doctorUser->doctor->id, 'branch_id' => $branch->id]);
    test()->actingAs(User::factory()->adminOf($branch)->withCurrentConsent()->create());

    $coming = AppointmentSession::factory()->needingAttention(SessionAttentionReason::PatternChanged)->create([
        'doctor_id' => $doctorUser->doctor->id, 'branch_id' => $branch->id, 'capacity' => 5,
        'starts_at' => now()->addHours(2)->startOfMinute(), 'ends_at' => now()->addHours(3)->startOfMinute(),
    ]);
    Appointment::factory()->registered()->for($coming, 'session')->create(['queue_number' => 1, 'sort_order' => 1]);

    $passed = AppointmentSession::factory()->create([
        'doctor_id' => $doctorUser->doctor->id, 'branch_id' => $branch->id, 'capacity' => 10,
        'starts_at' => now()->subDays(2)->startOfMinute(), 'ends_at' => now()->subDays(2)->addHour()->startOfMinute(),
    ]);
    $names = ['long' => 'Maria Magdalena Christina Wulandari Kusumaningrum Pratiwi', 'short' => 'Budi Santoso'];
    $queue = 0;
    foreach ([[$names['long'], AppointmentStatus::Waiting], [$names['short'], AppointmentStatus::Late]] as [$name, $status]) {
        $queue++;
        Appointment::factory()->registered()->for($passed, 'session')->create([
            'status' => $status, 'queue_number' => $queue, 'sort_order' => $queue,
            'patient_id' => Patient::factory()->create(['name' => $name])->id,
        ]);
    }

    return [...$names, 'attention' => $coming];
}

it('PK-38, D-698, D-699, domains/04-booking/ui.md §2.7 butir 1b, design/04-components/03-tables-lists.md, design/06-accessibility.md §Fokus keyboard, K1: kartu "perlu ditangani" di dashboard rapi di 390/768/1440 (nama 14 px, tombol di bawah teks di bawah 1280 px dan di samping teks mulai 1280 px, tinggi tombol 44 px di ponsel) dan fokus kembali ke wadah isi saat baris terakhir ditandai Tidak Hadir', function () {
    calFreezeClock();
    $names = dashboardAttention();

    $page = visit('/dashboard')->assertNoJavaScriptErrors();
    foreach ([390 => 844, 768 => 1024, 1440 => 900] as $width => $height) {
        $page->resize($width, $height)->refresh()->assertNoJavaScriptErrors()->assertPresent(DASHBOARD_ATTENTION);

        $layout = $page->script(<<<'JS'
            () => {
                const card = document.querySelector('[data-test="dashboard-needs-attention"]');
                const rows = [...card.querySelectorAll('li')].filter((li) => li.textContent.includes('Tandai Tidak Hadir'));
                return {
                    overflow: document.documentElement.scrollWidth > window.innerWidth,
                    cardInside: card.getBoundingClientRect().left >= 0 && card.getBoundingClientRect().right <= window.innerWidth,
                    sessionRows: [...card.querySelectorAll('li')].filter((li) => li.textContent.includes('Lihat sesi')).length,
                    rows: rows.map((li) => {
                        const box = li.getBoundingClientRect();
                        const text = li.children[0].getBoundingClientRect();
                        const actions = li.children[1].getBoundingClientRect();
                        return {
                            name: li.children[0].querySelector('span').textContent,
                            nameSize: getComputedStyle(li.children[0].querySelector('span')).fontSize,
                            textWidth: Math.round(text.width),
                            rowWidth: Math.round(box.width),
                            actionsBelowText: actions.top >= text.bottom,
                            actionsBesideText: actions.left >= text.right && actions.top < text.bottom,
                            actionsInside: actions.right <= box.right + 1,
                            buttonHeights: [...li.children[1].querySelectorAll('a, button')].map((el) => Math.round(el.getBoundingClientRect().height)),
                        };
                    }),
                };
            }
            JS);

        expect($layout['overflow'])->toBeFalse("lebar {$width}: scroll horizontal")
            ->and($layout['cardInside'])->toBeTrue("lebar {$width}: kartu keluar layar")
            ->and($layout['sessionRows'])->toBe(1, "lebar {$width}: baris jenis sesi")
            ->and($layout['rows'])->toHaveCount(2, "lebar {$width}: baris pasien tersisa");

        foreach ($layout['rows'] as $row) {
            expect($row['nameSize'])->toBe('14px', "lebar {$width}: ukuran nama {$row['name']} (text-sm)")
                ->and($row['actionsInside'])->toBeTrue("lebar {$width}: tombol {$row['name']} keluar baris");
            foreach ($row['buttonHeights'] as $buttonHeight) {
                expect($buttonHeight)->toBeGreaterThanOrEqual($width === 390 ? 44 : 40, "lebar {$width}: tinggi tombol {$row['name']}");
            }
            if ($width < 1280) {
                // Di bawah 1280 px teks memakai lebar penuh baris dan tombol di bawahnya (D-698): teks tidak terjepit di 768 px.
                expect($row['actionsBelowText'])->toBeTrue("lebar {$width}: tombol {$row['name']} di bawah teks")
                    ->and($row['textWidth'])->toBeGreaterThanOrEqual($row['rowWidth'] - 1, "lebar {$width}: teks {$row['name']} terjepit");
            } else {
                expect($row['actionsBesideText'])->toBeTrue("lebar {$width}: tombol {$row['name']} di samping teks");
            }
        }
    }

    // Fokus: setelah baris terakhir ditandai Tidak Hadir kartu hilang, fokus jatuh ke wadah isi dashboard, bukan ke body (D-698).
    AppointmentSession::query()->whereKey($names['attention']->id)->update(['attention_reason' => null]);
    $page->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();
    foreach ([$names['long'], $names['short']] as $name) {
        $page->click(DASHBOARD_ATTENTION.' li:has-text("'.$name.'") button:has-text("Tandai Tidak Hadir")')
            ->assertScript(DASHBOARD_NO_SHOW_SETTLED, true)
            ->click('[data-test="mark-no-show-confirm"]')
            ->assertScript(DASHBOARD_NO_SHOW_CLOSED, true);
    }

    $page->assertMissing(DASHBOARD_ATTENTION)
        ->assertScript('() => document.activeElement?.dataset?.test ?? document.activeElement?.tagName', 'dashboard-content');
});
