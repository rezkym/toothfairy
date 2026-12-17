<?php

use App\Enums\AppointmentStatus;
use App\Enums\SessionDelayReason;
use App\Models\AppointmentSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Pest\Browser\Playwright\Playwright;

require_once __DIR__.'/AssistantCalendarHelpers.php';

// Jam test dibekukan ke 12.00 WIB hari ini (`calFreezeClock`): sesi uji berakhir sebelum jam itu sehingga sudah melewati jam praktik.
beforeEach(fn () => calFreezeClock());

/**
 * PK-37, D-523, D-783, D-784: penanda "Melewati jam praktik, N pasien belum dilayani" di kalender asisten (domains/08-assistant-calendar/ui-calendar-grid.md §3.1,
 * ui-panels.md §3.10, spec.md §4.14). Aturan kapan penanda ada milik Antrean (domains/05-queue/spec.md §Lewat jam praktik) dan sudah dibuktikan Feature;
 * di sini hanya yang butuh browser nyata: penanda tidak terpotong di 390/768/1440, nama aksesibel, panel detail, muncul lewat polling tanpa muat ulang,
 * dan bentuk lipat di lajur Minggu yang sempit.
 */

/** Jam WIB hari ini (`H:i`) sebagai waktu UTC; jam dibekukan, jadi "hari ini" tetap hari sesi. */
function calPastAt(string $time): CarbonImmutable
{
    return CarbonImmutable::parse(CarbonImmutable::now('Asia/Jakarta')->toDateString().' '.$time, 'Asia/Jakarta')->utc();
}

/** Tanda jadwal mundur aktif langsung di database seperti dari halaman antrean (domains/05-queue/backend.md §5). */
function calPastMarkDelay(AppointmentSession $session, int $minutes = 40): void
{
    $session->forceFill([
        'delay_minutes' => $minutes, 'delay_reason' => SessionDelayReason::DoctorLate, 'delay_note' => null,
        'delay_set_by_user_id' => User::factory()->create(['name' => 'Rina Pemasang'])->id, 'delay_set_at' => now(),
    ])->save();
}

/** Ekspresi JS: penanda `$selector` terpotong (isi lebih lebar dari kotaknya). */
function calPastClipped(string $selector): string
{
    return '() => { const el = document.querySelector('.json_encode($selector).'); return el.scrollWidth > el.clientWidth + 1; }';
}

it('B1, D-783, D-784, NFR-01 K1 (D-111): sesi yang melewati jam praktik menampilkan penanda di pita dan panel detail — ikon + teks, tidak terpotong, nama aksesibel memuat jumlahnya, tanpa gulir mendatar di 390/768/1440; bersama jadwal mundur kedua penanda tampil', function () {
    [, , , $session, $appointments] = calFixture(['Siti Aminah' => AppointmentStatus::Registered, 'Budi Santoso' => AppointmentStatus::Waiting]);
    $session->update(['starts_at' => calPastAt('09:00'), 'ends_at' => calPastAt('11:00')]);
    $past = "[data-test=\"calendar-session-past-hours-{$session->id}\"]";
    $delay = "[data-test=\"calendar-session-delay-{$session->id}\"]";
    $band = "@calendar-session-{$session->id}";

    $page = null;
    foreach ([390, 768, 1440] as $width) {
        $page = calPage($width, 900, '/dashboard', $page)->assertPresent($past)
            ->assertAttributeContains($band, 'aria-label', ', melewati jam praktik, 2 pasien belum dilayani')
            ->assertAttributeContains($band, 'title', ', melewati jam praktik, 2 pasien belum dilayani');

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}: tanpa gulir mendatar")
            ->and($page->script("() => document.querySelector('{$past} svg') !== null"))->toBeTrue("lebar {$width}: ikon penanda")
            ->and($page->script(calPastClipped($past)))->toBeFalse("lebar {$width}: penanda tidak terpotong");
    }

    // Kolom Hari yang lega di 1440: kalimat penuh; panel detail memuat baris yang sama di kotak Sesi.
    $page->assertSeeIn($past, 'Melewati jam praktik, 2 pasien belum dilayani');
    $page->click(calCard($appointments['Siti Aminah']))->assertPresent(CAL_DETAIL)
        ->assertSeeIn('@appointment-detail-session-past-hours', 'Melewati jam praktik, 2 pasien belum dilayani');

    // Bersama jadwal mundur: kedua penanda tampil berurutan, tidak terpotong, di tiga lebar.
    calPastMarkDelay($session);
    foreach ([390, 768, 1440] as $width) {
        $page = calPage($width, 900, '/dashboard', $page)->assertPresent($past)->assertPresent($delay)
            ->assertAttributeContains($band, 'aria-label', ', jadwal mundur sekitar 40 menit, melewati jam praktik, 2 pasien belum dilayani');

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}: tanpa gulir mendatar (keduanya)")
            ->and($page->script(calPastClipped($past)))->toBeFalse("lebar {$width}: penanda lewat jam tidak terpotong")
            ->and($page->script(calPastClipped($delay)))->toBeFalse("lebar {$width}: penanda jadwal mundur tidak terpotong")
            ->and($page->script("() => !!(document.querySelector('{$delay}').compareDocumentPosition(document.querySelector('{$past}')) & Node.DOCUMENT_POSITION_FOLLOWING)"))->toBeTrue("lebar {$width}: jadwal mundur lalu lewat jam");
    }
    $page->click(calCard($appointments['Siti Aminah']))->assertPresent(CAL_DETAIL)
        ->assertPresent('@appointment-detail-session-delay')
        ->assertSeeIn('@appointment-detail-session-past-hours', 'Melewati jam praktik, 2 pasien belum dilayani');
});

