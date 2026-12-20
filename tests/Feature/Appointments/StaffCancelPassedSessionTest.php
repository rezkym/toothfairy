<?php

use App\Actions\Appointments\CancelAppointment;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Notifications\AppointmentCancelledByStaff;
use App\Support\WhatsappSendChoice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

// PK-38, D-536, D-539, D-561, D-635, D-696: pasien Terdaftar, Terlambat, atau Menunggu yang tersisa setelah sesi lewat tidak dapat
// dibatalkan petugas; aksinya hanya Tandai Tidak Hadir atau Pindah jadwal. Dokumen:
// project_doc/domains/04-booking/spec.md §4.6 butir 4, project_doc/domains/05-queue/spec.md §Sisa pasien setelah sesi lewat.
// Sesi Senin, 10 November 2036 08.00–09.00 waktu cabang; "lewat" = tengah malam lokal berikutnya (D-635).
const PASSED_CANCEL_MESSAGE = 'Pendaftaran pada sesi yang sudah lewat tidak dapat dibatalkan. Pilih Tandai Tidak Hadir atau Pindah jadwal.';

beforeEach(function () {
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->scenario = function (string $zone, string $startsLocal = '2036-11-10 08:00:00', string $endsLocal = '2036-11-10 09:00:00'): void {
        $this->zone = $zone;
        $this->branch = Branch::factory()->create(['timezone' => $zone]);
        DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
        $this->session = AppointmentSession::factory()->create([
            'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'queue_version' => 4,
            'starts_at' => CarbonImmutable::parse($startsLocal, $zone)->utc(), 'ends_at' => CarbonImmutable::parse($endsLocal, $zone)->utc(),
        ]);
    };
    $this->at = fn (string $local) => $this->travelTo(CarbonImmutable::parse($local, $this->zone)->utc());
    $this->queueNumber = 0;
    $this->makeAppointment = fn (string $status): Appointment => Appointment::factory()->registered()->create([
        'appointment_session_id' => $this->session->id, 'status' => $status,
        'queue_number' => ++$this->queueNumber, 'sort_order' => $this->queueNumber,
    ]);
    $this->cancel = fn (Appointment $appointment, ?string $reason = 'Dokter berhalangan') => $this->actingAs($this->staff)
        ->postJson(route('staff.appointments.cancel', $appointment), ['whatsapp_send' => false, ...($reason === null ? [] : ['cancellation_reason' => $reason])]);
});

it('PK-38, D-561, D-696: petugas tidak dapat membatalkan pasien tersisa setelah sesi lewat; tidak ada yang berubah', function (string $zone, string $status) {
    Notification::fake();
    ($this->scenario)($zone);
    $appointment = ($this->makeAppointment)($status);
    ($this->at)('2036-11-11 00:00:00'); // tengah malam lokal: hari sesi berakhir
    $before = $appointment->refresh()->getRawOriginal();

    ($this->cancel)($appointment)->assertUnprocessable()->assertJsonValidationErrors(['status' => PASSED_CANCEL_MESSAGE]);

    expect($appointment->refresh()->getRawOriginal())->toBe($before)->and($this->session->refresh()->queue_version)->toBe(4);
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('activity_log', 0);
    Notification::assertNothingSent();
})->with(['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura'])->with(['registered', 'late', 'waiting']);

it('PK-38, D-635, D-696: batas tengah malam lokal inklusif untuk hari sesi dan eksklusif untuk sesi lewat', function (string $zone) {
    ($this->scenario)($zone);
    $onTheDay = ($this->makeAppointment)('registered');
    ($this->at)('2036-11-10 23:59:59');
    ($this->cancel)($onTheDay)->assertRedirect()->assertSessionHasNoErrors();
    expect($onTheDay->refresh()->status)->toBe(AppointmentStatus::Cancelled);

    $passed = ($this->makeAppointment)('waiting');
    ($this->at)('2036-11-11 00:00:00');
    ($this->cancel)($passed)->assertUnprocessable()->assertJsonValidationErrors(['status' => PASSED_CANCEL_MESSAGE]);
    expect($passed->refresh()->status)->toBe(AppointmentStatus::Waiting);
})->with(['Asia/Jakarta', 'Asia/Jayapura']);

it('PK-38, D-635, D-696: sesi lintas tengah malam berlangsung sampai ends_at', function () {
    ($this->scenario)('Asia/Makassar', '2036-11-10 20:00:00', '2036-11-11 01:00:00');
    $appointment = ($this->makeAppointment)('late');

    ($this->at)('2036-11-11 00:59:59');
    ($this->cancel)($appointment)->assertRedirect()->assertSessionHasNoErrors();
    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Cancelled);

    $other = ($this->makeAppointment)('late');
    ($this->at)('2036-11-11 01:00:00');
    ($this->cancel)($other)->assertUnprocessable()->assertJsonValidationErrors(['status' => PASSED_CANCEL_MESSAGE]);
});

it('PK-38, D-696: pendaftaran menunggu persetujuan pada sesi lewat bukan pasien tersisa dan tetap dapat dibatalkan petugas', function () {
    ($this->scenario)('Asia/Jakarta');
    $pending = ($this->makeAppointment)('pending_approval');
    ($this->at)('2036-11-12 09:00:00');

    ($this->cancel)($pending)->assertRedirect()->assertSessionHasNoErrors();

    expect($pending->refresh()->status)->toBe(AppointmentStatus::Cancelled);
});

it('PK-38, D-696: galat alasan wajib mendahului penolakan sesi lewat; Action tidak menerima alasan kosong', function () {
    ($this->scenario)('Asia/Jakarta');
    $appointment = ($this->makeAppointment)('registered');
    ($this->at)('2036-11-12 09:00:00');

    ($this->cancel)($appointment, null)->assertUnprocessable()->assertJsonValidationErrors(['cancellation_reason'])
        ->assertJsonMissingValidationErrors(['status']);
    expect(fn () => app(CancelAppointment::class)->handle($appointment, $this->staff, ['by_staff' => true, 'cancellation_reason' => null], new WhatsappSendChoice(false, null)))
        ->toThrow(ValidationException::class);
});

it('PK-38, D-696: petugas di luar cakupan tetap 404 sebelum aturan sesi lewat', function () {
    ($this->scenario)('Asia/Jakarta');
    $appointment = ($this->makeAppointment)('registered');
    ($this->at)('2036-11-12 09:00:00');
    $outsider = User::factory()->doctor()->withCurrentConsent()->create();

    $this->actingAs($outsider)->postJson(route('staff.appointments.cancel', $appointment), ['whatsapp_send' => false, 'cancellation_reason' => 'Alasan'])->assertNotFound();
});

it('PK-38, D-696: pembatalan oleh pasien dan oleh sistem tidak berubah (pasien tetap memakai batas 60 menit)', function () {
    Notification::fake();
    ($this->scenario)('Asia/Jakarta');
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $appointment = ($this->makeAppointment)('registered');
    $appointment->update(['patient_id' => Patient::query()->where('account_user_id', $owner->id)->sole()->id]);
    ($this->at)('2036-11-12 09:00:00');

    $this->actingAs($owner)->postJson(route('patient.appointments.cancel', $appointment))
        ->assertUnprocessable()->assertJsonValidationErrors(['appointment_session_id']);
    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Registered);
    Notification::assertNotSentTo($owner, AppointmentCancelledByStaff::class);
});
