<?php

use App\Actions\Queue\CallNextAppointment;
use App\Actions\Queue\CheckInAppointment;
use App\Actions\Queue\CompleteAppointment;
use App\Actions\Queue\MarkAppointmentNoShow;
use App\Actions\Queue\ReorderQueue;
use App\Actions\Queue\RestoreAppointmentToQueue;
use App\Actions\Queue\StartAppointmentService;
use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Models\Visit;
use App\Support\WhatsappSendChoice;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * D-494, D-635 (domains/05-queue/spec.md §4 Hari sesi dan sesi Dibatalkan, §Sisa pasien setelah sesi lewat, QUEUE-04, QUEUE-11):
 * Check-in, Panggil, Pulihkan, dan Tandai Tidak Hadir hanya pada hari sesi (tengah malam lokal cabang, diperpanjang sampai `ends_at`
 * bagi sesi lintas tengah malam); Tidak Hadir bagi pasien tersisa setelah sesi lewat tetap diterima; semua aksi ditolak pada sesi Dibatalkan.
 * Sesi 08.00–09.00 waktu lokal cabang pada Senin 10 November 2036, kecuali sesi lintas tengah malam (20.00–01.00).
 */
const SESSION_DAY_ZONES = ['Jakarta' => 'Asia/Jakarta', 'Jayapura' => 'Asia/Jayapura'];
const OUTSIDE_DAY_MESSAGE = 'Aksi ini hanya bisa dilakukan pada hari sesi, Senin, 10 November 2036.';
const CANCELLED_MESSAGE = 'Sesi ini sudah dibatalkan. Aksi antrean tidak bisa dilakukan.';

beforeEach(function () {
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->queueNumber = 0;

    $this->scenario = function (string $zone, string $startsLocal = '2036-11-10 08:00:00', string $endsLocal = '2036-11-10 09:00:00', SessionState $state = SessionState::Open): void {
        $this->zone = $zone;
        $this->branch = Branch::factory()->create(['timezone' => $zone]);
        DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
        $this->session = AppointmentSession::factory()->create([
            'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'queue_version' => 4, 'state' => $state,
            'starts_at' => CarbonImmutable::parse($startsLocal, $zone)->utc(), 'ends_at' => CarbonImmutable::parse($endsLocal, $zone)->utc(),
        ]);
    };
    $this->at = fn (string $local) => $this->travelTo(CarbonImmutable::parse($local, $this->zone)->utc());
    $this->makeRow = function (AppointmentStatus $status): Appointment {
        $this->queueNumber++;
        $appointment = Appointment::factory()->registered()->create([
            'appointment_session_id' => $this->session->id, 'status' => $status,
            'queue_number' => $this->queueNumber, 'sort_order' => $this->queueNumber,
        ]);
        if ($status === AppointmentStatus::InService) {
            Visit::factory()->create([
                'appointment_id' => $appointment->id, 'patient_id' => $appointment->patient_id,
                'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'started_at' => now(), 'finished_at' => null,
            ]);
            $this->session->update(['current_appointment_id' => $appointment->id]);
        }

        return $appointment;
    };
    // Status awal tiap aksi dan status hasilnya bila diterima.
    $this->actionFrom = [
        'check-in' => [AppointmentStatus::Registered, AppointmentStatus::Waiting],
        'panggil' => [AppointmentStatus::Waiting, AppointmentStatus::InService],
        'panggil berikutnya' => [AppointmentStatus::Waiting, AppointmentStatus::InService],
        'pulihkan' => [AppointmentStatus::Late, AppointmentStatus::Waiting],
        'tidak hadir' => [AppointmentStatus::Registered, AppointmentStatus::NoShow],
        'tidak hadir massal' => [AppointmentStatus::Registered, AppointmentStatus::NoShow],
        'selesai' => [AppointmentStatus::InService, AppointmentStatus::Completed],
    ];
    $this->perform = function (string $action, Appointment $row): void {
        match ($action) {
            'check-in' => app(CheckInAppointment::class)->handle($row, $this->staff),
            'panggil' => app(StartAppointmentService::class)->handle($row, $this->staff),
            'panggil berikutnya' => app(CallNextAppointment::class)->handle($this->session, $this->staff),
            'pulihkan' => app(RestoreAppointmentToQueue::class)->handle($row, $this->staff),
            'tidak hadir' => app(MarkAppointmentNoShow::class)->handle($row, $this->staff, new WhatsappSendChoice(false, null)),
            'selesai' => app(CompleteAppointment::class)->handle($row, $this->staff),
            'tidak hadir massal' => $this->actingAs($this->staff)->post(route('staff.appointments.no-show-selected'), ['whatsapp_send' => false, 'ids' => [$row->id]]),
        };
    };
    $this->expectAccepted = function (string $action, ?AppointmentStatus $from = null): void {
        [$defaultFrom, $to] = $this->actionFrom[$action];
        $row = ($this->makeRow)($from ?? $defaultFrom);
        ($this->perform)($action, $row);
        expect($row->refresh()->status)->toBe($to);
    };
    $this->expectRejected = function (string $action, string $message, ?AppointmentStatus $from = null): void {
        [$defaultFrom] = $this->actionFrom[$action];
        $from ??= $defaultFrom;
        $row = ($this->makeRow)($from);
        $version = $this->session->refresh()->queue_version;
        if ($action === 'tidak hadir massal') {
            ($this->perform)($action, $row);
            $toast = null;
            $this->get(route('staff.queue.show'))->assertInertia(function (Assert $page) use (&$toast): void {
                $toast = $page->toArray()['flash']['toast'] ?? null;
            });
            expect($toast['type'])->toBe('warning')->and($toast['message'])->toContain($message);
        } else {
            try {
                ($this->perform)($action, $row);
                $this->fail('Aksi harus ditolak.');
            } catch (ValidationException $exception) {
                expect($exception->status)->toBe(422)->and($exception->errors())->toBe(['status' => [$message]]);
            }
        }
        expect($row->refresh()->status)->toBe($from)->and($this->session->refresh()->queue_version)->toBe($version);
        $this->assertDatabaseCount('appointment_events', 0);
        $this->assertDatabaseCount('visits', $from === AppointmentStatus::InService ? 1 : 0);
    };
});

