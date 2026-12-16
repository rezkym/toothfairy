<?php

use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;

/**
 * D-494, D-636 (domains/08-assistant-calendar/spec.md §4.7 butir 1, backend.md §5; domains/05-queue/spec.md §Hari sesi dan sesi Dibatalkan,
 * §Sisa pasien setelah sesi lewat): flag `actions` di JSON detail mengikuti hari sesi dan sesi Dibatalkan. Sesi 08.00–09.00 waktu lokal
 * cabang pada Senin 10 November 2036, kecuali sesi lintas tengah malam.
 */
const CALENDAR_DAY_ZONES = ['Jakarta' => 'Asia/Jakarta', 'Jayapura' => 'Asia/Jayapura'];
const CALENDAR_DAY_BOUND = ['check_in', 'call', 'restore', 'mark_no_show'];
const CALENDAR_QUEUE_FLAGS = ['check_in', 'call', 'complete', 'mark_no_show', 'restore', 'reorder'];

beforeEach(function () {
    $this->withoutVite();
    $this->doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->doctorUser->doctor()->sole();
    $this->queueNumber = 0;
    $this->scenario = function (string $zone, string $startsLocal = '2036-11-10 08:00:00', string $endsLocal = '2036-11-10 09:00:00', SessionState $state = SessionState::Open): void {
        $this->zone = $zone;
        $this->branch = Branch::factory()->create(['timezone' => $zone]);
        DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
        $this->assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
        $this->session = AppointmentSession::factory()->create([
            'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'state' => $state,
            'starts_at' => CarbonImmutable::parse($startsLocal, $zone)->utc(), 'ends_at' => CarbonImmutable::parse($endsLocal, $zone)->utc(),
        ]);
    };
    $this->at = fn (string $local) => $this->travelTo(CarbonImmutable::parse($local, $this->zone)->utc());
    $this->actionsOf = function (AppointmentStatus $status): array {
        $appointment = Appointment::factory()->registered()->create(['appointment_session_id' => $this->session->id, 'status' => $status, 'queue_number' => ++$this->queueNumber, 'sort_order' => $this->queueNumber]);
        if ($status === AppointmentStatus::InService) {
            Visit::factory()->create(['appointment_id' => $appointment->id, 'patient_id' => $appointment->patient_id, 'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
        }

        return $this->actingAs($this->assistant)->getJson('/staff/calendar/appointments/'.$appointment->id)->assertOk()->json('actions');
    };
});

dataset('zona kalender', CALENDAR_DAY_ZONES);

it('D-636, QUEUE-04: di dalam hari sesi (termasuk sebelum mulai dan sesudah berakhir) tombol antrean tersedia menurut status', function (string $zone, string $local) {
    ($this->scenario)($zone);
    ($this->at)($local);

    expect(($this->actionsOf)(AppointmentStatus::Registered))->toMatchArray(['check_in' => true, 'call' => false, 'restore' => false, 'mark_no_show' => true]);
    expect(($this->actionsOf)(AppointmentStatus::Late))->toMatchArray(['check_in' => true, 'call' => false, 'restore' => true, 'mark_no_show' => true]);
    expect(($this->actionsOf)(AppointmentStatus::Waiting))->toMatchArray(['check_in' => false, 'call' => true, 'restore' => false, 'mark_no_show' => true]);
    expect(($this->actionsOf)(AppointmentStatus::NoShow))->toMatchArray(['check_in' => false, 'call' => false, 'restore' => true, 'mark_no_show' => false]);
})->with('zona kalender', ['2036-11-10 00:00:00', '2036-11-10 08:30:00', '2036-11-10 23:59:59']);

it('D-636, QUEUE-04: sebelum hari sesi semua tombol bergantung hari sesi tidak ditawarkan', function (string $zone, AppointmentStatus $status, string $local) {
    ($this->scenario)($zone);
    ($this->at)($local);

    $actions = ($this->actionsOf)($status);

    foreach (CALENDAR_DAY_BOUND as $flag) {
        expect($actions[$flag])->toBeFalse();
    }
})->with('zona kalender', [AppointmentStatus::Registered, AppointmentStatus::Late, AppointmentStatus::Waiting, AppointmentStatus::NoShow], ['2036-11-09 12:00:00', '2036-11-09 23:59:59']);

it('D-636, D-536: sesudah sesi lewat pasien tersisa hanya punya Tandai Tidak Hadir di antara aksi antrean bergantung hari sesi', function (string $zone, AppointmentStatus $status, string $local) {
    ($this->scenario)($zone);
    ($this->at)($local);

    $actions = ($this->actionsOf)($status);

    expect($actions['mark_no_show'])->toBeTrue()
        ->and($actions['check_in'])->toBeFalse()->and($actions['call'])->toBeFalse()->and($actions['restore'])->toBeFalse();
})->with('zona kalender', [AppointmentStatus::Registered, AppointmentStatus::Late, AppointmentStatus::Waiting], ['2036-11-11 00:00:00', '2036-11-14 10:00:00']);

it('D-636: pasien Tidak Hadir sesudah sesi lewat tidak punya tombol Pulihkan maupun Tidak Hadir', function (string $zone) {
    ($this->scenario)($zone);
    ($this->at)('2036-11-11 00:00:00');

    $actions = ($this->actionsOf)(AppointmentStatus::NoShow);

    expect($actions['restore'])->toBeFalse()->and($actions['mark_no_show'])->toBeFalse();
})->with('zona kalender');

it('D-636, D-536: sesi lintas tengah malam menawarkan tombol sampai ends_at, lalu hanya Tidak Hadir bagi pasien tersisa', function (string $zone) {
    ($this->scenario)($zone, '2036-11-10 20:00:00', '2036-11-11 01:00:00');

    ($this->at)('2036-11-11 00:59:59');
    expect(($this->actionsOf)(AppointmentStatus::Registered))->toMatchArray(['check_in' => true, 'mark_no_show' => true]);
    expect(($this->actionsOf)(AppointmentStatus::Waiting))->toMatchArray(['call' => true, 'mark_no_show' => true]);
    expect(($this->actionsOf)(AppointmentStatus::Late))->toMatchArray(['restore' => true]);

    ($this->at)('2036-11-11 01:00:00');
    expect(($this->actionsOf)(AppointmentStatus::Registered))->toMatchArray(['check_in' => false, 'mark_no_show' => true]);
    expect(($this->actionsOf)(AppointmentStatus::Waiting))->toMatchArray(['call' => false, 'mark_no_show' => true]);
    expect(($this->actionsOf)(AppointmentStatus::Late))->toMatchArray(['check_in' => false, 'restore' => false, 'mark_no_show' => true]);
})->with('zona kalender');

// PK-38 mengganti harapan lama (Atur urutan juga true setelah sesi lewat) menurut project_doc/domains/08-assistant-calendar/spec.md §4.7 butir 1
// (baris 131: "urut ulang tidak ditawarkan" bagi pasien tersisa setelah sesi lewat); Selesai tetap tidak dibatasi hari sesi.
it('D-636, PK-38: Selesai tidak dibatasi hari sesi; Atur urutan ada sebelum dan pada sesi, tidak setelah sesi lewat', function (string $zone, string $local) {
    ($this->scenario)($zone);
    ($this->at)($local);

    expect(($this->actionsOf)(AppointmentStatus::InService))->toMatchArray(['complete' => true, 'complete_reason' => null]);
    expect(($this->actionsOf)(AppointmentStatus::Waiting)['reorder'])->toBe($local === '2036-11-09 12:00:00');
})->with('zona kalender', ['2036-11-09 12:00:00', '2036-11-14 10:00:00']);

it('D-636, QUEUE-11: pada sesi Dibatalkan semua flag antrean false, kapan pun dan apa pun statusnya', function (string $zone, AppointmentStatus $status, string $local) {
    ($this->scenario)($zone, state: SessionState::Cancelled);
    ($this->at)($local);

    $actions = ($this->actionsOf)($status);

    foreach (CALENDAR_QUEUE_FLAGS as $flag) {
        expect($actions[$flag])->toBeFalse();
    }
})->with('zona kalender', [AppointmentStatus::Registered, AppointmentStatus::Late, AppointmentStatus::Waiting, AppointmentStatus::InService, AppointmentStatus::NoShow],
    ['2036-11-09 12:00:00', '2036-11-10 08:30:00', '2036-11-14 10:00:00']);

it('D-636: alasan Selesai nonaktif pada sesi Dibatalkan menyebut sesi dibatalkan bagi pasien yang belum selesai', function (AppointmentStatus $status) {
    ($this->scenario)('Asia/Jakarta', state: SessionState::Cancelled);
    ($this->at)('2036-11-10 08:30:00');

    expect(($this->actionsOf)($status)['complete_reason'])->toBe('Sesi ini sudah dibatalkan.');
})->with([AppointmentStatus::Registered, AppointmentStatus::Late, AppointmentStatus::Waiting, AppointmentStatus::InService]);

// PK-38 mengganti harapan lama (cancel true juga setelah sesi lewat) menurut project_doc/domains/04-booking/spec.md §4.6 butir 4 dan
// project_doc/domains/08-assistant-calendar/spec.md §4.7 butir 1: pasien tersisa setelah sesi lewat tanpa Batalkan; Pindah jadwal tetap.
it('D-636, PK-38: flag cancel dan reschedule tidak berubah oleh hari sesi maupun sesi Dibatalkan; cancel hilang setelah sesi lewat', function (SessionState $state, string $local, bool $cancel) {
    ($this->scenario)('Asia/Jakarta', state: $state);
    ($this->at)($local);

    $actions = ($this->actionsOf)(AppointmentStatus::Registered);

    expect($actions['cancel'])->toBe($cancel)->and($actions['reschedule'])->toBeTrue();
})->with([
    'sesi dibuka di dalam hari sesi' => [SessionState::Open, '2036-11-10 08:30:00', true],
    'sesi dibuka sebelum hari sesi' => [SessionState::Open, '2036-11-09 12:00:00', true],
    'sesi dibuka sesudah sesi lewat' => [SessionState::Open, '2036-11-14 10:00:00', false],
    'sesi dibatalkan' => [SessionState::Cancelled, '2036-11-10 08:30:00', true],
]);
