<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * MT-T11.4-02 (OQ-38, D-246 butir 1; D-131, D-138): daftar persetujuan menandai permintaan ubah jadwal yang pendaftaran
 * asalnya sudah Dibatalkan/Tidak Hadir (`original_ended`), tanpa mengubah status permintaan atau kuota.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:00:00', 'UTC'));
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->origin = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'capacity' => 9,
        'starts_at' => '2036-11-10 08:00:00', 'ends_at' => '2036-11-10 09:00:00',
    ]);
    $this->target = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'capacity' => 9,
        'starts_at' => '2036-11-12 08:00:00', 'ends_at' => '2036-11-12 09:00:00',
    ]);
    $this->nextNumber = 1;
    $this->replacementOf = function (AppointmentStatus $originStatus): Appointment {
        $patient = Patient::factory()->create();
        $origin = Appointment::factory()->registered()->create([
            'patient_id' => $patient->id, 'appointment_session_id' => $this->origin->id, 'status' => $originStatus,
            'queue_number' => $this->nextNumber++, 'sort_order' => $this->nextNumber,
        ]);

        return Appointment::factory()->pendingApproval()->create([
            'patient_id' => $patient->id, 'appointment_session_id' => $this->target->id, 'rescheduled_from_appointment_id' => $origin->id,
        ]);
    };
});

dataset('origin statuses', [
    'pending_approval' => [AppointmentStatus::PendingApproval, null],
    'rejected' => [AppointmentStatus::Rejected, null],
    'registered' => [AppointmentStatus::Registered, null],
    'waiting' => [AppointmentStatus::Waiting, null],
    'in_service' => [AppointmentStatus::InService, null],
    'completed' => [AppointmentStatus::Completed, null],
    'late' => [AppointmentStatus::Late, null],
    'no_show' => [AppointmentStatus::NoShow, ['status' => 'no_show', 'label' => 'Tidak Hadir', 'note' => 'Pasien tidak hadir di pendaftaran asal.']],
    'cancelled' => [AppointmentStatus::Cancelled, ['status' => 'cancelled', 'label' => 'Dibatalkan', 'note' => 'Pendaftaran asal sudah Dibatalkan.']],
]);

it('OQ-38, D-246: original_ended hanya untuk permintaan ubah jadwal yang asalnya Dibatalkan/Tidak Hadir; status lain null', function (AppointmentStatus $status, ?array $expected) {
    $replacement = ($this->replacementOf)($status);

    $rows = collect($this->actingAs($this->staff)->get('/staff/approvals')->assertOk()->viewData('page')['props']['approvals']['data']);
    $row = $rows->firstWhere('id', $replacement->id);

    expect($row)->not->toBeNull()->and($row['original_ended'])->toBe($expected);
})->with('origin statuses');

it('OQ-38: pendaftaran biasa (bukan ubah jadwal) tidak membawa penanda', function () {
    $normal = Appointment::factory()->pendingApproval()->create(['appointment_session_id' => $this->target->id]);

    $this->actingAs($this->staff)->get('/staff/approvals')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('approvals.data.0.id', $normal->id)->where('approvals.data.0.original_ended', null));
});

it('OQ-38: tanpa query per baris — jumlah query sama untuk satu baris dan banyak baris', function () {
    ($this->replacementOf)(AppointmentStatus::Cancelled);
    $this->actingAs($this->staff)->get('/staff/approvals')->assertOk(); // pemanasan cache izin/peran
    DB::enableQueryLog();
    $this->actingAs($this->staff)->get('/staff/approvals')->assertOk();
    $single = count(DB::getQueryLog());
    DB::flushQueryLog();

    foreach ([AppointmentStatus::NoShow, AppointmentStatus::Cancelled, AppointmentStatus::Registered, AppointmentStatus::NoShow, AppointmentStatus::Late] as $status) {
        ($this->replacementOf)($status);
    }
    DB::flushQueryLog();
    $this->actingAs($this->staff)->get('/staff/approvals')->assertOk();
    $many = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($many)->toBe($single);
});

it('D-246: membuka daftar tidak mengubah apa pun — status permintaan, asal, dan kuota sesi tujuan tetap', function () {
    $replacement = ($this->replacementOf)(AppointmentStatus::Cancelled);
    $filledBefore = Appointment::query()->where('appointment_session_id', $this->target->id)->consumingCapacity()->count();

    $this->actingAs($this->staff)->get('/staff/approvals')->assertOk();

    expect($replacement->refresh()->status)->toBe(AppointmentStatus::PendingApproval)
        ->and($replacement->rescheduledFromAppointment->status)->toBe(AppointmentStatus::Cancelled)
        ->and(Appointment::query()->where('appointment_session_id', $this->target->id)->consumingCapacity()->count())->toBe($filledBefore)
        ->and($filledBefore)->toBe(1);
});

it('D-246, D-131: Setujui tetap bekerja seperti biasa untuk permintaan dengan asal Dibatalkan/Tidak Hadir (asal dibiarkan, tanpa penolakan otomatis)', function (AppointmentStatus $status) {
    $replacement = ($this->replacementOf)($status);

    $this->actingAs($this->staff)->post(route('staff.appointments.approve', $replacement), ['whatsapp_send' => false])->assertRedirect();

    expect($replacement->refresh()->status)->toBe(AppointmentStatus::Registered)
        ->and($replacement->rescheduledFromAppointment->status)->toBe($status);
})->with([[AppointmentStatus::Cancelled], [AppointmentStatus::NoShow]]);

it('DL-32: penanda hanya {status, label, note}; tanpa id, nomor referensi, atau data pasien asal', function () {
    ($this->replacementOf)(AppointmentStatus::Cancelled);

    $this->actingAs($this->staff)->get('/staff/approvals')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('approvals.data.0.original_ended', fn (Assert $note) => $note->hasAll(['status', 'label', 'note'])));
});
