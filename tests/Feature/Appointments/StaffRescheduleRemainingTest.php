<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Notifications\AppointmentRescheduled;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;

// PK-38, D-536, D-539, D-697: Pindah jadwal petugas menerima Terdaftar dan Terlambat seperti biasa, dan Menunggu hanya pada sesi lewat
// (pengecualian sempit, domains/04-booking/spec.md §4.7 butir 3); alasan wajib dan pemberitahuan ke pasien tetap (§4.7 butir 4, §4.10).
// Sesi asal Senin, 10 November 2036 08.00–09.00 waktu cabang; sesi tujuan Rabu, 12 November 2036.
const STATUS_MOVE_MESSAGE = 'Pendaftaran ini tidak dapat dipindahkan karena pasien sudah check-in atau pendaftaran sudah selesai.';

beforeEach(function () {
    $this->doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->doctorUser->doctor()->sole();
    $this->scenario = function (string $zone): void {
        $this->zone = $zone;
        $this->branch = Branch::factory()->create(['timezone' => $zone]);
        DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
        $this->registrar = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
        $this->origin = AppointmentSession::factory()->create([
            'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'queue_version' => 4,
            'starts_at' => CarbonImmutable::parse('2036-11-10 08:00:00', $zone)->utc(), 'ends_at' => CarbonImmutable::parse('2036-11-10 09:00:00', $zone)->utc(),
        ]);
        $this->target = AppointmentSession::factory()->create([
            'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'capacity' => 3, 'queue_version' => 9,
            'starts_at' => CarbonImmutable::parse('2036-11-12 08:00:00', $zone)->utc(), 'ends_at' => CarbonImmutable::parse('2036-11-12 09:00:00', $zone)->utc(),
        ]);
    };
    $this->at = fn (string $local) => $this->travelTo(CarbonImmutable::parse($local, $this->zone)->utc());
    $this->makeAppointment = fn (string $status): Appointment => Appointment::factory()->registered()->create([
        'appointment_session_id' => $this->origin->id, 'status' => $status, 'queue_number' => 1, 'sort_order' => 1,
    ]);
    $this->move = fn (Appointment $appointment, ?User $actor = null, array $payload = []) => $this->actingAs($actor ?? $this->registrar)
        ->postJson(route('staff.appointments.reschedule', $appointment), $payload + ['appointment_session_id' => $this->target->id, 'reason' => 'Sesi sudah lewat', 'whatsapp_send' => false]);
});

it('PK-38, D-697: petugas memindah pasien Menunggu yang tersisa setelah sesi lewat; asal dibatalkan, pasien diberi tahu', function (string $zone) {
    Notification::fake();
    ($this->scenario)($zone);
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $waiting = ($this->makeAppointment)('waiting');
    $waiting->update(['patient_id' => Patient::query()->where('account_user_id', $owner->id)->sole()->id]);
    ($this->at)('2036-11-11 00:00:00');

    ($this->move)($waiting)->assertCreated();

    $new = Appointment::query()->where('rescheduled_from_appointment_id', $waiting->id)->sole();
    expect($new->status)->toBe(AppointmentStatus::Registered)->and($new->appointment_session_id)->toBe($this->target->id)
        ->and($waiting->refresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and($waiting->cancellation_reason)->toBe('Dipindahkan ke '.$new->reference_number);
    Notification::assertSentTo($owner, AppointmentRescheduled::class);
})->with(['Asia/Jakarta', 'Asia/Jayapura']);

it('PK-38, D-697: pasien Menunggu pada hari sesi tetap tidak dapat dipindahkan (pengecualian hanya setelah sesi lewat)', function () {
    ($this->scenario)('Asia/Makassar');
    $waiting = ($this->makeAppointment)('waiting');
    ($this->at)('2036-11-10 23:59:59');
    $before = $waiting->refresh()->getRawOriginal();

    ($this->move)($waiting)->assertUnprocessable()->assertJsonValidationErrors(['status' => STATUS_MOVE_MESSAGE]);

    expect($waiting->refresh()->getRawOriginal())->toBe($before)->and($this->target->refresh()->queue_version)->toBe(9);
    $this->assertDatabaseCount('appointments', 1);
});

it('PK-38, D-697: Terdaftar dan Terlambat tetap dapat dipindahkan setelah sesi lewat', function (string $status) {
    Notification::fake();
    ($this->scenario)('Asia/Jakarta');
    $appointment = ($this->makeAppointment)($status);
    ($this->at)('2036-11-11 00:00:00');

    ($this->move)($appointment)->assertCreated();

    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Cancelled);
})->with(['registered', 'late']);

it('PK-38, D-697: sedang diperiksa, selesai, Tidak Hadir, Dibatalkan, Ditolak, dan menunggu persetujuan tetap ditolak setelah sesi lewat', function (string $status) {
    ($this->scenario)('Asia/Jakarta');
    $appointment = ($this->makeAppointment)($status);
    ($this->at)('2036-11-12 09:00:00');

    ($this->move)($appointment)->assertUnprocessable()->assertJsonValidationErrors(['status' => STATUS_MOVE_MESSAGE]);
})->with(['pending_approval', 'in_service', 'completed', 'no_show', 'cancelled', 'rejected']);

it('PK-38, D-697: alasan tetap wajib dan dokter murni tetap ditolak untuk pasien Menunggu setelah sesi lewat', function () {
    ($this->scenario)('Asia/Jakarta');
    $waiting = ($this->makeAppointment)('waiting');
    ($this->at)('2036-11-12 09:00:00');

    ($this->move)($waiting, null, ['reason' => ''])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
    ($this->move)($waiting, $this->doctorUser)->assertForbidden();

    expect($waiting->refresh()->status)->toBe(AppointmentStatus::Waiting);
});
