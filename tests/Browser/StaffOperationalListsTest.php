<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorAssistantInvite;
use App\Models\DoctorBranch;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalEditDelegationRequest;
use App\Models\MedicalRecord;
use App\Models\Patient;
use App\Models\PracticeSchedule;
use App\Models\ScheduleException;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Visit;
use App\Support\ListPagination;
use Carbon\CarbonImmutable;

/**
 * D-255 (T12.7b, MT-T12.7b-02): halaman operasional berpaginasi, bisa dicari, dan responsif. Per halaman (pola K1, 08 §3):
 * 390/768/1440 tanpa scroll horizontal halaman, rentang paginasi "1–20 dari 21", cari `q` (Enter) menampilkan kalimat
 * "cocok", fokus keyboard pada tombol tabel dan "Berikutnya", dan potret di tests/Browser/Screenshots (disalin ke
 * storage/logs/orca/m12-f2b/shots). Isi props, urutan, scope, dan N+1 dibuktikan Feature; komponen oleh Vitest.
 */
const LIST_TOTAL = ListPagination::PER_PAGE + 1;
const LIST_WIDTHS = [390, 768, 1440];

function listHasHorizontalScroll(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

function listRange(string $label): string
{
    return '[aria-label="'.$label.'"] [data-slot="pagination-range"]';
}

/** Dokter berpraktik di satu cabang, login sebagai dokter itu. @return array{0: User, 1: Branch} */
function listDoctor(): array
{
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    test()->actingAs($owner);

    return [$owner, $branch];
}

/**
 * K1 satu halaman: tiap lebar halaman dibuka ulang, diperiksa tanpa scroll horizontal, rentang paginasi, lalu dipotret.
 *
 * @param  array<string, string>  $ranges  pasangan "label nav" => teks rentang yang diharapkan
 */
function assertListResponsive(string $url, string $shot, array $ranges): mixed
{
    $page = visit($url);
    foreach (LIST_WIDTHS as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        expect($page->script(listHasHorizontalScroll()))->toBeFalse("lebar {$width}");
        foreach ($ranges as $label => $text) {
            $page->assertSeeIn(listRange($label), $text);
        }
        $page->screenshot(filename: "f2b-{$shot}-{$width}");
    }

    return $page;
}

it('D-255: sesi — 21 sesi dipaginasi, cari q, responsif', function () {
    [$owner, $branch] = listDoctor();
    SystemSetting::factory()->create(['key' => 'default_session_capacity', 'value' => 9]);
    foreach (range(0, LIST_TOTAL - 1) as $index) {
        $start = CarbonImmutable::parse('2036-11-10 00:00:00', 'UTC')->addMinutes($index * 10);
        AppointmentSession::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'starts_at' => $start, 'ends_at' => $start->addMinutes(10)]);
    }

    $page = assertListResponsive('/staff/sessions?date=2036-11-10', 'sessions', ['Halaman daftar sesi' => '1–20 dari 21']);
    $page->type('#session-search', 'zzz')->click('[role="search"] button[type="submit"]')
        ->assertSee('Tidak ada sesi yang cocok. Periksa kata kunci.')
        ->assertQueryStringHas('q', 'zzz')->assertQueryStringHas('date', '2036-11-10');
});