dataset('zona cabang', SESSION_DAY_ZONES);
dataset('aksi hari sesi', ['check-in', 'panggil', 'panggil berikutnya', 'pulihkan', 'tidak hadir', 'tidak hadir massal']);
dataset('aksi tanpa tidak hadir', ['check-in', 'panggil', 'panggil berikutnya', 'pulihkan']);

it('QUEUE-04, D-494: aksi ditolak sebelum hari sesi (sehari sebelum dan satu detik sebelum tengah malam lokal) dengan pesan hari sesi', function (string $zone, string $action, string $local) {
    ($this->scenario)($zone);
    ($this->at)($local);

    ($this->expectRejected)($action, OUTSIDE_DAY_MESSAGE);
})->with('zona cabang', 'aksi hari sesi', ['2036-11-09 12:00:00', '2036-11-09 23:59:59']);

it('QUEUE-04, D-494: Check-in, Panggil, dan Pulihkan ditolak tepat di tengah malam lokal sesudah hari sesi dan sesudahnya', function (string $zone, string $action, string $local) {
    ($this->scenario)($zone);
    ($this->at)($local);

    ($this->expectRejected)($action, OUTSIDE_DAY_MESSAGE);
})->with('zona cabang', 'aksi tanpa tidak hadir', ['2036-11-11 00:00:00', '2036-11-14 10:00:00']);

it('QUEUE-04, D-494: semua aksi diterima di dalam hari sesi, termasuk sebelum sesi mulai dan sesudah sesi berakhir pada hari yang sama', function (string $zone, string $action, string $local) {
    ($this->scenario)($zone);
    ($this->at)($local);

    ($this->expectAccepted)($action);
})->with('zona cabang', 'aksi hari sesi', ['2036-11-10 00:00:00', '2036-11-10 08:30:00', '2036-11-10 15:00:00', '2036-11-10 23:59:59']);

it('QUEUE-04, D-494, D-536: Tandai Tidak Hadir bagi pasien Terdaftar, Terlambat, atau Menunggu yang tersisa setelah sesi lewat diterima, status lain tidak berubah otomatis', function (string $zone, string $action, AppointmentStatus $from, string $local) {
    ($this->scenario)($zone);
    ($this->at)($local);
    $other = ($this->makeRow)(AppointmentStatus::Waiting);

    ($this->expectAccepted)($action, $from);

    expect($other->refresh()->status)->toBe(AppointmentStatus::Waiting);
})->with('zona cabang', ['tidak hadir', 'tidak hadir massal'], [AppointmentStatus::Registered, AppointmentStatus::Late, AppointmentStatus::Waiting], ['2036-11-11 00:00:00', '2036-11-14 10:00:00']);

