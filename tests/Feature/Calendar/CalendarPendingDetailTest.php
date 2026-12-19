<?php

use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

// domains/08-assistant-calendar/backend.md §5 (JSON detail untuk pending) [D-315], actions reorder/reschedule [D-316], "Jadwal lama" [D-323].
beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:00:00', 'UTC'));
    $this->doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->doctorUser->doctor()->sole();
    $this->doctor->update(['display_name' => 'drg. Rina']);
    $this->branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $this->session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'starts_at' => '2036-11-10 02:00:00', 'ends_at' => '2036-11-10 03:00:00']);
    $this->patient = Patient::factory()->create(['name' => 'Pasien A', 'nik' => '3201010101010001', 'address' => 'Jl. Rahasia 1', 'birth_date' => '1990-01-01']);
    $this->pending = Appointment::factory()->pendingApproval()->for($this->session, 'session')->create(['patient_id' => $this->patient->id]);
    $this->detail = fn (Appointment $appointment, ?User $user = null) => $this->actingAs($user ?? $this->assistant)
        ->getJson('/staff/calendar/appointments/'.$appointment->id)->assertOk()->json();
    // Pendaftaran asal permintaan ubah jadwal pasien (D-131) di sesi lain.
    $this->origin = function (AppointmentStatus $status, ?AppointmentSession $session = null): Appointment {
        $session ??= AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
            'starts_at' => '2036-11-12 03:00:00', 'ends_at' => '2036-11-12 04:00:00']);
        $origin = Appointment::factory()->registered()->for($session, 'session')
            ->create(['status' => $status, 'patient_id' => $this->patient->id, 'cancellation_reason' => 'Alasan asal rahasia']);
        $this->pending->update(['rescheduled_from_appointment_id' => $origin->id]);

        return $origin;
    };
});

it('D-315: detail pending 200 dengan whitelist, queue_number null, dan aksi Setujui/Tolak', function () {
    $json = ($this->detail)($this->pending);
    expect(array_keys($json))->toBe(['id', 'reference_number', 'source', 'source_label', 'status', 'status_label', 'queue_number', 'rejection_reason', 'cancellation_reason',
        'patient_name', 'medical_record_number', 'session_id', 'doctor_name', 'branch_name', 'branch_timezone', 'starts_at', 'ends_at', 'session_delay_minutes', 'session_past_hours_unserved_count', 'visit_id', 'visit_url', 'patient_url',
        'actions', 'wizard', 'reschedule_from'])
        ->and($json)->toMatchArray(['id' => $this->pending->id, 'status' => 'pending_approval', 'status_label' => 'Menunggu Persetujuan', 'queue_number' => null, 'reschedule_from' => null])
        ->and($json['actions'])->toBe([
            'check_in' => false, 'call' => false, 'complete' => false, 'complete_reason' => 'Pendaftaran belum disetujui.',
            'mark_no_show' => false, 'restore' => false, 'cancel' => true,
            'approve' => true, 'reject' => true, 'reorder' => false, 'reschedule' => false,
        ]);
    $text = json_encode($json);
    expect($text)->not->toContain('3201010101010001')->not->toContain('Jl. Rahasia')->not->toContain('1990-01-01')->not->toContain($this->patient->phone);
    foreach (['nik', 'phone', 'email', 'address', 'birth_date', 'internal_note'] as $key) {
        expect($text)->not->toContain('"'.$key.'"');
    }
});

it('D-315: approve false bila sesi ditutup atau sudah selesai; reject tetap', function (array $attributes) {
    $this->session->update($attributes);
    expect(($this->detail)($this->pending)['actions'])->toMatchArray(['approve' => false, 'reject' => true]);
})->with([
    'ditutup' => [['state' => SessionState::Closed]],
    'selesai' => [['starts_at' => '2036-11-09 23:00:00', 'ends_at' => '2036-11-10 00:30:00']],
]);

it('D-315: detail pending di luar scope praktik tetap 404', function () {
    $foreign = DoctorBranch::factory()->create();
    $foreignPending = Appointment::factory()->pendingApproval()->for(AppointmentSession::factory()->create(['doctor_id' => $foreign->doctor_id, 'branch_id' => $foreign->branch_id]), 'session')->create();
    $this->actingAs($this->assistant)->getJson("/staff/calendar/appointments/{$foreignPending->id}")->assertNotFound();
});

it('D-316: actions.reorder dan actions.reschedule sama dengan flag kotak', function () {
    $registered = Appointment::factory()->registered()->for($this->session, 'session')->create();
    $waiting = Appointment::factory()->registered()->for($this->session, 'session')->create(['status' => AppointmentStatus::Waiting, 'queue_number' => 2, 'sort_order' => 2]);
    expect(($this->detail)($registered)['actions'])->toMatchArray(['approve' => false, 'reject' => false, 'reorder' => true, 'reschedule' => true])
        ->and(($this->detail)($waiting)['actions'])->toMatchArray(['reorder' => true, 'reschedule' => false]);
    // Pengganti pending_approval menghalangi pindah jadwal (RescheduleAppointment.php:34-36).
    $other = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'starts_at' => '2036-11-11 02:00:00', 'ends_at' => '2036-11-11 03:00:00']);
    Appointment::factory()->pendingApproval()->for($other, 'session')->create(['patient_id' => $registered->patient_id, 'rescheduled_from_appointment_id' => $registered->id]);
    expect(($this->detail)($registered)['actions'])->toMatchArray(['reorder' => true, 'reschedule' => false]);
});

