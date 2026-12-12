<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Notifications\AppointmentApproved;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

/**
 * Lonceng + panel notifikasi di tempat: domains/09-notifications/ui.md §2 dan §3.1 (termasuk kerapian D-31), design/03-layout-navigation.md §2.2 dan §3,
 * domains/09-notifications/tests.md §2 baris lonceng, PRD LIVE-01/03/04, D-19, DL-53, D-159 (kontrak backend), D-160 (keputusan tampilan).
 * Isi prop/URL/flash sudah dibuktikan Feature `Notifications/MarkNotificationReadTest`, isi komponen (state, teks,
 * kelas) oleh Vitest `notification-bell.test.tsx`; di sini hanya yang butuh browser: panel di tempat (URL dan penanda
 * `window` tetap), partial reload nyata, fokus/Tab/Esc/klik luar + cincin D-114, angka dari respons POST tanpa
 * menunggu polling, membuka objek, dan posisi/ukuran panel di 390/768/1440 (K1, 06-testing-pola-browser.md §Pola K1: satu kunjungan, tiga lebar [D-111]).
 */
const BELL = '[data-test="notification-bell"]';
const BELL_PANEL = '[data-test="notification-panel"]';
const BELL_MARK_SET = '() => { window.__notificationPanelMark = "tetap"; return true; }';
const BELL_MARK = 'window.__notificationPanelMark ?? null';

/** @param array<string, mixed> $attributes */
function bellNotification(User $user, string $patientName, ?int $appointmentId = null, array $attributes = []): DatabaseNotification
{
    return $user->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => AppointmentApproved::class,
        'data' => ['patient_name' => $patientName, 'message' => "Pendaftaran {$patientName} disetujui.", 'appointment_id' => $appointmentId],
        'read_at' => null,
        ...$attributes,
    ]);
}

function bellLabel(): string
{
    return "() => document.querySelector('".BELL."').getAttribute('aria-label')";
}

function bellActiveTest(): string
{
    return '() => document.activeElement?.dataset.test ?? null';
}

/** Kotak lonceng, panel dan top bar (dibulatkan) + ukuran layar dan gaya panel untuk cek kerapian D-31. */
function bellGeometry(): string
{
    return <<<'JS'
        () => {
            const box = (element) => {
                const rect = element.getBoundingClientRect();
                return { left: Math.round(rect.left), right: Math.round(rect.right), top: Math.round(rect.top), bottom: Math.round(rect.bottom), width: Math.round(rect.width), height: Math.round(rect.height) };
            };
            const panel = document.querySelector('[data-test="notification-panel"]');
            const style = getComputedStyle(panel);

            return {
                bell: box(document.querySelector('[data-test="notification-bell"]')),
                panel: box(panel),
                topBar: box(document.querySelector('[data-test="app-top-bar"], [data-test="patient-top-bar"]')),
                viewport: { width: window.innerWidth, height: window.innerHeight },
                radius: style.borderTopLeftRadius,
                // Tailwind menyusun bayangan bersama lapisan ring transparan; yang terlihat hanya lapisan tak transparan.
                shadow: style.boxShadow.split(/,(?![^(]*\))/).map((layer) => layer.trim()).filter((layer) => ! layer.startsWith('rgba(0, 0, 0, 0)')).join(', '),
                scrollsHorizontally: document.documentElement.scrollWidth > window.innerWidth,
            };
        }
        JS;
}

function bellOpen(mixed $page): mixed
{
    $page->keys(BELL, 'Enter');

    return $page->assertPresent(BELL_PANEL)->assertScript(bellActiveTest(), 'notification-panel-title');
}

it('D-19, LIVE-01, domains/09-notifications/ui.md §3.1: lonceng membuka panel di tempat lewat partial reload; fokus ke judul, Tab tetap di panel, Esc menutup dan fokus kembali ke lonceng (D-114)', function () {
    $user = User::factory()->withCurrentConsent()->create();
    bellNotification($user, 'Siti Aminah');
    bellNotification($user, 'Budi Santoso');
    $this->actingAs($user);

    $page = visit('/dashboard')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();

    // domains/09-notifications/ui.md §3.1: angka belum dibaca di aria-label (jumlah dari polling unread-count).
    $page->assertScript(bellLabel(), 'Notifikasi, 2 belum dibaca')
        ->assertScript("() => document.querySelector('".BELL."').getAttribute('aria-haspopup')", 'dialog')
        ->assertPresent('[data-test="notification-bell-dot"]')
        ->assertScript(BELL_MARK_SET, true);

    bellOpen($page);

    // Isi hanya ada di prop opsional `notifications` (D-159), jadi tampilnya nama pasien membuktikan partial reload;
    // URL dan penanda window yang tetap membuktikan tidak pindah halaman/reload (D-19).
    $page->assertSeeIn(BELL_PANEL, 'Pendaftaran Siti Aminah disetujui.')
        ->assertSeeIn(BELL_PANEL, 'Pendaftaran Budi Santoso disetujui.')
        ->assertPathIs('/dashboard')
        ->assertScript(BELL_MARK, 'tetap')
        ->assertScript("() => document.querySelector('".BELL."').getAttribute('aria-expanded')", 'true');

    // domains/09-notifications/ui.md §3.1: "Tab bergerak di dalam panel" (fokus terkurung, design/06-accessibility.md §Fokus keyboard).
    $focusables = $page->script("() => document.querySelectorAll('".BELL_PANEL." button').length");
    for ($press = 0; $press <= $focusables; $press++) {
        $page->keys('html > body', 'Tab');
        expect($page->script("() => document.activeElement.closest('".BELL_PANEL."') !== null"))->toBeTrue("Tab ke-{$press}");
    }
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    $page->keys('html > body', 'Escape');

    $page->assertMissing(BELL_PANEL)
        ->assertScript(bellActiveTest(), 'notification-bell')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->assertScript("() => document.querySelector('".BELL."').getAttribute('aria-expanded')", 'false')
        ->assertPathIs('/dashboard')
        ->assertScript(BELL_MARK, 'tetap');
});

