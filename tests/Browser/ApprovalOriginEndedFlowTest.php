<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;

// Dialog setujui berisi pilihan Kirim WhatsApp (D-847): terbuka, animasi selesai, dan pratinjau penerima sudah dimuat.
const ORIGIN_WHATSAPP_DIALOG_SETTLED = '() => { const dialogs = document.querySelectorAll(\'[data-test="whatsapp-send-dialog"]\'); if (dialogs.length !== 1) { return false; } const dialog = dialogs[0]; return dialog.dataset.state === "open" && dialog.querySelector(\'[data-test="whatsapp-recipients-loading"]\') === null && dialog.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running"); }';

/**
 * MT-T11.4-02 (OQ-38, D-246 butir 1; domains/04-booking/ui.md §2.5 `staff/approvals/index`): permintaan ubah jadwal yang pendaftaran asalnya sudah
 * Dibatalkan/Tidak Hadir tetap menunggu dan diberi catatan teks di baris dan sheet; Setujui tetap bekerja. Data: Feature
 * `ApprovalOriginEndedTest`; isi komponen: Vitest `approval-table`/`approval-sheet`. Waktu nyata (browser tanpa travelTo).
 */
function endedOriginFixture(AppointmentStatus $originStatus): Appointment
{
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $owner->doctor->update(['display_name' => 'drg. Heidi Mariska']);
    $branch = Branch::factory()->create(['name' => 'Cabang Cempaka', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    test()->actingAs($owner);

    $now = CarbonImmutable::now('UTC');
    $originSession = AppointmentSession::factory()->create([
        'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'capacity' => 9,
        'starts_at' => $now->addDay(), 'ends_at' => $now->addDay()->addHour(),
    ]);
    $targetSession = AppointmentSession::factory()->create([
        'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'capacity' => 9,
        'starts_at' => $now->addDays(3), 'ends_at' => $now->addDays(3)->addHour(),
    ]);
    $patient = Patient::factory()->create(['name' => 'Siti Aminah', 'medical_record_number' => 'RM-2036-00001']);
    $origin = Appointment::factory()->registered()->create([
        'patient_id' => $patient->id, 'appointment_session_id' => $originSession->id, 'status' => $originStatus, 'queue_number' => 1, 'sort_order' => 1,
    ]);

    return Appointment::factory()->pendingApproval()->create([
        'patient_id' => $patient->id, 'appointment_session_id' => $targetSession->id, 'rescheduled_from_appointment_id' => $origin->id,
    ]);
}

it('D-246: asal Dibatalkan — catatan di baris dan di sheet; permintaan tetap bisa disetujui; ponsel dan desktop tanpa scroll horizontal', function () {
    $replacement = endedOriginFixture(AppointmentStatus::Cancelled);

    $page = visit('/staff/approvals');
    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertSeeIn("@approval-original-ended-{$replacement->id}", 'Pendaftaran asal sudah Dibatalkan.')
            ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);
    }

    // Lebar terakhir (1440) dipakai lagi; sheet dibuka di halaman yang sama.
    $page->click("@view-approval-{$replacement->id}")
        ->assertSeeIn('@approval-sheet-original-ended', 'Pendaftaran asal sudah Dibatalkan.')
        ->click('@sheet-approve-button')
        // D-847: Setujui membuka dialog Kirim WhatsApp lebih dulu; bawaan Kirim.
        ->assertScript(ORIGIN_WHATSAPP_DIALOG_SETTLED)
        ->click('@whatsapp-send-confirm')
        ->assertSeeIn('[data-sonner-toast]', 'Siti Aminah');

    expect($replacement->refresh()->status)->toBe(AppointmentStatus::Registered);
});

it('design/06-accessibility.md §Kontras dan penanda status: kontras teks catatan di baris dan sheet >= 4,5:1; catatan = teks (bukan warna saja)', function () {
    $replacement = endedOriginFixture(AppointmentStatus::Cancelled);
    $contrast = <<<'JS'
(selector) => {
    const probe = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
    const rgb = (c) => { probe.clearRect(0, 0, 1, 1); probe.fillStyle = '#ffffff'; probe.fillRect(0, 0, 1, 1); probe.fillStyle = c; probe.fillRect(0, 0, 1, 1); return [...probe.getImageData(0, 0, 1, 1).data].slice(0, 3); };
    const lin = (v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; };
    const lum = ([r, g, b]) => 0.2126 * lin(r) + 0.7152 * lin(g) + 0.0722 * lin(b);
    const el = document.querySelector(selector);
    let bg = el; let color = 'rgba(0, 0, 0, 0)';
    while (bg && (color === 'rgba(0, 0, 0, 0)' || color === 'transparent')) { color = getComputedStyle(bg).backgroundColor; bg = bg.parentElement; }
    const a = lum(rgb(getComputedStyle(el).color)); const b = lum(rgb(color === 'rgba(0, 0, 0, 0)' ? 'rgb(255,255,255)' : color));
    return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05) >= 4.5;
}
JS;

    $page = visit('/staff/approvals')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();
    expect($page->script("() => ({$contrast})('[data-test=\"approval-original-ended-{$replacement->id}\"]')"))->toBeTrue();
    $page->click("@view-approval-{$replacement->id}")->assertSeeIn('@approval-sheet-original-ended', 'Kuota sesi ini masih terpakai');
    expect($page->script("() => ({$contrast})('[data-test=\"approval-sheet-original-ended\"]')"))->toBeTrue();
});
