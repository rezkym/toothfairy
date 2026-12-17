<?php

use App\Enums\SessionDelayReason;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * BOOK-01, domains/03-schedule-sessions/ui.md §1, DL-43; halaman `public/schedule` (domains/03-schedule-sessions/ui.md §2). Isi halaman, kosong "Belum ada sesi pada tanggal ini.", tombol
 * "Masuk untuk mendaftar" dan pemilih cabang dibuktikan Vitest `pages/public/schedule.test.tsx`; filter server (D-105) dibuktikan Feature
 * `PublicScheduleTest`. Di sini hanya alur keyboard (§5A) dan ukuran/target sentuh.
 */
const PUBLIC_SESSION_LIST = '[data-test="session-list"]';

/** Cabang WIB + dokter aktif; sesi dibuat pada hari esok lokal cabang (jam nyata, browser tidak memakai travelTo). */
function publicPractice(string $branchName = 'Cabang Utama', string $doctorName = 'drg. Rina Wijaya'): DoctorBranch
{
    $branch = Branch::factory()->create(['name' => $branchName, 'timezone' => 'Asia/Jakarta']);
    $doctor = Doctor::factory()->create(['display_name' => $doctorName]);

    return DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
}

function publicTomorrow(int $days = 1): string
{
    return CarbonImmutable::now('Asia/Jakarta')->addDays($days)->format('Y-m-d');
}

/** @param array<string, mixed> $attributes */
function publicSession(DoctorBranch $practice, string $localTime, array $attributes = [], int $days = 1): AppointmentSession
{
    $startsAt = CarbonImmutable::parse(publicTomorrow($days).' '.$localTime, 'Asia/Jakarta')->utc();

    return AppointmentSession::factory()->create([
        'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id,
        'starts_at' => $startsAt, 'ends_at' => $startsAt->addHours(4), 'capacity' => 5,
        ...$attributes,
    ]);
}

