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

function emptyAnimationPage(string $url, int $width): mixed
{
    return visit($url)->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent(EMPTY_ANIMATION.' svg');
}

/** Ukuran animasi, selisih tengahnya dari tengah bingkai, scroll horizontal halaman, dan permintaan ke lottie.host. */
const EMPTY_ANIMATION_SHAPE = <<<'JS'
() => {
    const box = document.querySelector('[data-slot="table-empty-animation"]').getBoundingClientRect();
    const frame = document.querySelector('[data-slot="table-frame"]').getBoundingClientRect();

    return JSON.stringify({
        width: box.width,
        height: box.height,
        offCenter: Math.abs((box.left + box.right) / 2 - (frame.left + frame.right) / 2),
        pageScroll: document.documentElement.scrollWidth > window.innerWidth,
        lottieHostRequests: performance.getEntriesByType('resource').filter((entry) => entry.name.includes('lottie.host')).length,
    });
}
JS;

function emptyAnimationShape(mixed $page): array
{
    return json_decode($page->script(EMPTY_ANIMATION_SHAPE), true);
}

it('D-305: daftar pasien petugas tanpa hasil cari — animasi di tengah bingkai, 112px di 390px dan 144px di 1440px, kalimat kosong tetap, tanpa scroll horizontal dan tanpa permintaan ke lottie.host', function () {
    emptyAnimationDoctor();

    foreach ([390 => 112, 1440 => 144] as $width => $size) {
        $page = emptyAnimationPage('/staff/patients?q=Tidak+Ada+Orang+Ini', $width)->assertPresent('[data-slot="table-empty"] '.EMPTY_ANIMATION);
        $shape = emptyAnimationShape($page);

        expect($shape['width'])->toEqual($size)
            ->and($shape['height'])->toEqual($size)
            ->and($shape['offCenter'])->toBeLessThanOrEqual(1)
            ->and($shape['pageScroll'])->toBeFalse()
            ->and($shape['lottieHostRequests'])->toBe(0);
        $page->assertAttribute(EMPTY_ANIMATION, 'aria-hidden', 'true');
    }
});

it('D-305: riwayat kunjungan pasien tanpa kunjungan — animasi tampil di atas "Belum ada riwayat kunjungan."', function () {
    test()->actingAs(User::factory()->patientWithSelfProfile()->withCurrentConsent()->create());

    foreach ([390 => 112, 1440 => 144] as $width => $size) {
        $page = emptyAnimationPage('/visits', $width)->assertSeeIn('[data-test="patient-visits"]', 'Belum ada riwayat kunjungan.');
        $shape = emptyAnimationShape($page);

        expect($shape['width'])->toEqual($size)
            ->and($shape['offCenter'])->toBeLessThanOrEqual(1)
            ->and($shape['pageScroll'])->toBeFalse();
    }
});
