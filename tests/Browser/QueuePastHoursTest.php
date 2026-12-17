<?php

use App\Enums\AppointmentStatus;
use App\Enums\SessionDelayReason;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;

require_once __DIR__.'/AssistantCalendarHelpers.php';

/**
 * Tanda "Melewati jam praktik" di halaman Antrean petugas (domains/05-queue/ui.md §2, §5, §6; domains/05-queue/spec.md §Lewat jam praktik, D-523, D-781, D-782;
 * design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis; design/03-layout-navigation.md §5 dan §6). Isi komponen dan kalimatnya sudah dibuktikan Vitest
 * (`queue-past-hours-bar`, `pages/staff/queue/show`) dan angkanya Feature (`PastPracticeHoursTest`); di sini hanya yang butuh browser: tata letak 390/768/1440
 * dan polling tanpa muat ulang, tanpa memindah fokus/gulir, tanpa live region. Jam server dibekukan 12.00 WIB (`calFreezeClock`); jam browser tetap nyata.
 */
beforeEach(fn () => calFreezeClock());

const PAST_HOURS_BAR = '[data-test="queue-past-hours-bar"]';
const PAST_HOURS_FRESH = '[data-test="freshness-indicator"][data-state="fresh"]';
const PAST_HOURS_MARK_SET = '() => { window.__pastHoursMark = "tetap"; return true; }';
const PAST_HOURS_MARK = 'window.__pastHoursMark ?? null';

/** Dokter "drg. Rina Wijaya" berpraktik di "Cabang Utama" (WIB), masuk sebagai petugas. */
function pastHoursFixture(): DoctorBranch
{
    $staff = User::factory()->doctor()->withCurrentConsent()->create();
    $staff->doctor->update(['display_name' => 'drg. Rina Wijaya']);
    $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    $practice = DoctorBranch::factory()->create(['doctor_id' => $staff->doctor->id, 'branch_id' => $branch->id]);
    test()->actingAs($staff);

    return $practice;
}

/** Sesi hari ini (tanggal WIB) dari jam `$from` sampai `$to` waktu cabang. */
function pastHoursSession(DoctorBranch $practice, string $from, string $to): AppointmentSession
{
    $date = CarbonImmutable::now('Asia/Jakarta')->toDateString();

    return AppointmentSession::factory()->create([
        'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id, 'capacity' => 10,
        'starts_at' => CarbonImmutable::parse("{$date} {$from}", 'Asia/Jakarta')->utc(), 'ends_at' => CarbonImmutable::parse("{$date} {$to}", 'Asia/Jakarta')->utc(),
    ]);
}

function pastHoursRow(AppointmentSession $session, AppointmentStatus $status, int $number, string $name): Appointment
{
    return Appointment::factory()->registered()->create([
        'patient_id' => Patient::factory()->create(['name' => $name])->id,
        'appointment_session_id' => $session->id, 'status' => $status, 'queue_number' => $number, 'sort_order' => $number,
    ]);
}

/** Ubah status seperti aksi petugas lain; versi antrean naik supaya polling membawanya. */
function pastHoursSetStatus(Appointment $appointment, AppointmentStatus $status): void
{
    $appointment->update(['status' => $status]);
    $appointment->session->increment('queue_version');
}

