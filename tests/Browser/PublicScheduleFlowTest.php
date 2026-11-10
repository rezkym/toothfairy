<?php

use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use Carbon\CarbonImmutable;

/**
 * BOOK-01, PRD §11.1, DL-43; halaman `public/schedule` (design/06 §2): kerangka publik design/03 §1, h1 "Jadwal dokter",
 * pemilih cabang + session-picker tanpa panel kanan, tombol "Masuk untuk mendaftar" ke login, kosong
 * "Belum ada sesi pada tanggal ini."; kartu sesi design/05 §3.3; kontrak D-105, keputusan tampilan D-107.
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

it('BOOK-01, design/06 §2: tamu membuka jadwal di kerangka publik dengan h1, tombol utama, cabang dan kartu sesi', function () {
    $practice = publicPractice();
    $open = publicSession($practice, '08:00');
    $closed = publicSession($practice, '16:00', ['state' => SessionState::Closed]);

    $page = publicPage('?date='.publicTomorrow())
        ->assertSeeIn('@public-top-bar', 'Masuk')
        ->assertSeeIn('@public-top-bar', 'Daftar akun')
        ->assertScript("document.querySelector('main h1').textContent", 'Jadwal dokter')
        ->assertSeeIn('label[for="branch"]', 'Cabang')
        ->assertSeeIn('#branch', 'Cabang Utama')
        ->assertPresent('[role="radiogroup"][aria-label="Pilih tanggal"]')
        ->assertSeeIn('[role="radiogroup"][aria-label="Pilih dokter"]', 'drg. Rina Wijaya')
        ->assertSeeIn("@session-card-{$open->id}", '08.00–12.00 WIB')
        ->assertSeeIn("@session-card-{$open->id}", '5 dari 5')
        ->assertSeeIn("@session-card-{$open->id}", 'sisa kuota')
        ->assertSeeIn("@session-card-{$closed->id}", 'Ditutup')
        ->assertAttribute('@login-to-book', 'href', '/login')
        ->assertSeeIn('@login-to-book', 'Masuk untuk mendaftar');

    // Tanpa panel kanan "Detail pendaftaran" dan kartu baca-saja (D-107 butir 2); tanpa data pasien.
    $page->assertDontSee('Detail pendaftaran')
        ->assertMissing(PUBLIC_SESSION_LIST.' [role="radio"]');
    $this->assertGuest();
});

it('design/06 §2: tanggal tanpa sesi menampilkan "Belum ada sesi pada tanggal ini."', function () {
    publicPractice();

    publicPage()->assertSee('Belum ada sesi pada tanggal ini.');
});

it('D-107 butir 4: memilih cabang lain memuat dokter dan sesi cabang itu', function () {
    publicPractice();
    $other = publicPractice('Cabang Melati', 'drg. Budi Santoso');
    $session = publicSession($other, '09:00');

    $page = publicPage();
    $page->wait(0.3)->click('#branch')->click('[role="option"]:has-text("Cabang Melati")');

    $page->assertSeeIn('#branch', 'Cabang Melati')
        ->assertSeeIn('[role="radiogroup"][aria-label="Pilih dokter"]', 'drg. Budi Santoso')
        ->assertQueryStringHas('branch_id', (string) $other->branch_id);

    // Tanggal default kembali ke hari ini (server); pindah ke esok lewat kartu tanggal.
    $page->click('[role="radiogroup"][aria-label="Pilih tanggal"] [role="radio"]:nth-child(2)')
        ->assertSeeIn("@session-card-{$session->id}", '09.00–13.00 WIB');
});

it('D-107 butir 2: "Masuk untuk mendaftar" membuka halaman login', function () {
    publicPractice();

    publicPage()->click('@login-to-book')->assertPathIs('/login');
});

it('08-testing §5A, design/07 §5: alur keyboard — Tab berurutan, fokus terlihat, panah memilih tanggal', function () {
    $practice = publicPractice();
    publicSession($practice, '08:00');
    publicSession($practice, '13:00', days: 2);

    $page = publicPage();
    $page->script('() => document.querySelector(\'[data-test="login-to-book"]\').focus()');
    expect($page->script('() => getComputedStyle(document.activeElement).boxShadow'))->not->toBe('none');

    $page->keys('@login-to-book', ['Tab'])->assertScript('document.activeElement.id', 'branch');
    expect($page->script('() => getComputedStyle(document.activeElement).boxShadow'))->not->toBe('none');

    // Hari ini tanpa sesi, jadi kartu esok yang bisa di-Tab (design/05 §3.1); panah kanan pindah ke lusa yang bersesi.
    $page->script('() => document.querySelector(\'[role="radiogroup"][aria-label="Pilih tanggal"] [tabindex="0"]\').focus()');
    expect($page->script('() => getComputedStyle(document.activeElement).boxShadow'))->not->toBe('none');
    $page->keys('[role="radiogroup"][aria-label="Pilih tanggal"] [tabindex="0"]', ['ArrowRight'])
        ->assertQueryStringHas('date', publicTomorrow(2))
        ->assertSeeIn(PUBLIC_SESSION_LIST, '13.00–17.00 WIB');
});

it('NFR-01, design/03 §6, design/04 §1: tanpa scroll horizontal, satu h1, target sentuh sesuai lebar', function () {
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
