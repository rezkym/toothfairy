<?php

use App\Actions\Appointments\RejectAppointment;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Support\WhatsappSendChoice;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(now('UTC')->setDate(2036, 11, 10)->startOfDay());
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $doctor = $this->staff->doctor()->sole();
    $branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'capacity' => 1,
    ]);
    $account = User::factory()->create();
    $patient = Patient::factory()->create(['account_user_id' => $account->id, 'name' => 'Dodi']);
    $this->appointment = Appointment::factory()->create(['appointment_session_id' => $this->session->id, 'patient_id' => $patient->id]);
});

it('BOOK-14/15, TC-41: alasan tersimpan dan penolakan mengembalikan kuota tepat satu kali', function () {
    expect($this->session->appointments()->consumingCapacity()->count())->toBe(1);
    $this->actingAs($this->staff)->from(route('dashboard'))->post(route('staff.appointments.reject', $this->appointment), ['whatsapp_send' => false,
        'rejection_reason' => '  Pilih sesi lain  ', 'queue_number' => 100, 'approved_by_user_id' => $this->staff->id,
    ])->assertRedirect(route('dashboard'))->assertSessionHasNoErrors();
    $this->get(route('staff.dashboard'))->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Pendaftaran Dodi ditolak.',
    ]));

    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::Rejected)
        ->and($this->appointment->rejection_reason)->toBe('Pilih sesi lain')
        ->and($this->appointment->approved_by_user_id)->toBeNull()->and($this->appointment->approved_at)->toBeNull()
        ->and($this->appointment->queue_number)->toBeNull()->and($this->appointment->sort_order)->toBeNull()
        ->and($this->session->refresh()->capacity)->toBe(1)->and($this->session->queue_version)->toBe(1)
        ->and($this->session->appointments()->consumingCapacity()->count())->toBe(0);
    $event = AppointmentEvent::query()->sole();
    expect($event->from_status->value)->toBe('pending_approval')->and($event->to_status->value)->toBe('rejected')
        ->and($event->reason)->toBe('Pilih sesi lain')->and($event->actor_user_id)->toBe($this->staff->id);
    $this->postJson(route('staff.appointments.reject', $this->appointment), ['whatsapp_send' => false, 'rejection_reason' => 'Alasan kedua'])
        ->assertUnprocessable()->assertJsonValidationErrors(['status' => 'Status pendaftaran tidak dapat diubah dari "Ditolak" ke "Ditolak".']);
    expect($this->session->refresh()->queue_version)->toBe(1)->and($this->session->appointments()->consumingCapacity()->count())->toBe(0)
        ->and($this->appointment->refresh()->rejection_reason)->toBe('Pilih sesi lain');
    $this->assertDatabaseCount('appointment_events', 1);
    $this->assertDatabaseCount('notifications', 1);
});

it('D-120: alasan penolakan wajib string maksimal 255 karakter dan pesan Indonesia', function (mixed $reason, string $message) {
    $this->actingAs($this->staff)->postJson(route('staff.appointments.reject', $this->appointment), ['whatsapp_send' => false, 'rejection_reason' => $reason])
        ->assertUnprocessable()->assertJsonValidationErrors(['rejection_reason' => $message]);
    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::PendingApproval)
        ->and($this->session->refresh()->queue_version)->toBe(0)
        ->and($this->session->appointments()->consumingCapacity()->count())->toBe(1);
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with([
    [null, 'Alasan penolakan wajib diisi.'], ['', 'Alasan penolakan wajib diisi.'], ['   ', 'Alasan penolakan wajib diisi.'],
    [[], 'Alasan penolakan wajib diisi.'], [123, 'Alasan penolakan harus berupa teks.'],
    [str_repeat('a', 256), 'Alasan penolakan tidak boleh lebih dari 255 karakter.'],
]);

it('D-120: alasan sepanjang 255 karakter diterima', function () {
    $reason = str_repeat('a', 255);
    $this->actingAs($this->staff)->post(route('staff.appointments.reject', $this->appointment), ['whatsapp_send' => false, 'rejection_reason' => $reason])->assertRedirect()->assertSessionHasNoErrors();
    expect($this->appointment->refresh()->rejection_reason)->toBe($reason);
});

it('BOOK-14, D-120: pemanggilan Action langsung juga tidak menerima alasan kosong atau terlalu panjang', function (string $reason) {
    expect(fn () => app(RejectAppointment::class)->handle($this->appointment, $this->staff, $reason, new WhatsappSendChoice(false, null)))->toThrow(ValidationException::class);
    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::PendingApproval)->and($this->session->refresh()->queue_version)->toBe(0);
})->with(['', str_repeat('a', 256)]);

it('D-120: penolakan tidak dibatasi status atau waktu sesi dan tetap melepas satu kuota', function (string $state) {
    $this->session->update(['state' => $state, 'starts_at' => now()->subHour(), 'ends_at' => now()]);
    $this->actingAs($this->staff)->post(route('staff.appointments.reject', $this->appointment), ['whatsapp_send' => false, 'rejection_reason' => 'Sesi berakhir'])->assertRedirect()->assertSessionHasNoErrors();
    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::Rejected)
        ->and($this->session->appointments()->consumingCapacity()->count())->toBe(0);
})->with(['open', 'closed', 'cancelled']);