it('D-782, domains/05-queue/ui.md §2 dan §6, NFR-01 K1 (D-111): 390/768/1440 — tanda lewat jam praktik dan jadwal mundur dua baris terpisah; lewat jam di bawah pemilih sesi dan di atas kartu angka, selebar kartu angka, tanpa gulir mendatar dan tanpa teks terpotong', function () {
    $practice = pastHoursFixture();
    $session = pastHoursSession($practice, '09:00', '11:45');
    pastHoursSession($practice, '13:00', '15:00');
    pastHoursRow($session, AppointmentStatus::Waiting, 1, 'Cici Rahma');
    pastHoursRow($session, AppointmentStatus::Waiting, 2, 'Budi Santoso');
    pastHoursRow($session, AppointmentStatus::Registered, 3, 'Ani Lestari');
    pastHoursRow($session, AppointmentStatus::InService, 4, 'Dodi Pratama');
    $session->forceFill([
        'delay_minutes' => 40, 'delay_reason' => SessionDelayReason::DoctorLate, 'delay_note' => null,
        'delay_set_by_user_id' => User::factory()->create(['name' => 'Rina Pemasang'])->id, 'delay_set_at' => now(),
    ])->save();
    $measure = <<<'JS'
        () => {
            const rect = (selector) => document.querySelector(selector)?.getBoundingClientRect() ?? null;
            const bar = document.querySelector('[data-test="queue-past-hours-bar"]');
            const text = bar.querySelector('p');

            return {
                overflow: document.documentElement.scrollWidth > window.innerWidth,
                delay: rect('[data-test="queue-delay-bar"]'),
                picker: rect('[data-test="queue-session-picker"]'),
                past: bar.getBoundingClientRect(),
                grid: document.querySelector('[data-test="queue-count-registered"]').parentElement.getBoundingClientRect(),
                fontSize: getComputedStyle(text).fontSize,
                clipped: [...bar.querySelectorAll('p')].filter((el) => el.scrollWidth > el.clientWidth + 1).length,
                barOverflow: bar.scrollWidth > bar.clientWidth + 1,
                text: text.textContent,
            };
        }
        JS;

    $page = null;
    foreach ([[390, 844], [768, 1024], [1440, 900]] as [$width, $height]) {
        $page = ($page ?? visit('/staff/queue?session_id='.$session->id))->resize($width, $height)->refresh()->assertNoJavaScriptErrors()
            ->assertPresent('@queue-delay-bar')->assertPresent(PAST_HOURS_BAR)
            ->assertSeeIn(PAST_HOURS_BAR, 'Melewati jam praktik, 3 pasien belum dilayani');
        $m = $page->script($measure);

        expect($m['overflow'])->toBeFalse("lebar {$width}: tanpa scroll horizontal")
            ->and($m['barOverflow'])->toBeFalse("lebar {$width}: baris tanpa gulir samping")
            ->and($m['clipped'])->toBe(0, "lebar {$width}: teks tidak terpotong")
            ->and($m['fontSize'])->toBe('14px', "lebar {$width}: teks 14px")
            ->and($m['delay']['bottom'])->toBeLessThanOrEqual($m['picker']['top'] + 1, "lebar {$width}: jadwal mundur di atas pemilih sesi")
            ->and($m['picker']['bottom'])->toBeLessThanOrEqual($m['past']['top'] + 1, "lebar {$width}: lewat jam di bawah pemilih sesi")
            ->and($m['past']['bottom'])->toBeLessThanOrEqual($m['grid']['top'] + 1, "lebar {$width}: lewat jam di atas kartu angka")
            ->and(abs($m['past']['width'] - $m['grid']['width']))->toBeLessThanOrEqual(1, "lebar {$width}: selebar kartu angka")
            ->and(abs($m['past']['left'] - $m['grid']['left']))->toBeLessThanOrEqual(1, "lebar {$width}: rata kiri dengan kartu angka");
    }
});

it('D-782, D-158, design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis, domains/05-queue/ui.md §5: tanda muncul lewat polling saat jam praktik lewat, turun saat pasien ditandai Tidak Hadir, dan hilang di pasien terakhir — tanpa muat ulang, tanpa live region, fokus dan gulir tetap, tabel kembali ke tempat semula', function () {
    $practice = pastHoursFixture();
    $session = pastHoursSession($practice, '09:00', '12:05');
    $cici = pastHoursRow($session, AppointmentStatus::Waiting, 1, 'Cici Rahma');
    $budi = pastHoursRow($session, AppointmentStatus::Waiting, 2, 'Budi Santoso');
    $ani = pastHoursRow($session, AppointmentStatus::Registered, 3, 'Ani Lestari');
    $tableTop = '() => Math.round(document.querySelector(\'[data-test="queue-table"]\').getBoundingClientRect().top + scrollY)';
    $focusState = '() => ({ focus: document.activeElement?.dataset.test ?? document.activeElement?.tagName, scroll: scrollY })';

    $page = visit('/staff/queue')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent(PAST_HOURS_FRESH)->assertMissing(PAST_HOURS_BAR);
    $page->script(PAST_HOURS_MARK_SET);
    $page->script("() => document.querySelector('[data-test=\"queue-menu-{$ani->id}\"]').focus()");
    $expectedTop = $page->script($tableTop);
    $before = $page->script($focusState);
    $version = $session->refresh()->queue_version;

    // Siklus 1: jam server melewati 12.05 tanpa perubahan database; polling membawa tanda.
    test()->travelTo(CarbonImmutable::parse(CarbonImmutable::now('Asia/Jakarta')->toDateString().' 12:06:00', 'Asia/Jakarta'));
    $page->assertSeeIn(PAST_HOURS_BAR, 'Melewati jam praktik, 3 pasien belum dilayani')->assertScript(PAST_HOURS_MARK, 'tetap');
    expect($session->refresh()->queue_version)->toBe($version)
        ->and($page->script($focusState))->toBe($before)
        ->and($page->script('() => document.querySelectorAll("main [aria-live]").length'))->toBe(0);

    // Siklus 2: satu pasien Tidak Hadir; angka turun.
    pastHoursSetStatus($budi, AppointmentStatus::NoShow);
    $page->assertSeeIn(PAST_HOURS_BAR, 'Melewati jam praktik, 2 pasien belum dilayani')->assertScript(PAST_HOURS_MARK, 'tetap');
    expect($page->script($focusState))->toBe($before);

    // Siklus 3: pasien terakhir selesai ditangani; baris hilang dan tabel kembali ke tempat semula.
    pastHoursSetStatus($cici, AppointmentStatus::NoShow);
    pastHoursSetStatus($ani, AppointmentStatus::NoShow);
    $page->assertMissing(PAST_HOURS_BAR)->assertScript(PAST_HOURS_MARK, 'tetap')->assertNoJavaScriptErrors();
    expect($page->script($tableTop))->toBe($expectedTop)
        ->and($page->script('() => document.querySelectorAll("main [aria-live]").length'))->toBe(0);
});