it('B2, D-783, domains/08-assistant-calendar/ui.md §5 (memuat ulang): penanda muncul lewat polling kalender saat jam melewati akhir sesi, tanpa muat ulang halaman dan tanpa perubahan data', function () {
    [, , , $session] = calFixture(['Siti Aminah' => AppointmentStatus::Registered, 'Budi Santoso' => AppointmentStatus::Waiting]);
    $session->update(['starts_at' => calPastAt('10:00'), 'ends_at' => calPastAt('12:10')]);
    $past = "@calendar-session-past-hours-{$session->id}";

    $page = calPage()->assertPresent("@calendar-session-{$session->id}")->assertMissing($past);
    $page->script('() => { window.__pollingMark = "tetap"; return true; }');

    // Hanya jam yang maju melewati `ends_at`; database tidak diubah. Server browser test berjalan di proses yang sama (`calFreezeClock`).
    $this->travelTo(calPastAt('12:20'));

    // Polling kalender 10 dtk (POLLING_INTERVAL_SLOW_MS) lebih lama dari batas asersi bawaan 5 dtk; daripada `wait(11)`, batas asersi Pest Browser
    // dinaikkan sementara ke 15 dtk hanya untuk asersi ini (diulang otomatis sampai penanda muncul), lalu dikembalikan ke nilai semula.
    $timeout = Playwright::timeout();
    Playwright::setTimeout(15_000);
    try {
        $page->assertPresent($past);
    } finally {
        Playwright::setTimeout($timeout);
    }

    $page->assertSeeIn($past, 'Melewati jam praktik, 2 pasien belum dilayani')
        ->assertScript('() => window.__pollingMark ?? null', 'tetap')
        ->assertScript('() => location.pathname', '/staff/dashboard');
});

it('B3, D-783, domains/08-assistant-calendar/ui-calendar-grid.md §3.1: Minggu 1440 — dua sesi beririsan (lajur ±70px) dengan jadwal mundur dan lewat jam: label jam mulai + kuota dan ikon lewat jam saja; nama aksesibel tetap lengkap', function () {
    [, $doctor, $branch, $session] = calFixture(['Siti Aminah' => AppointmentStatus::Registered, 'Budi Santoso' => AppointmentStatus::Waiting]);
    $session->update(['starts_at' => calPastAt('09:00'), 'ends_at' => calPastAt('11:00')]);
    $other = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'capacity' => 5,
        'starts_at' => calPastAt('09:30'), 'ends_at' => calPastAt('11:30'),
    ]);
    calAppointment($other, 'Dewi Lestari', AppointmentStatus::Registered, 1);
    calPastMarkDelay($session);
    calPastMarkDelay($other);

    $page = calPage(1440, 900, '/staff/dashboard?view=week');
    $page->script('() => document.fonts.ready.then(() => true)');

    foreach ([[$session, '2/5', 2], [$other, '1/5', 1]] as [$item, $quota, $count]) {
        $past = "[data-test=\"calendar-session-past-hours-{$item->id}\"]";
        $band = "@calendar-session-{$item->id}";

        $page->assertPresent($past)
            ->assertMissing("@calendar-session-delay-{$item->id}")
            ->assertSeeIn("@calendar-session-label-{$item->id}", $quota)
            ->assertAttributeContains($band, 'aria-label', ", jadwal mundur sekitar 40 menit, melewati jam praktik, {$count} pasien belum dilayani");

        $look = $page->script("() => { const band = document.querySelector('[data-test=\"calendar-session-{$item->id}\"]').getBoundingClientRect(); const mark = document.querySelector('{$past}'); return { lane: band.width, text: mark.textContent, icon: mark.querySelector('svg') !== null }; }");

        expect($look['lane'])->toBeLessThan(80, "sesi {$item->id}: lajur Minggu beririsan sempit")
            ->and($look['text'])->toBe('', "sesi {$item->id}: ikon lewat jam saja")
            ->and($look['icon'])->toBeTrue("sesi {$item->id}: ikon penanda");
    }
    expect($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue('halaman tanpa gulir mendatar');
});
