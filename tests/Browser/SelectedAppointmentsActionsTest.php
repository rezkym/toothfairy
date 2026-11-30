<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * D-271 butir 1-3, T13.8 (MT-T13.8-02): aksi massal kotak centang di `staff/approvals` ("Setujui yang dipilih") dan
 * `staff/queue` ("Tandai tidak hadir"): bilah, dialog konfirmasi, toast ringkasan, fokus, target sentuh (design/07 §5),
 * tanpa scroll horizontal di 390/768/1440 (design/04 §7.1a). Waktu nyata (browser tidak memakai travelTo); pola K1 [D-111].
 */
const SELECTED_BAR = '[data-test="selected-appointments-bar"]';
const SELECTED_DIALOG = '[data-test="selected-appointments-dialog"]';
const HORIZONTAL_SCROLL = '() => document.documentElement.scrollWidth > window.innerWidth';

/** Dokter pemilik praktik WIB dengan sesi yang sedang berjalan (sesi hari ini: boleh disetujui dan muncul di antrean). */
function selectedActionsSession(): array
{
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $owner->doctor->update(['display_name' => 'drg. Heidi Mariska']);
    $branch = Branch::factory()->create(['name' => 'Cabang Cempaka', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    $startOfDay = CarbonImmutable::now('Asia/Jakarta')->startOfDay()->utc();
    $startsAt = CarbonImmutable::now('UTC')->subMinutes(30)->startOfMinute()->max($startOfDay);
    $session = AppointmentSession::factory()->create([
        'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id,
        'starts_at' => $startsAt, 'ends_at' => $startsAt->addHours(4), 'capacity' => 20,
    ]);
    test()->actingAs($owner);

    return [$owner, $session];
}

function selectedActionsRow(AppointmentSession $session, string $name, AppointmentStatus $status = AppointmentStatus::PendingApproval, ?int $number = null): Appointment
{
    $factory = $status === AppointmentStatus::PendingApproval ? Appointment::factory() : Appointment::factory()->registered();

    return $factory->create([
        'patient_id' => Patient::factory()->create(['name' => $name])->id, 'appointment_session_id' => $session->id,
        'status' => $status, 'queue_number' => $number, 'sort_order' => $number,
    ]);
}

/** Tinggi kontrol minimal: 44px di ponsel (<768px), 40px mulai 768px (design/07 §5). */
function selectedActionsTargetScript(string $selector): string
{
    return '() => { const box = document.querySelector('.json_encode($selector).').getBoundingClientRect(); return box.height >= (window.innerWidth < 768 ? 44 : 40); }';
}

it('D-271, D-288, NFR-01: Setujui yang dipilih di 390/768/1440 — bilah, dialog, toast, fokus, target sentuh, tanpa scroll horizontal', function () {
    [$owner, $session] = selectedActionsSession();
    $page = visit('/staff/approvals');

    foreach ([390, 768, 1440] as $width) {
        $siti = selectedActionsRow($session, "Siti Aminah {$width}");
        $budi = selectedActionsRow($session, "Budi Santoso {$width}");
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertMissing(SELECTED_BAR);

        $page->click("[aria-label=\"Pilih Siti Aminah {$width}\"]")->click("[aria-label=\"Pilih Budi Santoso {$width}\"]")
            ->assertSeeIn(SELECTED_BAR, '2 dipilih')->assertSeeIn(SELECTED_BAR, 'Setujui yang dipilih');
        expect($page->script(selectedActionsTargetScript('[data-test="approve-selected-button"]')))->toBeTrue("tombol bilah, lebar {$width}")
            ->and($page->script(HORIZONTAL_SCROLL))->toBeFalse("bilah, lebar {$width}");
        $page->screenshot(filename: "m13-h-approvals-bar-{$width}");

        $page->click('@approve-selected-button')->assertSee('Setujui 2 pendaftaran?')
            ->assertScript('document.activeElement.dataset.test', 'selected-appointments-back');
        expect($page->script(HORIZONTAL_SCROLL))->toBeFalse("dialog, lebar {$width}");
        $page->screenshot(filename: "m13-h-approvals-dialog-{$width}");
        $page->keys(SELECTED_DIALOG, ['Escape'])->assertMissing(SELECTED_DIALOG)->assertSeeIn(SELECTED_BAR, '2 dipilih')
            ->assertScript('document.activeElement.dataset.test', 'approve-selected-button');

        $page->click('@approve-selected-button')->click('@selected-appointments-confirm')
            ->assertSee('2 pendaftaran disetujui.')->assertMissing(SELECTED_BAR)
            // D-288: total "n pendaftaran" dihapus; fokus setelah dialog jatuh ke wadah daftar.
            ->assertScript('document.activeElement.dataset.test', 'approval-list');
        expect($siti->refresh()->status)->toBe(AppointmentStatus::Registered)
            ->and($budi->refresh()->status)->toBe(AppointmentStatus::Registered)
            ->and($page->script(HORIZONTAL_SCROLL))->toBeFalse("toast, lebar {$width}");
        $page->screenshot(filename: "m13-h-approvals-toast-{$width}");
    }
});

it('D-271 butir 2: sebagian dilewati dilaporkan dalam toast peringatan, baris yang bisa diproses tetap disetujui', function () {
    [$owner, $session] = selectedActionsSession();
    $approvable = selectedActionsRow($session, 'Siti Aminah');
    $stale = selectedActionsRow($session, 'Budi Santoso');
    $page = visit('/staff/approvals')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();

    $page->click('[aria-label="Pilih Siti Aminah"]')->click('[aria-label="Pilih Budi Santoso"]')->click('@approve-selected-button');
    // Petugas lain menyetujui Budi lebih dulu saat dialog terbuka: kirim id basi, backend yang melewati.
    $stale->update(['status' => AppointmentStatus::Registered, 'queue_number' => 1, 'sort_order' => 1]);
    $page->click('@selected-appointments-confirm')
        ->assertSee('1 pendaftaran disetujui, 1 dilewati. Alasan: Status pendaftaran tidak dapat diubah dari "Terdaftar" ke "Terdaftar". (1)');

    expect($approvable->refresh()->status)->toBe(AppointmentStatus::Registered);
});

it('D-271, NFR-01: Tandai tidak hadir di 390/768/1440 — bilah, dialog, toast, fokus, tanpa scroll horizontal', function () {
    [$owner, $session] = selectedActionsSession();
    $page = visit('/staff/queue');
    $number = 0;

    foreach ([390, 768, 1440] as $width) {
        $ani = selectedActionsRow($session, "Ani Lestari {$width}", AppointmentStatus::Registered, ++$number);
        $budi = selectedActionsRow($session, "Budi Hartono {$width}", AppointmentStatus::Registered, ++$number);
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertMissing(SELECTED_BAR);

        $page->click("[aria-label=\"Pilih Ani Lestari {$width}\"]")->click("[aria-label=\"Pilih Budi Hartono {$width}\"]")
            ->assertSeeIn(SELECTED_BAR, '2 dipilih')->assertSeeIn(SELECTED_BAR, 'Tandai tidak hadir');
        expect($page->script(selectedActionsTargetScript('[data-test="mark-no-show-selected-button"]')))->toBeTrue("tombol bilah, lebar {$width}")
            ->and($page->script(HORIZONTAL_SCROLL))->toBeFalse("bilah, lebar {$width}");
        $page->screenshot(filename: "m13-h-queue-bar-{$width}");

        $page->click('@mark-no-show-selected-button')->assertSee('Tandai 2 pasien tidak hadir?')
            ->assertScript('document.activeElement.dataset.test', 'selected-appointments-back');
        expect($page->script(HORIZONTAL_SCROLL))->toBeFalse("dialog, lebar {$width}");
        $page->screenshot(filename: "m13-h-queue-dialog-{$width}");
        $page->keys(SELECTED_DIALOG, ['Escape'])->assertMissing(SELECTED_DIALOG)
            ->assertScript('document.activeElement.dataset.test', 'mark-no-show-selected-button');

        $page->click('@mark-no-show-selected-button')->click('@selected-appointments-confirm')
            ->assertSee('2 pasien ditandai tidak hadir.')->assertMissing(SELECTED_BAR)
            ->assertScript('document.activeElement.getAttribute("aria-label")', 'Pilih semua baris di halaman ini');
        expect($ani->refresh()->status)->toBe(AppointmentStatus::NoShow)
            ->and($budi->refresh()->status)->toBe(AppointmentStatus::NoShow)
            ->and($page->script(HORIZONTAL_SCROLL))->toBeFalse("toast, lebar {$width}");
        $page->screenshot(filename: "m13-h-queue-toast-{$width}");
    }
});

it('D-158, D-271: antrean tetap polling saat ada pilihan — pilihan bertahan dan baris baru muncul', function () {
    [$owner, $session] = selectedActionsSession();
    selectedActionsRow($session, 'Ani Lestari', AppointmentStatus::Registered, 1);
    $page = visit('/staff/queue')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();

    $page->click('[aria-label="Pilih Ani Lestari"]')->assertSeeIn(SELECTED_BAR, '1 dipilih');
    selectedActionsRow($session, 'Citra Dewi', AppointmentStatus::Registered, 2);
    $session->increment('queue_version');

    $page->assertSee('Citra Dewi')->assertSeeIn(SELECTED_BAR, '1 dipilih');
});