function publicPage(string $query = '', int $width = 1440): mixed
{
    return visit('/jadwal'.$query)->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

it('06-testing-pola-browser.md §Keyboard saja, design/06-accessibility.md §Fokus keyboard: alur keyboard — Tab berurutan, fokus terlihat, panah memilih tanggal', function () {
    $practice = publicPractice();
    publicSession($practice, '08:00');
    publicSession($practice, '13:00', days: 2);

    $page = publicPage();
    $page->script('() => document.querySelector(\'[data-test="login-to-book"]\').focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    $page->keys('@login-to-book', ['Tab'])->assertScript('document.activeElement.id', 'branch');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    // Hari ini tanpa sesi, jadi kartu esok yang bisa di-Tab (domains/04-booking/ui.md §3.1, design/06-accessibility.md §Tabel, kontrol, dan pemilih tanggal); panah kanan pindah ke lusa yang bersesi.
    $page->script('() => document.querySelector(\'[role="radiogroup"][aria-label="Pilih tanggal"] [tabindex="0"]\').focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('[role="radiogroup"][aria-label="Pilih tanggal"] [tabindex="0"]', ['ArrowRight'])
        ->assertQueryStringHas('date', publicTomorrow(2))
        ->assertSeeIn(PUBLIC_SESSION_LIST, '13.00–17.00 WIB');
});

it('NFR-01, design/03-layout-navigation.md §6, design/04-components/01-buttons-forms.md §1: tanpa scroll horizontal, satu h1, target sentuh sesuai lebar', function () {
    $practice = publicPractice('Cabang Dengan Nama Yang Cukup Panjang Sekali Untuk Menguji Tata Letak');
    $session = publicSession($practice, '08:00');

    $page = visit('/jadwal?date='.publicTomorrow());

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertSeeIn("@session-card-{$session->id}", '08.00–12.00 WIB');

        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="login-to-book"]\').getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($page->script('() => Math.round(document.getElementById("branch").getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}");
    }
});

it('D-716, D-703, domains/03-schedule-sessions/ui.md §2, domains/05-queue/spec.md §4: jadwal publik hanya memberi kalimat jadwal mundur pada kartu yang bertanda hari ini — kartu lain tanpa kalimat, tanpa alasan, catatan, atau pemasang, tanpa scroll horizontal di 390/768/1440', function () {
    $practice = publicPractice();
    $today = CarbonImmutable::now('Asia/Jakarta')->format('Y-m-d');
    $startsAt = CarbonImmutable::now('UTC')->subMinutes(30)->startOfMinute()->max(CarbonImmutable::now('Asia/Jakarta')->startOfDay()->utc());
    $marked = AppointmentSession::factory()->create([
        'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id, 'capacity' => 5,
        'starts_at' => $startsAt, 'ends_at' => $startsAt->addMinutes(20),
    ]);
    Appointment::factory()->registered()->create(['appointment_session_id' => $marked->id, 'queue_number' => 1, 'sort_order' => 1]);
    $marked->forceFill([
        'delay_minutes' => 40, 'delay_reason' => SessionDelayReason::Other, 'delay_note' => 'Catatan internal rahasia',
        'delay_set_by_user_id' => User::factory()->create(['name' => 'Rina Pemasang'])->id, 'delay_set_at' => now(),
    ])->save();
    // Halaman jadwal hanya menampilkan sesi satu dokter pada satu cabang, jadi sesi tanpa tanda milik dokter yang sama; sesi tidak boleh beririsan,
    // maka keduanya pendek dan berurutan (20 menit): sesi kedua mulai paling lambat 10 menit lalu, tetap hari ini WIB pada jam berapa pun (D-798).
    $plain = AppointmentSession::factory()->create([
        'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id, 'capacity' => 5,
        'starts_at' => $startsAt->addMinutes(20), 'ends_at' => $startsAt->addMinutes(40),
    ]);

    $page = null;
    // Jarak kuota dari sudut kanan atas kartu (piksel bulat): [kanan, atas].
    $quotaOffset = function (int $sessionId) use (&$page): array {
        return $page->script("() => { const card = document.querySelector('[data-test=\"session-card-{$sessionId}\"]'); const quota = [...card.querySelectorAll('span')].find((el) => /^\\d+ dari \\d+\$/.test(el.textContent.trim()) && el.children.length === 0).parentElement; const c = card.getBoundingClientRect(); const q = quota.getBoundingClientRect(); return [Math.round(c.right - q.right), Math.round(q.top - c.top)]; }");
    };
    foreach ([390, 768, 1440] as $width) {
        $page = ($page ?? visit('/jadwal?date='.$today))->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertSeeIn("@session-card-delay-{$marked->id}", 'Pelayanan diperkirakan mundur sekitar 40 menit. Terima kasih atas kesabaran Anda.')
            ->assertMissing("@session-card-delay-{$plain->id}")
            ->assertPresent("@session-card-{$plain->id}")
            ->assertDontSee('Lainnya')
            ->assertDontSee('Catatan internal rahasia')
            ->assertDontSee('Rina Pemasang');

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}")
            ->and($page->script("() => document.querySelector('[data-test=\"session-card-{$marked->id}\"]').contains(document.querySelector('[data-test=\"session-card-delay-{$marked->id}\"]'))"))->toBeTrue("lebar {$width}: kalimat di dalam kartu bertanda")
            ->and($page->script("() => { const el = document.querySelector('[data-test=\"session-card-delay-{$marked->id}\"]'); const card = document.querySelector('[data-test=\"session-card-{$marked->id}\"]'); return el.getBoundingClientRect().right <= card.getBoundingClientRect().right + 1; }"))->toBeTrue("lebar {$width}: kalimat tidak keluar kartu")
            // Kuota ("N dari M / sisa kuota") tetap di kanan atas kartu bertanda, sama dengan kartu tetangga tanpa tanda (domains/04-booking/ui.md §3.1, kalimat di kolom kiri).
            ->and($quotaOffset($marked->id))->toBe($quotaOffset($plain->id), "lebar {$width}: letak kuota kartu bertanda sama dengan kartu tanpa tanda");
    }
});
