<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;

/**
 * MT-T11.1-02 (OQ-25, D-241 butir 2): pintasan antrean/detail pendaftaran → halaman kunjungan dan halaman pasien.
 * Data (`visit_url`, `patient_url`) dibuktikan `Feature/Appointments/StaffShortcutLinksTest`; komponen oleh Vitest
 * (`queue-table`, `staff-appointment-actions`, `staff-appointment-info-cards`); di sini hanya alur di browser.
 */
function shortcutPractice(): DoctorBranch
{
    $staff = User::factory()->doctor()->withCurrentConsent()->create();
    $staff->doctor->update(['display_name' => 'drg. Rina Wijaya']);
    $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    $practice = DoctorBranch::factory()->create(['doctor_id' => $staff->doctor->id, 'branch_id' => $branch->id]);
    test()->actingAs($staff);

    return $practice;
}

function shortcutSession(DoctorBranch $practice): AppointmentSession
{
    $startsAt = CarbonImmutable::now('UTC')->subMinutes(30)->startOfMinute();

    return AppointmentSession::factory()->create([
        'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id,
        'starts_at' => $startsAt, 'ends_at' => $startsAt->addHours(3), 'capacity' => 10,
    ]);
}

function shortcutWaiting(AppointmentSession $session, string $name): Appointment
{
    return Appointment::factory()->registered()->create([
        'patient_id' => Patient::factory()->create(['name' => $name])->id,
        'appointment_session_id' => $session->id, 'status' => AppointmentStatus::Waiting,
        'queue_number' => 1, 'sort_order' => 1, 'checked_in_at' => now(),
    ]);
}

it('OQ-25: dokter memanggil pasien dari antrean lalu menu "Menu {nama}" → "Buka pemeriksaan" membuka halaman kunjungan', function () {
    $session = shortcutSession(shortcutPractice());
    $budi = shortcutWaiting($session, 'Budi Santoso');

    $page = visit('/staff/queue')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();
    $page->click("@queue-action-{$budi->id}")
        ->assertSeeIn('[data-sonner-toast]', 'Memanggil pasien Budi Santoso (nomor 1).')
        ->click("@queue-menu-{$budi->id}")
        ->assertSeeIn('[role="menu"]', 'Buka pemeriksaan')
        ->click('[role="menuitem"]:has-text("Buka pemeriksaan")');

    $visit = Visit::query()->where('appointment_id', $budi->id)->sole();
    $page->assertPathIs("/staff/visits/{$visit->id}");
});

it('OQ-25: detail pendaftaran — nama pasien di kartu info menjadi tautan ke halaman pasien', function () {
    $session = shortcutSession(shortcutPractice());
    $budi = shortcutWaiting($session, 'Budi Santoso');

    visit("/staff/appointments/{$budi->id}")->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertMissing('[data-test="open-visit-link"]')
        ->click('a[aria-label="Buka halaman pasien Budi Santoso"]')
        ->assertPathIs("/staff/patients/{$budi->patient_id}");
});

it('OQ-25: detail pendaftaran berkunjungan — tombol "Buka pemeriksaan" membuka halaman kunjungan', function () {
    $session = shortcutSession(shortcutPractice());
    $budi = shortcutWaiting($session, 'Budi Santoso');
    $budi->update(['status' => AppointmentStatus::InService]);
    $visit = Visit::factory()->create(['appointment_id' => $budi->id]);

    visit("/staff/appointments/{$budi->id}")->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertSee('Buka pemeriksaan')
        ->click('@open-visit-link')
        ->assertPathIs("/staff/visits/{$visit->id}");
});

it('D-241 butir 2: Superadmin tidak melihat "Buka pemeriksaan" di antrean maupun detail pendaftaran', function () {
    $session = shortcutSession(shortcutPractice());
    $budi = shortcutWaiting($session, 'Budi Santoso');
    $budi->update(['status' => AppointmentStatus::InService]);
    Visit::factory()->create(['appointment_id' => $budi->id]);
    $superadmin = User::factory()->withCurrentConsent()->create();
    $superadmin->assignRole('superadmin');
    test()->actingAs($superadmin);

    visit('/staff/queue?session_id='.$session->id)->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->click("@queue-menu-{$budi->id}")
        ->assertSeeIn('[role="menu"]', 'Lihat detail')
        ->assertDontSeeIn('[role="menu"]', 'Buka pemeriksaan');
    visit("/staff/appointments/{$budi->id}")->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertDontSee('Buka pemeriksaan');
});

it('OQ-25, design/07 §5: tautan nama pasien dan tombol "Buka pemeriksaan" — fokus keyboard terlihat, kontras teks tautan >= 4,5:1, tanpa scroll horizontal di 390/768/1440', function () {
    $session = shortcutSession(shortcutPractice());
    $budi = shortcutWaiting($session, 'Budi Santoso');
    $budi->update(['status' => AppointmentStatus::InService]);
    Visit::factory()->create(['appointment_id' => $budi->id]);
    $contrast = <<<'JS'
() => {
    const rgb = (c) => { const m = c.match(/[\d.]+/g).map(Number); return m.slice(0, 3).map((v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; }); };
    const lum = (c) => { const [r, g, b] = rgb(c); return 0.2126 * r + 0.7152 * g + 0.0722 * b; };
    const link = document.querySelector('a[aria-label^="Buka halaman pasien"]');
    const probe = document.createElement('canvas').getContext('2d');
    const toRgb = (c) => { probe.fillStyle = '#000'; probe.fillStyle = c; return probe.fillStyle; };
    const hex = (c) => { const h = toRgb(c); return h.startsWith('#') ? 'rgb(' + [1, 3, 5].map((i) => parseInt(h.slice(i, i + 2), 16)).join(',') + ')' : h; };
    const a = lum(hex(getComputedStyle(link).color)); const b = lum('rgb(255,255,255)');
    return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05) >= 4.5;
}
JS;

    foreach ([[390, 844], [768, 1024], [1440, 900]] as [$width, $height]) {
        $page = visit("/staff/appointments/{$budi->id}")->resize($width, $height)->refresh()->assertNoJavaScriptErrors();
        $page->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);
    }

    $page->assertScript($contrast, true);
    $page->script("() => document.querySelector('a[aria-label^=\"Buka halaman pasien\"]').focus()");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->script("() => document.querySelector('[data-test=\"open-visit-link\"]').focus()");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});