it('D-255: delegasi — delegasi dan permintaan dipaginasi sendiri, cari q, responsif, fokus keyboard', function () {
    [$owner, $branch] = listDoctor();
    $assistant = User::factory()->assistantOf($owner->doctor, $branch)->withCurrentConsent()->create(['name' => 'Sari Asisten']);
    MedicalEditDelegation::factory()->count(LIST_TOTAL)->create(['doctor_id' => $owner->doctor->id, 'assistant_user_id' => $assistant->id, 'branch_id' => $branch->id]);
    foreach (range(1, LIST_TOTAL) as $number) {
        MedicalEditDelegationRequest::factory()->create([
            'doctor_id' => $owner->doctor->id, 'assistant_user_id' => $assistant->id, 'branch_id' => $branch->id,
            'reason' => str_repeat("Alasan {$number} panjang untuk menguji pembungkusan. ", 6),
        ]);
    }

    $page = assertListResponsive('/staff/delegations', 'delegations', [
        'Halaman daftar delegasi' => '1–20 dari 21', 'Halaman daftar permintaan delegasi' => '1–20 dari 21',
    ]);
    $page->script('() => document.querySelector(\'[data-test^="view-delegation-request-"]\').focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->click('[aria-label="Halaman daftar delegasi"] a')->assertQueryStringHas('delegations_page', '2')
        ->assertSeeIn(listRange('Halaman daftar delegasi'), '21–21 dari 21')
        ->assertSeeIn(listRange('Halaman daftar permintaan delegasi'), '1–20 dari 21');
    $page->type('#delegation-search', 'tidak-ada')->click('[role="search"] button[type="submit"]')->assertSee('Tidak ada delegasi yang cocok. Periksa kata kunci.')
        ->assertSee('Tidak ada permintaan yang cocok. Periksa kata kunci.');
});

it('D-255: asisten — asisten dan undangan dipaginasi sendiri, cari q, responsif', function () {
    [$owner, $branch] = listDoctor();
    foreach (range(1, LIST_TOTAL) as $number) {
        DoctorAssistantAssignment::factory()->create([
            'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id,
            'assistant_user_id' => User::factory()->create(['name' => sprintf('Asisten %02d', $number)])->id,
        ]);
    }
    DoctorAssistantInvite::factory()->count(LIST_TOTAL)->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);

    $page = assertListResponsive('/staff/assistants', 'assistants', [
        'Halaman daftar asisten' => '1–20 dari 21', 'Halaman daftar undangan' => '1–20 dari 21',
    ]);
    $page->assertSee('Asisten 01')->assertDontSee('Asisten 21')
        ->type('#assistant-search', 'Asisten 21')->click('[role="search"] button[type="submit"]')->assertSee('Asisten 21')->assertDontSee('Asisten 01');
});

it('D-255: jadwal — jadwal rutin dan pengecualian dipaginasi sendiri, cari q, responsif', function () {
    [$owner, $branch] = listDoctor();
    SystemSetting::factory()->create(['key' => 'default_session_capacity', 'value' => 9]);
    foreach (range(0, LIST_TOTAL - 1) as $index) {
        PracticeSchedule::factory()->create([
            'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'day_of_week' => intdiv($index, 4) + 1,
            'start_time' => sprintf('%02d:00:00', 8 + $index % 4), 'end_time' => sprintf('%02d:30:00', 8 + $index % 4),
        ]);
        ScheduleException::factory()->create([
            'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'date' => now()->addDays($index + 1)->toDateString(),
            'reason' => "Cuti nomor {$index} ".str_repeat('dengan keterangan yang cukup panjang ', 4),
        ]);
    }

    $page = assertListResponsive('/staff/schedules', 'schedules', ['Halaman daftar jadwal rutin' => '1–20 dari 21']);
    $page->type('#schedule-search', 'zzz')->click('[role="search"] button[type="submit"]')->assertSee('Tidak ada jadwal yang cocok. Periksa kata kunci.')
        ->assertQueryStringHas('tab', 'routine');
    assertListResponsive('/staff/schedules?tab=exceptions', 'schedule-exceptions', ['Halaman daftar pengecualian' => '1–20 dari 21']);
});