it('LIVE-04, D-159, domains/09-notifications/ui.md §3.1: tandai satu (tanpa objek) memperbarui angka dari respons tanpa menunggu polling, panel tetap terbuka; tandai semua; tanpa toast', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $older = bellNotification($user, 'Budi Santoso', null, ['created_at' => now()->subMinutes(5)]);
    $newest = bellNotification($user, 'Siti Aminah');
    $this->actingAs($user);

    $page = visit('/dashboard')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();
    $page->assertScript(bellLabel(), 'Notifikasi, 2 belum dibaca');
    bellOpen($page)->assertSeeIn(BELL_PANEL, 'Pendaftaran Siti Aminah disetujui.');

    // Request polling unread-count berikutnya tidak pernah selesai: angka yang berubah hanya bisa datang dari flash
    // respons POST (LIVE-04 "tidak perlu menunggu interval polling").
    $page->assertScript(<<<'JS'
        () => {
            const original = window.fetch;
            window.fetch = (input, init) => String(input instanceof Request ? input.url : input).includes('/polling/notifications/unread-count')
                ? new Promise(() => {})
                : original(input, init);
            return true;
        }
        JS, true);

    $page->click('li:first-child > [data-test="notification-item"]');

    $page->assertScript(bellLabel(), 'Notifikasi, 1 belum dibaca')
        ->assertPresent(BELL_PANEL)
        ->assertScript("() => document.querySelector('[data-test=\"notification-item\"]').dataset.state", 'read')
        ->assertPathIs('/dashboard')
        ->assertMissing('[data-sonner-toast]');
    expect($newest->refresh()->read_at)->not->toBeNull()
        ->and($older->refresh()->read_at)->toBeNull();

    $page->click('[data-test="notification-mark-all"]');

    $page->assertScript(bellLabel(), 'Notifikasi')
        ->assertMissing('[data-test="notification-bell-dot"]')
        ->assertMissing('[data-test="notification-mark-all"]')
        ->assertScript("() => document.querySelectorAll('[data-test=\"notification-item\"][data-state=\"unread\"]').length", 0)
        ->assertPresent(BELL_PANEL)
        ->assertMissing('[data-sonner-toast]');
    expect($older->refresh()->read_at)->not->toBeNull();
});

// Teks kosong "Belum ada notifikasi.", label lonceng tanpa angka, tanpa titik, dan tanpa "Tandai semua dibaca" dibuktikan Vitest
// `notification-bell.test.tsx` ("kosong") [D-402]; di sini hanya klik di luar dan fokus kembali.
it('D-31, domains/09-notifications/ui.md §3.1: klik di luar menutup panel dan fokus kembali ke lonceng', function () {
    $this->actingAs(User::factory()->withCurrentConsent()->create());

    $page = visit('/dashboard')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();

    bellOpen($page);

    // Panel modal mematikan pointer di luar panel (Radix), sehingga klik Playwright di luar akan menunggu elemen bisa
    // diklik; urutan kejadian klik mouse (pointerdown lalu click) dikirim langsung ke lembar konten. Radix versi kit
    // menunda "klik di luar" sampai `click` sesudah `pointerdown`.
    $page->assertScript(<<<'JS'
        () => {
            const sheet = document.querySelector('[data-test="content-sheet"]');
            sheet.dispatchEvent(new PointerEvent('pointerdown', { bubbles: true, pointerType: 'mouse', button: 0 }));
            sheet.dispatchEvent(new MouseEvent('click', { bubbles: true, button: 0 }));
            return true;
        }
        JS, true);

    $page->assertMissing(BELL_PANEL)->assertScript(bellActiveTest(), 'notification-bell');
});

