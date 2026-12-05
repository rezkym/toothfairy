<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * BOOK-17; halaman `staff/dashboard` bagian pengingat (design/06 §4 butir (1), kontrak D-123, teks D-124): alert warning
 * "N pendaftaran menunggu untuk sesi hari ini" + "Tinjau" ke `staff.approvals.index`, h1/judul "Dashboard", tanpa
 * alert pada 0, pengalihan `/dashboard` untuk staf, menu Dashboard aktif, keyboard D-114, K1 390/768/1440 (08 §3, D-111).
 * Waktu nyata: browser tidak memakai travelTo. Isi lain (kartu angka, sesi hari ini) adalah T5.7, bukan di sini.
 */
const DASHBOARD_ALERT = '[data-test="dashboard-pending-alert"]';
const DASHBOARD_REVIEW = '[data-test="dashboard-review"]';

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

    // Fokus ke elemen tepat sebelum "Tinjau" dalam urutan Tab, lalu satu Tab (tanpa loop Tab buta, 08 §3 butir 6 [D-402]).
    $page->script(<<<'JS'
        () => {
            const focusable = [...document.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])')]
                .filter((element) => element.getClientRects().length > 0);
            const target = focusable.findIndex((element) => element.dataset.test === 'dashboard-review');
            focusable[target - 1].focus();
        }
        JS);
    $page->keys('html > body', ['Tab']);

    $page->assertScript('() => document.activeElement.dataset.test', 'dashboard-review')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('html > body', ['Enter']);
    $page->assertPathIs('/staff/approvals');
});

it('BOOK-17, D-124, design/06 §4, K1: alert dan tombol Tinjau rapi di 390/768/1440 tanpa scroll horizontal', function () {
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
            // Ponsel: tombol utama melebar mengikuti isi alert (design/06 §4 butir ponsel).
            expect($box['buttonWidth'])->toBeGreaterThan(200, "lebar {$width}: tombol tidak melebar");
        }
    }
});