it('QUEUE-04, D-494: Selesai dan Atur urutan tidak dibatasi hari sesi pada sesi yang tidak Dibatalkan', function (string $zone, string $local) {
    ($this->scenario)($zone);
    ($this->at)($local);

    ($this->expectAccepted)('selesai');
    $first = ($this->makeRow)(AppointmentStatus::Registered);
    $second = ($this->makeRow)(AppointmentStatus::Waiting);
    app(ReorderQueue::class)->handle($this->session, [$second->id, $first->id], $this->staff, 'Dokter meminta urutan ditukar');
    expect($second->refresh()->sort_order)->toBeLessThan($first->refresh()->sort_order);
})->with('zona cabang', ['2036-11-09 12:00:00', '2036-11-11 00:00:00', '2036-11-14 10:00:00']);

it('QUEUE-04, D-494, D-536: sesi lintas tengah malam (20.00–01.00) tetap bisa dijalankan sampai ends_at hari berikutnya', function (string $zone, string $action, string $local) {
    ($this->scenario)($zone, '2036-11-10 20:00:00', '2036-11-11 01:00:00');
    ($this->at)($local);

    ($this->expectAccepted)($action);
})->with('zona cabang', 'aksi hari sesi', ['2036-11-10 00:00:00', '2036-11-10 20:30:00', '2036-11-11 00:00:00', '2036-11-11 00:30:00', '2036-11-11 00:59:59']);

it('QUEUE-04, D-494, D-536: sesi lintas tengah malam ditolak tepat pada ends_at, kecuali Tidak Hadir bagi pasien tersisa', function (string $zone, string $local) {
    ($this->scenario)($zone, '2036-11-10 20:00:00', '2036-11-11 01:00:00');
    ($this->at)($local);

    foreach (['check-in', 'panggil', 'panggil berikutnya', 'pulihkan'] as $action) {
        ($this->expectRejected)($action, OUTSIDE_DAY_MESSAGE);
    }
    ($this->expectAccepted)('tidak hadir');
    ($this->expectAccepted)('tidak hadir massal');
})->with('zona cabang', ['2036-11-11 01:00:00', '2036-11-11 12:00:00']);

it('QUEUE-04, D-494: sesi lintas tengah malam ditolak untuk semua aksi sebelum hari sesi', function (string $zone, string $action) {
    ($this->scenario)($zone, '2036-11-10 20:00:00', '2036-11-11 01:00:00');
    ($this->at)('2036-11-09 23:59:59');

    ($this->expectRejected)($action, OUTSIDE_DAY_MESSAGE);
})->with('zona cabang', 'aksi hari sesi');

it('QUEUE-11, D-494: sesi Dibatalkan menolak semua aksi antrean kapan pun, tanpa event dan tanpa mengubah versi', function (string $zone, string $action, string $local) {
    ($this->scenario)($zone, state: SessionState::Cancelled);
    ($this->at)($local);

    ($this->expectRejected)($action, CANCELLED_MESSAGE);
})->with('zona cabang', ['check-in', 'panggil', 'panggil berikutnya', 'pulihkan', 'tidak hadir', 'tidak hadir massal', 'selesai'],
    ['2036-11-09 12:00:00', '2036-11-10 08:30:00', '2036-11-11 00:00:00', '2036-11-14 10:00:00']);

it('QUEUE-11, D-494: Panggil berikutnya pada sesi Dibatalkan tanpa pasien Menunggu tetap ditolak dengan pesan sesi batal', function () {
    ($this->scenario)('Asia/Jakarta', state: SessionState::Cancelled);
    ($this->at)('2036-11-10 08:30:00');

    expect(fn () => app(CallNextAppointment::class)->handle($this->session, $this->staff))
        ->toThrow(ValidationException::class, CANCELLED_MESSAGE);
});