it('D-266: dokter murni tidak mendapat actions.reschedule', function () {
    $registered = Appointment::factory()->registered()->for($this->session, 'session')->create();
    expect(($this->detail)($registered, $this->doctorUser)['actions'])->toMatchArray(['reorder' => true, 'reschedule' => false])
        ->and(($this->detail)($this->pending, $this->doctorUser)['actions'])->toMatchArray(['approve' => true, 'reject' => true]);
});

it('D-323: reschedule_from berisi ringkasan jadwal lama tanpa id, identitas, atau catatan', function () {
    $origin = ($this->origin)(AppointmentStatus::Registered);
    $from = ($this->detail)($this->pending)['reschedule_from'];
    expect($from)->toBe([
        'reference_number' => $origin->reference_number, 'status' => 'registered', 'status_label' => 'Terdaftar',
        'doctor_name' => 'drg. Rina', 'branch_name' => 'Cabang Utama', 'branch_timezone' => 'Asia/Jakarta',
        'starts_at' => '2036-11-12T03:00:00.000000Z', 'ends_at' => '2036-11-12T04:00:00.000000Z',
        'note' => 'Jadwal lama dibatalkan bila permintaan ini disetujui.',
    ]);
    expect(json_encode($from))->not->toContain('Alasan asal rahasia');
});

it('D-323: note reschedule_from mengikuti aturan ApproveAppointment::originalToReplace', function (AppointmentStatus $status, ?string $note) {
    $origin = ($this->origin)($status);
    expect(($this->detail)($this->pending)['reschedule_from'])->toMatchArray(['status' => $status->value, 'note' => $note === null ? null : str_replace(':ref', $origin->reference_number, $note)]);
})->with([
    'late' => [AppointmentStatus::Late, 'Jadwal lama dibatalkan bila permintaan ini disetujui.'],
    'cancelled' => [AppointmentStatus::Cancelled, 'Pendaftaran asal sudah Dibatalkan.'],
    'no_show' => [AppointmentStatus::NoShow, 'Pasien tidak hadir di pendaftaran asal.'],
    'waiting' => [AppointmentStatus::Waiting, 'Pendaftaran tidak dapat disetujui karena jadwal lama :ref sudah berjalan.'],
    'in_service' => [AppointmentStatus::InService, 'Pendaftaran tidak dapat disetujui karena jadwal lama :ref sudah berjalan.'],
    'completed' => [AppointmentStatus::Completed, 'Pendaftaran tidak dapat disetujui karena jadwal lama :ref sudah berjalan.'],
    'rejected' => [AppointmentStatus::Rejected, null],
]);

it('D-323 [VERIFIKASI]: jadwal lama di luar scope pengguna tetap dikirim sebagai ringkasan', function () {
    $foreign = DoctorBranch::factory()->create();
    $foreign->doctor->update(['display_name' => 'drg. Lain']);
    $foreign->branch->update(['name' => 'Cabang Lain', 'timezone' => 'Asia/Makassar']);
    $foreignSession = AppointmentSession::factory()->create(['doctor_id' => $foreign->doctor_id, 'branch_id' => $foreign->branch_id,
        'starts_at' => '2036-11-13 03:00:00', 'ends_at' => '2036-11-13 04:00:00']);
    $origin = ($this->origin)(AppointmentStatus::Registered, $foreignSession);
    $this->actingAs($this->assistant)->getJson("/staff/calendar/appointments/{$origin->id}")->assertNotFound();
    expect(($this->detail)($this->pending)['reschedule_from'])->toMatchArray([
        'reference_number' => $origin->reference_number, 'doctor_name' => 'drg. Lain', 'branch_name' => 'Cabang Lain', 'branch_timezone' => 'Asia/Makassar',
        'starts_at' => '2036-11-13T03:00:00.000000Z',
    ]);
});

it('D-323: reschedule_from null untuk pendaftaran yang bukan permintaan ubah jadwal menunggu', function () {
    $origin = Appointment::factory()->registered()->for($this->session, 'session')->create(['status' => AppointmentStatus::Cancelled]);
    $approved = Appointment::factory()->registered()->for($this->session, 'session')->create(['queue_number' => 2, 'sort_order' => 2, 'rescheduled_from_appointment_id' => $origin->id]);
    expect(($this->detail)($approved)['reschedule_from'])->toBeNull()->and(($this->detail)($this->pending)['reschedule_from'])->toBeNull();
});

it('R2a T13 (b): can_approve tidak memeriksa jadwal lama; persetujuan tetap 422 bila jadwal lama sudah berjalan', function () {
    $origin = ($this->origin)(AppointmentStatus::Waiting);
    expect(($this->detail)($this->pending)['actions']['approve'])->toBeTrue();
    $this->actingAs($this->assistant)->postJson(route('staff.appointments.approve', $this->pending), ['whatsapp_send' => false])
        ->assertUnprocessable()->assertJsonValidationErrors(['status' => "Pendaftaran tidak dapat disetujui karena jadwal lama {$origin->reference_number} sudah berjalan."]);
    expect($this->pending->refresh()->status)->toBe(AppointmentStatus::PendingApproval);
});

it('NFR-08: query detail pending dengan jadwal lama konstan', function () {
    ($this->origin)(AppointmentStatus::Registered);
    $measure = function (): int {
        ($this->detail)($this->pending);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson("/staff/calendar/appointments/{$this->pending->id}")->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };
    $small = $measure();
    Appointment::factory()->count(5)->pendingApproval()->for($this->session, 'session')->create();
    expect($measure())->toBe($small)->and($small)->toBeLessThanOrEqual(40);
});
