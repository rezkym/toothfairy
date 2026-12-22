<?php

use App\Enums\AppointmentStatus;
use App\Enums\SessionDelayAction;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\SessionDelayHistory;
use App\Support\SessionDelayNotice;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Notifications\Whatsapp\Triggers\TriggerData;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

// 09-notifications/spec §4.11, 05-queue/backend §5
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-28 02:10', 'UTC'));
    $s = $this->scenario = WhatsappScenario::make();
    $s->branch->update(['timezone' => 'Asia/Jakarta']);
    $s->session->update(['starts_at' => '2026-12-28 02:00', 'ends_at' => '2026-12-28 05:00']);
    $this->actingAs(TriggerData::consent($s->assistant));
    $this->saveDelay = function (array $changes = []) use ($s) {
        $url = '/staff/queue?session_id='.$s->session->id;
        $this->from($url)->put(route('staff.queue.delay.update', $s->session), [...['minutes' => 40, 'reason' => 'doctor_late'], ...$changes])->assertRedirect($url)->assertSessionHasNoErrors();

        return $this->get($url);
    };
});

it('menghitung tiga status termasuk pasien tanpa nomor dan mengecualikan status lain', function (AppointmentStatus $status) {
    $s = $this->scenario;
    TriggerData::ani($s, AppointmentStatus::Waiting)->patient->update(['phone' => null]);
    TriggerData::ani($s, AppointmentStatus::Late);
    TriggerData::ani($s, $status);
    ($this->saveDelay)()->assertInertia(fn (Assert $page) => $page->hasFlash('delayWhatsapp', ['session_id' => $s->session->id, 'history_ids' => [$s->session->delayHistories()->sole()->id], 'recipient_count' => 3]));
})->with([AppointmentStatus::InService, AppointmentStatus::Completed, AppointmentStatus::NoShow, AppointmentStatus::PendingApproval, AppointmentStatus::Rejected, AppointmentStatus::Cancelled]);

it('mengirim id Changed baru saat 40 menjadi 60', function () {
    ($this->saveDelay)();
    $session = $this->scenario->session;
    ($this->saveDelay)(['minutes' => 60])->assertInertia(fn (Assert $page) => $page->hasFlash('delayWhatsapp', ['session_id' => $session->id, 'history_ids' => [$session->delayHistories()->where('action', SessionDelayAction::Changed)->sole()->id], 'recipient_count' => 1]));
});

it('tetap menampilkan toast tanpa tawaran kirim', function (array $first, array $next) {
    ($this->saveDelay)($first);
    ($this->saveDelay)($next)->assertInertia(fn (Assert $page) => $page->missingFlash('delayWhatsapp')->hasFlash('toast', ['type' => 'success', 'message' => 'Jadwal mundur disimpan.']));
})->with(['sama' => [[], []], 'alasan' => [[], ['reason' => 'previous_patient_long']], 'catatan' => [['reason' => 'other', 'note' => 'satu'], ['reason' => 'other', 'note' => 'dua']]]);

it('menyimpan tanda tanpa flash jika hanya Sedang Diperiksa', function () {
    $this->scenario->appointment->update(['status' => AppointmentStatus::InService]);
    ($this->saveDelay)()->assertInertia(fn (Assert $page) => $page->missingFlash('delayWhatsapp'));
    expect($this->scenario->session->refresh()->delay_minutes)->toBe(40);
});

it('hanya menawarkan sesi berikutnya yang baru berubah menit', function (bool $same) {
    $s = $this->scenario;
    $later = TriggerData::laterSession($s, '2026-12-28 06:00', '2026-12-28 08:00');
    TriggerData::ani($s, session: $later);
    $empty = TriggerData::laterSession($s, '2026-12-28 09:00', '2026-12-28 10:00');
    ($this->saveDelay)();
    if ($same) {
        $this->put(route('staff.queue.delay.update', $later), ['minutes' => 40, 'reason' => 'previous_patient_long'])->assertSessionHasNoErrors();
        $this->get('/staff/queue?session_id='.$later->id)->assertInertia(fn (Assert $page) => $page->hasFlash('delayWhatsapp'));
    }
    $response = ($this->saveDelay)(['apply_to_following' => true]);
    $response->assertInertia(fn (Assert $page) => $same ? $page->missingFlash('delayWhatsapp') : $page->hasFlash('delayWhatsapp', ['session_id' => $s->session->id, 'history_ids' => [$later->delayHistories()->sole()->id], 'recipient_count' => 1]));
    expect($empty->delayHistories()->count())->toBe(0);
})->with(['siang baru' => false, 'siang hanya alasan' => true]);

it('mengenali riwayat pengubah menit', function (SessionDelayAction $action, ?int $old, ?int $new, bool $expected) {
    expect(SessionDelayNotice::isMinuteChanging(new SessionDelayHistory(['action' => $action, 'old_minutes' => $old, 'new_minutes' => $new])))->toBe($expected);
})->with([[SessionDelayAction::Set, null, 40, true], [SessionDelayAction::Changed, 40, 60, true], [SessionDelayAction::Changed, 40, 40, false], [SessionDelayAction::Removed, 40, null, false]]);

it('mengecualikan sesi di luar hak dan sesi dengan batas menit lebih kecil', function (bool $foreign) {
    $s = $this->scenario;
    $later = TriggerData::laterSession($s, '2026-12-28 06:00', '2026-12-28 06:30');
    if ($foreign) {
        $branch = Branch::factory()->withOpeningHours()->create(['timezone' => 'Asia/Jakarta']);
        DoctorBranch::factory()->create(['doctor_id' => $s->doctor->id, 'branch_id' => $branch->id]);
        $later->update(['branch_id' => $branch->id]);
    } else {
        $schedule = PracticeSchedule::factory()->create([
            'doctor_id' => $s->doctor->id, 'branch_id' => $s->branch->id, 'day_of_week' => 1,
            'start_time' => '13:00:00', 'end_time' => '13:30:00', 'session_duration_minutes' => 30,
        ]);
        $later->update(['practice_schedule_id' => $schedule->id]);
    }
    TriggerData::ani($s, session: $later);
    ($this->saveDelay)(['apply_to_following' => true])->assertInertia(fn (Assert $page) => $page->hasFlash('delayWhatsapp', [
        'session_id' => $s->session->id, 'history_ids' => [$s->session->delayHistories()->sole()->id], 'recipient_count' => 1,
    ]));
    expect($later->delayHistories()->count())->toBe(0);
})->with(['di luar hak' => true, 'melebihi batas' => false]);
