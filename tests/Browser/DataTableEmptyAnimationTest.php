<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;

/**
 * D-305 (keputusan user 1 Des 2026): Data Table kosong menampilkan animasi Lottie dekoratif (aset lokal, tanpa permintaan
 * ke lottie.host) di atas kalimat kosong yang tidak berubah. 112px di ponsel, 144px mulai 768px, rata tengah di bingkai.
 * Komponen dan atribut dibuktikan di Vitest (`data-table.test.tsx`); di sini hanya yang butuh peramban sungguhan.
 */
const EMPTY_ANIMATION = '[data-slot="table-empty-animation"]';

/** Petugas dokter dengan satu pasien praktik; pencarian kata yang tidak ada membuat daftar kosong. */
function emptyAnimationDoctor(): void
{
    $doctor = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->doctor->id, 'branch_id' => $branch->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $doctor->doctor->id, 'branch_id' => $branch->id]);
    Appointment::factory()->create([
        'patient_id' => Patient::factory()->create(['name' => 'Siti Aminah'])->id,
        'appointment_session_id' => $session->id,
    ]);
    test()->actingAs($doctor);
}

/**
 * Halaman `$url` di `$width`. Pola K1 (06-testing-pola-browser.md §Pola K1: satu kunjungan, tiga lebar [D-111]): loop lebar memanggilnya dengan `$page = null` pada lebar pertama
 * (satu `visit`), lalu menyerahkan `$page` itu kembali pada lebar berikutnya (`resize` + `navigate`: pemuatan ulang penuh, jadi
 * hitungan permintaan `lottie.host` di `performance` mulai dari nol tiap lebar).
 */
function emptyAnimationPage(string $url, int $width, mixed $page = null): mixed
{
    $page = $page === null
        ? visit($url)->resize($width, 900)->refresh()
        : $page->resize($width, 900)->navigate($url);

    return $page->assertNoJavaScriptErrors()->assertPresent(EMPTY_ANIMATION.' svg');
}

/** Ukuran animasi, selisih tengahnya (dan tengah kalimat kosong) dari tengah bingkai, scroll horizontal halaman, dan permintaan ke lottie.host. */
const EMPTY_ANIMATION_SHAPE = <<<'JS'
() => {
    const box = document.querySelector('[data-slot="table-empty-animation"]').getBoundingClientRect();
    const frame = document.querySelector('[data-slot="table-frame"]').getBoundingClientRect();
    // Kalimat kosong bisa elemen (`<p>`) atau teks polos; Range mengukur keduanya.
    const range = document.createRange();
    range.selectNodeContents(document.querySelector('[data-slot="table-empty-animation"]').nextSibling);
    const message = range.getBoundingClientRect();
    const middle = (rect) => (rect.left + rect.right) / 2;

    return JSON.stringify({
        width: box.width,
        height: box.height,
        offCenter: Math.abs(middle(box) - middle(frame)),
        messageOffCenter: Math.abs(middle(message) - middle(frame)),
        pageScroll: document.documentElement.scrollWidth > window.innerWidth,
        lottieHostRequests: performance.getEntriesByType('resource').filter((entry) => entry.name.includes('lottie.host')).length,
    });
}
JS;

/** 112px di ponsel, 144px mulai 768px (`size-28` / `md:size-36`). */
const EMPTY_ANIMATION_SIZES = [390 => 112, 768 => 144, 1440 => 144];

/**
 * Selisih tengah dari tengah bingkai yang ditoleransi (px). Di 768px sel `TableCell` berpadding asimetris (kiri 12px, kanan 8px;
 * milik `ui/table`, bukan susunan animasi) sehingga isi sel bergeser 2px; di 390px dan 1440px selisihnya ≤1px.
 */
const EMPTY_ANIMATION_CENTER_SLACK = [390 => 1, 768 => 2, 1440 => 1];

/** Ukuran persegi sesuai lebar layar, animasi dan kalimat kosong rata tengah di bingkai (D-290 (2)), tanpa scroll, tanpa lottie.host. */
function expectEmptyAnimationShape(mixed $page, int $width, int $size): void
{
    $shape = json_decode($page->script(EMPTY_ANIMATION_SHAPE), true);

    expect($shape['width'])->toEqual($size)
        ->and($shape['height'])->toEqual($size)
        ->and($shape['offCenter'])->toBeLessThanOrEqual(EMPTY_ANIMATION_CENTER_SLACK[$width])
        ->and($shape['messageOffCenter'])->toBeLessThanOrEqual(EMPTY_ANIMATION_CENTER_SLACK[$width])
        ->and($shape['pageScroll'])->toBeFalse()
        ->and($shape['lottieHostRequests'])->toBe(0);
    $page->assertAttribute(EMPTY_ANIMATION, 'aria-hidden', 'true');
}

it('D-305: daftar pasien petugas tanpa hasil cari — animasi dan kalimat kosong di tengah bingkai, 112px di 390px dan 144px di 768/1440px, tanpa scroll horizontal dan tanpa permintaan ke lottie.host', function () {
    emptyAnimationDoctor();

    $page = null;
    foreach (EMPTY_ANIMATION_SIZES as $width => $size) {
        $page = emptyAnimationPage('/staff/patients?q=Tidak+Ada+Orang+Ini', $width, $page)
            ->assertPresent('[data-slot="table-empty"] '.EMPTY_ANIMATION)
            ->assertSeeIn('[data-test="patient-empty"]', 'Pasien tidak ditemukan.');

        expectEmptyAnimationShape($page, $width, $size);
    }
});

it('D-305: riwayat kunjungan pasien tanpa kunjungan — animasi tampil di atas "Belum ada riwayat kunjungan."', function () {
    test()->actingAs(User::factory()->patientWithSelfProfile()->withCurrentConsent()->create());

    $page = null;
    foreach (EMPTY_ANIMATION_SIZES as $width => $size) {
        $page = emptyAnimationPage('/visits', $width, $page)->assertSeeIn('[data-test="patient-visits"]', 'Belum ada riwayat kunjungan.');

        expectEmptyAnimationShape($page, $width, $size);
    }
});