it('D-31, K1, domains/09-notifications/ui.md §6: panel 380px rata kanan 8px di bawah lonceng (768/1440), ponsel selebar layar margin 8px tepat di bawah top bar (390), tidak keluar layar', function () {
    $user = User::factory()->withCurrentConsent()->create();
    foreach (range(1, 20) as $minutes) {
        bellNotification($user, "Pasien {$minutes}", null, ['created_at' => now()->subMinutes($minutes)]);
    }
    $this->actingAs($user);
    $page = visit('/dashboard');

    foreach ([390 => 844, 768 => 1024, 1440 => 900] as $width => $height) {
        $page->resize($width, $height)->refresh()->assertNoJavaScriptErrors();
        $page->assertScript(bellLabel(), 'Notifikasi, 20 belum dibaca');
        bellOpen($page)->assertSeeIn(BELL_PANEL, 'Pendaftaran Pasien 1 disetujui.');

        $geometry = $page->script(bellGeometry());
        ['bell' => $bell, 'panel' => $panel, 'topBar' => $topBar, 'viewport' => $viewport] = $geometry;

        expect($panel['left'])->toBeGreaterThanOrEqual(0, "lebar {$width}")
            ->and($panel['right'])->toBeLessThanOrEqual($viewport['width'], "lebar {$width}")
            ->and($panel['bottom'])->toBeLessThanOrEqual($viewport['height'], "lebar {$width}")
            ->and($geometry['radius'])->toBe('16px', "lebar {$width}")
            ->and($geometry['shadow'])->toBe('rgba(17, 24, 39, 0.12) 0px 8px 24px 0px', "lebar {$width}")
            ->and($geometry['scrollsHorizontally'])->toBeFalse("lebar {$width}");

        if ($width >= 768) {
            expect($panel['width'])->toBe(380, "lebar {$width}")
                ->and(abs($panel['right'] - $bell['right']))->toBeLessThanOrEqual(1, "lebar {$width}")
                ->and(abs($panel['top'] - ($bell['bottom'] + 8)))->toBeLessThanOrEqual(1, "lebar {$width}")
                ->and($panel['height'])->toBeLessThanOrEqual(480, "lebar {$width}");
        } else {
            expect($panel['left'])->toBe(8, "lebar {$width}")
                ->and($panel['right'])->toBe($viewport['width'] - 8, "lebar {$width}")
                ->and($panel['top'])->toBe($topBar['bottom'], "lebar {$width}")
                ->and($panel['height'])->toBeLessThanOrEqual((int) ceil($viewport['height'] * 0.7), "lebar {$width}");
        }

        $page->keys('html > body', 'Escape');
        $page->assertMissing(BELL_PANEL);
    }
});

it('D-19, design/03-layout-navigation.md §3, domains/09-notifications/ui.md §2: pasien ponsel — lonceng di top bar pasien, klik notifikasi ber-objek menandai dibaca lalu membuka detail pendaftaran', function () {
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(['name' => 'Budi Pemilik']);
    $self = Patient::query()->where('account_user_id', $owner->id)->sole();
    $branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    $practice = DoctorBranch::factory()->create(['doctor_id' => Doctor::factory()->create()->id, 'branch_id' => $branch->id]);
    $startsAt = CarbonImmutable::parse(CarbonImmutable::now('Asia/Jakarta')->addDays(2)->format('Y-m-d').' 08:00', 'Asia/Jakarta')->utc();
    $session = AppointmentSession::factory()->create([
        'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id,
        'starts_at' => $startsAt, 'ends_at' => $startsAt->addHours(4), 'capacity' => 5,
    ]);
    $appointment = Appointment::factory()->create([
        'created_by_user_id' => $owner->id, 'patient_id' => $self->id, 'appointment_session_id' => $session->id,
        'status' => AppointmentStatus::Registered, 'queue_number' => 3,
    ]);
    $notification = bellNotification($owner, 'Budi Pemilik', $appointment->id);
    $this->actingAs($owner);

    $page = visit('/dashboard')->resize(390, 844)->refresh()->assertNoJavaScriptErrors();
    $page->assertPresent('[data-test="patient-top-bar"] '.BELL)
        ->assertScript(bellLabel(), 'Notifikasi, 1 belum dibaca');

    bellOpen($page)->assertSeeIn(BELL_PANEL, 'Pendaftaran Budi Pemilik disetujui.');
    ['panel' => $panel, 'topBar' => $topBar, 'viewport' => $viewport] = $page->script(bellGeometry());
    expect($panel['left'])->toBe(8)
        ->and($panel['right'])->toBe($viewport['width'] - 8)
        ->and($panel['top'])->toBe($topBar['bottom']);

    $page->click('[data-test="notification-item"]');

    $page->assertPathIs("/appointments/{$appointment->id}")->assertMissing(BELL_PANEL);
    expect($notification->refresh()->read_at)->not->toBeNull();
});