it('D-255: persetujuan — 21 menunggu, rentang bersama, cari q, fokus keyboard pada nama dan Berikutnya', function () {
    [$owner, $branch] = listDoctor();
    $session = AppointmentSession::factory()->create([
        'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id,
        'starts_at' => CarbonImmutable::now('UTC')->addDays(3)->startOfHour(), 'ends_at' => CarbonImmutable::now('UTC')->addDays(3)->startOfHour()->addHour(),
    ]);
    foreach (range(1, LIST_TOTAL) as $number) {
        Appointment::factory()->create([
            'appointment_session_id' => $session->id,
            'patient_id' => Patient::factory()->create(['name' => sprintf('Pasien %02d', $number), 'medical_record_number' => sprintf('RM-2036-%05d', 60000 + $number)])->id,
        ]);
    }

    $page = assertListResponsive('/staff/approvals', 'approvals', ['Halaman daftar persetujuan' => '1–20 dari 21']);
    $page->script('() => document.querySelector(\'[data-test^="view-approval-"]\').focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->script('() => [...document.querySelectorAll(\'[aria-label="Halaman daftar persetujuan"] a\')][0].focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->type('#approval-search', '60021')->click('[role="search"] button[type="submit"]')->assertSee('Pasien 21')->assertDontSee('Pasien 01');
});

it('D-255: permintaan perubahan — 21 menunggu, rentang bersama, cari q, responsif', function () {
    [$owner, $branch] = listDoctor();
    $session = AppointmentSession::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    $assistant = User::factory()->assistantOf($owner->doctor, $branch)->withCurrentConsent()->create();
    foreach (range(1, LIST_TOTAL) as $number) {
        $visit = Visit::factory()->for(Appointment::factory()->for($session, 'session')->state([
            'patient_id' => Patient::factory()->create(['name' => sprintf('Pasien %02d', $number)])->id,
        ]))->create();
        MedicalChangeRequest::factory()->create([
            'medical_record_id' => MedicalRecord::factory()->for($visit)->create()->id, 'requested_by_user_id' => $assistant->id,
        ]);
    }

    $page = assertListResponsive('/staff/change-requests', 'change-requests', ['Halaman daftar permintaan perubahan' => '1–20 dari 21']);
    $page->type('#change-request-search', 'zzz')->click('[role="search"] button[type="submit"]')
        ->assertSee('Tidak ada permintaan perubahan yang cocok. Periksa kata kunci.')->assertQueryStringHas('status', 'pending');
});

it('D-255: antrean — tabel kit tanpa paginasi, baris in_service berlatar primary-soft, responsif', function () {
    [$owner, $branch] = listDoctor();
    $start = CarbonImmutable::now('UTC')->subMinutes(30)->startOfMinute();
    $session = AppointmentSession::factory()->create([
        'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'starts_at' => $start, 'ends_at' => $start->addHours(3), 'capacity' => 10,
    ]);
    foreach (range(1, 12) as $number) {
        $appointment = Appointment::factory()->registered()->create([
            'patient_id' => Patient::factory()->create(['name' => sprintf('Pasien Antrean %02d', $number)])->id,
            'appointment_session_id' => $session->id, 'queue_number' => $number, 'sort_order' => $number,
            'status' => $number === 1 ? AppointmentStatus::InService : AppointmentStatus::Registered,
        ]);
        if ($number === 1) {
            Visit::factory()->create(['appointment_id' => $appointment->id, 'patient_id' => $appointment->patient_id, 'doctor_id' => $session->doctor_id, 'branch_id' => $session->branch_id]);
            $session->update(['current_appointment_id' => $appointment->id]);
        }
    }

    $page = visit('/staff/queue');
    foreach (LIST_WIDTHS as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertMissing('[aria-label^="Halaman daftar"]');
        expect($page->script(listHasHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => getComputedStyle(document.querySelector(\'[data-test^="queue-row-"]\')).backgroundColor'))->not->toBe('rgba(0, 0, 0, 0)', "lebar {$width}");
        $page->screenshot(filename: "f2b-queue-{$width}");
    }
});

it('D-255, D-210 a: laporan — halaman tidak bergulir, tabel laporan bergulir di bingkainya sendiri', function () {
    [$owner] = listDoctor();
    $owner->doctor->update(['display_name' => 'drg. Nama Dokter Yang Sangat Panjang Sekali Untuk Menguji Bingkai Gulir Tabel Laporan']);
    $page = visit('/staff/reports');
    foreach (LIST_WIDTHS as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        expect($page->script(listHasHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => [...document.querySelectorAll(\'[data-slot="table"]\')].every((table) => getComputedStyle(table.parentElement).overflowX === "auto")'))->toBeTrue("lebar {$width}");
        $page->screenshot(filename: "f2b-reports-{$width}");
    }
});