it('QUEUE-11, D-494: Atur urutan ditolak pada sesi Dibatalkan dengan kunci status', function () {
    ($this->scenario)('Asia/Jakarta', state: SessionState::Cancelled);
    ($this->at)('2036-11-10 08:30:00');
    $first = ($this->makeRow)(AppointmentStatus::Registered);
    $second = ($this->makeRow)(AppointmentStatus::Waiting);

    try {
        app(ReorderQueue::class)->handle($this->session, [$second->id, $first->id], $this->staff, 'Tukar urutan');
        $this->fail('Atur urutan harus ditolak.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe(['status' => [CANCELLED_MESSAGE]]);
    }

    expect($first->refresh()->sort_order)->toBe(1)->and($second->refresh()->sort_order)->toBe(2)
        ->and($this->session->refresh()->queue_version)->toBe(4);
    $this->assertDatabaseCount('appointment_events', 0);
});

it('QUEUE-11, D-494: sesi Dibatalkan di luar hari sesi memakai pesan sesi batal, bukan pesan hari sesi', function () {
    ($this->scenario)('Asia/Jakarta', state: SessionState::Cancelled);
    ($this->at)('2036-11-14 10:00:00');

    ($this->expectRejected)('check-in', CANCELLED_MESSAGE);
});

it('QUEUE-04, D-148, D-494: setiap route aksi menolak di luar hari sesi atau pada sesi Dibatalkan dengan 422 kunci status', function (string $routeName, AppointmentStatus $from, SessionState $state, string $local, string $message) {
    ($this->scenario)('Asia/Jakarta', state: $state);
    ($this->at)($local);
    $row = ($this->makeRow)($from);
    $second = ($this->makeRow)(AppointmentStatus::Waiting);
    $this->actingAs($this->staff);

    $response = match ($routeName) {
        'staff.queue.call-next' => $this->postJson(route($routeName, $this->session)),
        'staff.queue.reorder' => $this->postJson(route($routeName, $this->session), ['ordered_appointment_ids' => [$second->id, $row->id], 'reason' => 'Tukar urutan']),
        default => $this->postJson(route($routeName, $row), ['whatsapp_send' => false]),
    };

    $response->assertUnprocessable()->assertJsonValidationErrors(['status' => $message]);
    expect($row->refresh()->status)->toBe($from)->and($this->session->refresh()->queue_version)->toBe(4);
    $this->assertDatabaseCount('appointment_events', 0);
})->with([
    'check-in di luar hari' => ['staff.appointments.check-in', AppointmentStatus::Registered, SessionState::Open, '2036-11-11 00:00:00', OUTSIDE_DAY_MESSAGE],
    'panggil di luar hari' => ['staff.appointments.call', AppointmentStatus::Waiting, SessionState::Open, '2036-11-09 12:00:00', OUTSIDE_DAY_MESSAGE],
    'panggil berikutnya di luar hari' => ['staff.queue.call-next', AppointmentStatus::Waiting, SessionState::Open, '2036-11-11 00:00:00', OUTSIDE_DAY_MESSAGE],
    'pulihkan di luar hari' => ['staff.appointments.restore', AppointmentStatus::Late, SessionState::Open, '2036-11-11 00:00:00', OUTSIDE_DAY_MESSAGE],
    'tidak hadir sebelum hari sesi' => ['staff.appointments.no-show', AppointmentStatus::Registered, SessionState::Open, '2036-11-09 12:00:00', OUTSIDE_DAY_MESSAGE],
    'check-in sesi batal' => ['staff.appointments.check-in', AppointmentStatus::Registered, SessionState::Cancelled, '2036-11-10 08:30:00', CANCELLED_MESSAGE],
    'panggil sesi batal' => ['staff.appointments.call', AppointmentStatus::Waiting, SessionState::Cancelled, '2036-11-10 08:30:00', CANCELLED_MESSAGE],
    'panggil berikutnya sesi batal' => ['staff.queue.call-next', AppointmentStatus::Waiting, SessionState::Cancelled, '2036-11-10 08:30:00', CANCELLED_MESSAGE],
    'selesai sesi batal' => ['staff.appointments.complete', AppointmentStatus::InService, SessionState::Cancelled, '2036-11-10 08:30:00', CANCELLED_MESSAGE],
    'tidak hadir sesi batal' => ['staff.appointments.no-show', AppointmentStatus::Registered, SessionState::Cancelled, '2036-11-10 08:30:00', CANCELLED_MESSAGE],
    'pulihkan sesi batal' => ['staff.appointments.restore', AppointmentStatus::Late, SessionState::Cancelled, '2036-11-10 08:30:00', CANCELLED_MESSAGE],
    'atur urutan sesi batal' => ['staff.queue.reorder', AppointmentStatus::Registered, SessionState::Cancelled, '2036-11-10 08:30:00', CANCELLED_MESSAGE],
]);
