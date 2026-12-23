<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * D-166: permintaan polling (02-architecture.md §Polling) memakai sesi web tetapi tidak "memakai" flash milik redirect Inertia. Bila satu tick
 * polling diproses di antara POST aksi dan GET redirect-nya, galat 422 (D-48, design/04-components/05-overlays-feedback.md §7) dan toast sukses (DL-48)
 * tetap sampai ke halaman; flash yang sudah tampil tidak muncul lagi. Integrasi dialog di browser:
 * `Browser/StaffQueueShowTest` (D-166) — dua level karena Feature membuktikan kontrak server keempat endpoint, Browser
 * membuktikan dialog Tidak Hadir tetap terbuka (D-111 butir 5).
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:20:00', 'UTC'));
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->staff->doctor->id, 'branch_id' => $branch->id]);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->staff->doctor->id, 'branch_id' => $branch->id,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00',
    ]);
    $this->makeRow = fn (AppointmentStatus $status, int $number): Appointment => Appointment::factory()->registered()
        ->for(Patient::factory()->state(['name' => 'Nadia Putri']))->for($this->session, 'session')
        ->create(['status' => $status, 'queue_number' => $number, 'sort_order' => $number]);
    $this->pageUrl = '/staff/queue?session_id='.$this->session->id;
    $this->actingAs($this->staff);
});

/** Keempat endpoint polling (02-architecture.md §Polling); my-appointments untuk dokter = 403, tetap tidak boleh memakai flash. */
dataset('endpoint polling', [
    'summary' => [fn () => route('polling.sessions.summary', $this->session, false)],
    'status saya' => [fn () => route('polling.my-appointments.show', Appointment::factory()->registered()->create(), false)],
    'antrean petugas' => [fn () => route('polling.staff.sessions.queue', $this->session, false)],
    'jumlah belum dibaca' => [fn () => route('polling.notifications.unread-count', absolute: false)],
]);

it('D-166, D-48, design/04-components/05-overlays-feedback.md §7: galat 422 Tidak Hadir tetap sampai ke halaman walau polling diproses sebelum GET redirect, lalu tidak muncul lagi', function (Closure $pollingUrl) {
    $completed = ($this->makeRow)(AppointmentStatus::Completed, 1);
    $url = $pollingUrl->call($this);

    $this->from($this->pageUrl)->post(route('staff.appointments.no-show', $completed), ['whatsapp_send' => false])->assertRedirect($this->pageUrl);
    $this->getJson($url);
    $this->get($this->pageUrl)->assertInertia(fn (Assert $page) => $page->has('errors.status'));

    // Sudah tampil: polling berikutnya tidak menghidupkannya lagi.
    $this->getJson($url);
    $this->getJson($url);
    $this->get($this->pageUrl)->assertInertia(fn (Assert $page) => $page->missing('errors.status'));
    expect($completed->refresh()->status)->toBe(AppointmentStatus::Completed);
})->with('endpoint polling');

it('D-166, DL-48, D-152: toast sukses Tidak Hadir tetap sampai ke halaman walau polling diproses sebelum GET redirect, lalu tidak muncul lagi', function (Closure $pollingUrl) {
    $late = ($this->makeRow)(AppointmentStatus::Late, 4);
    $url = $pollingUrl->call($this);

    $this->from($this->pageUrl)->post(route('staff.appointments.no-show', $late), ['whatsapp_send' => false])->assertRedirect($this->pageUrl);
    $this->getJson($url);
    $this->get($this->pageUrl)->assertInertia(fn (Assert $page) => $page
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Pasien Nadia Putri (nomor 4) ditandai tidak hadir.']));

    $this->getJson($url);
    $this->getJson($url);
    $this->get($this->pageUrl)->assertInertia(fn (Assert $page) => $page->missingFlash('toast'));
    expect($late->refresh()->status)->toBe(AppointmentStatus::NoShow);
})->with('endpoint polling');

it('delayWhatsapp bertahan melewati polling dan hanya tampil sekali', function () {
    ($this->makeRow)(AppointmentStatus::Registered, 1);
    $this->from($this->pageUrl)->put(route('staff.queue.delay.update', $this->session), ['minutes' => 40, 'reason' => 'doctor_late'])->assertRedirect($this->pageUrl);
    $this->getJson(route('polling.staff.sessions.queue', $this->session))->assertOk();
    $this->get($this->pageUrl)->assertInertia(fn (Assert $page) => $page->hasFlash('delayWhatsapp', ['session_id' => $this->session->id, 'history_ids' => [$this->session->delayHistories()->sole()->id], 'recipient_count' => 1]));
    $this->get($this->pageUrl)->assertInertia(fn (Assert $page) => $page->missingFlash('delayWhatsapp'));
});
