<?php

use App\Actions\Appointments\ApproveAppointment;
use App\Actions\Appointments\RescheduleAppointment;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\FamilyRelationship;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Notifications\AppointmentApproved;
use App\Notifications\AppointmentRejected;
use App\Notifications\AppointmentRescheduled;
use App\Support\WhatsappSendChoice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 00:00:00', 'UTC'));
    $this->owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->patient = Patient::factory()->create(['account_user_id' => $this->owner->id, 'name' => 'Anak Nadia', 'relationship_to_account' => FamilyRelationship::Child]);
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    // D-266: ubah jadwal oleh staf dijalankan asisten (dokter hanya menyetujui/menolak).
    $this->registrar = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $this->oldSession = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'capacity' => 3, 'queue_version' => 4,
        'starts_at' => '2036-11-10 03:00:00', 'ends_at' => '2036-11-10 04:00:00',
    ]);
    $this->target = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'capacity' => 2, 'queue_version' => 9,
        'starts_at' => '2036-11-11 03:00:00', 'ends_at' => '2036-11-11 04:00:00',
    ]);
    $this->old = Appointment::factory()->registered()->create([
        'patient_id' => $this->patient->id, 'appointment_session_id' => $this->oldSession->id,
        'source' => AppointmentSource::Online, 'created_by_user_id' => $this->owner->id, 'queue_number' => 3, 'sort_order' => 3,
    ]);
});

function requestPatientReschedule(object $test, array $payload = []): TestResponse
{
    return $test->actingAs($test->owner)->postJson(route('patient.appointments.reschedule', $test->old), $payload + ['appointment_session_id' => $test->target->id]);
}

/** Kolom JSON MySQL mengurutkan ulang kunci; harapan dibandingkan setelah sort kunci rekursif. */
function auditProperties(Activity $audit): array
{
    $sort = function (array $value) use (&$sort): array {
        ksort($value);

        return array_map(fn ($item) => is_array($item) ? $sort($item) : $item, $value);
    };

    return $sort($audit->properties->all());
}

function replacementOf(Appointment $old): ?Appointment
{
    return Appointment::query()->where('rescheduled_from_appointment_id', $old->id)->first();
}

it('BOOK-09, domains/04-booking/spec.md §4.7 (dulu Q61), D-131: pasien mengubah jadwal dari Terdaftar membuat booking baru Menunggu Persetujuan dan booking lama tetap', function () {
    Notification::fake();
    $before = $this->old->refresh()->getRawOriginal();
    $this->actingAs($this->owner)->post(route('patient.appointments.reschedule', $this->old), [
        'appointment_session_id' => $this->target->id, 'patient_id' => 999, 'status' => 'registered', 'queue_number' => 50,
    ])->assertRedirect(route('patient.booking.create', [
        'branch_id' => $this->branch->id, 'doctor_id' => $this->doctor->id, 'date' => '2036-11-11', 'reschedule_appointment_id' => $this->old->id,
    ]))->assertSessionHasNoErrors();

    $new = replacementOf($this->old);
    expect($new)->not->toBeNull()
        ->and($new->status)->toBe(AppointmentStatus::PendingApproval)->and($new->source)->toBe(AppointmentSource::Online)
        ->and($new->patient_id)->toBe($this->patient->id)->and($new->appointment_session_id)->toBe($this->target->id)
        ->and($new->created_by_user_id)->toBe($this->owner->id)->and($new->queue_number)->toBeNull()
        ->and($new->reference_number)->toStartWith('BK-')
        ->and($this->old->refresh()->getRawOriginal())->toBe($before)
        ->and($this->target->refresh()->queue_version)->toBe(10)->and($this->oldSession->refresh()->queue_version)->toBe(4);
    $event = AppointmentEvent::query()->sole();
    expect($event->appointment_id)->toBe($new->id)->and($event->from_status)->toBeNull()
        ->and($event->to_status)->toBe(AppointmentStatus::PendingApproval)->and($event->actor_user_id)->toBe($this->owner->id);
    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('appointments')->and($audit->description)->toBe('reschedule_appointment')
        ->and($audit->causer->is($this->owner))->toBeTrue()->and($audit->subject->is($new))->toBeTrue()
        ->and(auditProperties($audit))->toBe([
            'after' => ['appointment_id' => $new->id, 'appointment_session_id' => $this->target->id, 'status' => 'pending_approval'],
            'before' => ['appointment_id' => $this->old->id, 'appointment_session_id' => $this->oldSession->id, 'status' => 'registered'],
            'method' => 'self_request', 'source' => 'online',
        ]);
    $this->get(route('patient.booking.create'))->assertInertia(fn (Assert $page) => $page
        ->hasFlash('booking.appointment.id', $new->id)->hasFlash('booking.appointment.status', 'pending_approval')
        ->missingFlash('toast'));
    Notification::assertNothingSent();
});

it('DL-31, D-131: pasien hanya dapat mengubah jadwal pendaftaran Terdaftar', function (string $status) {
    $this->old->update(['status' => $status]);
    $before = $this->old->refresh()->getRawOriginal();
    requestPatientReschedule($this)->assertUnprocessable()
        ->assertJsonValidationErrors(['status' => 'Hanya pendaftaran berstatus Terdaftar yang dapat diubah jadwalnya.']);
    expect($this->old->refresh()->getRawOriginal())->toBe($before)->and($this->target->refresh()->queue_version)->toBe(9);
    $this->assertDatabaseCount('appointments', 1);
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['pending_approval', 'waiting', 'late', 'no_show', 'cancelled', 'rejected', 'completed', 'in_service']);

dataset('batas ubah jadwal mandiri', [
    'sebelum cutoff' => ['01:59:59', true],
    'tepat 60 menit' => ['02:00:00', true],
    'lewat satu detik' => ['02:00:01', false],
    'sesi lama berjalan' => ['03:30:00', false],
]);

it('OQ-05, DL-45, D-131: aturan sementara cutoff 60 menit sebelum sesi lama dimulai', function (string $time, bool $allowed) {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 '.$time, 'UTC'));
    $response = requestPatientReschedule($this);
    if ($allowed) {
        $response->assertRedirect()->assertSessionHasNoErrors();
        expect(replacementOf($this->old))->not->toBeNull();
    } else {
        $response->assertUnprocessable()->assertJsonValidationErrors([
            'status' => 'Ubah jadwal mandiri paling lambat 60 menit sebelum sesi dimulai. Silakan hubungi klinik.',
        ]);
        $this->assertDatabaseCount('appointments', 1);
    }
})->with('batas ubah jadwal mandiri');

it('DL-45, D-131: cutoff ubah jadwal membaca config pembatalan mandiri', function () {
    config(['clinic.self_cancellation_cutoff_minutes' => 30]);
    $this->travelTo(CarbonImmutable::parse('2036-11-10 02:30:01', 'UTC'));
    requestPatientReschedule($this)->assertUnprocessable()->assertJsonValidationErrors([
        'status' => 'Ubah jadwal mandiri paling lambat 30 menit sebelum sesi dimulai. Silakan hubungi klinik.',
    ]);
    $this->travelTo(CarbonImmutable::parse('2036-11-10 02:30:00', 'UTC'));
    requestPatientReschedule($this)->assertRedirect()->assertSessionHasNoErrors();
});

it('D-131: permintaan ubah jadwal ganda ditolak selama pengganti masih menunggu', function () {
    requestPatientReschedule($this)->assertRedirect();
    $other = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'starts_at' => '2036-11-12 03:00:00', 'ends_at' => '2036-11-12 04:00:00']);
    $message = ['status' => 'Permintaan ubah jadwal untuk pendaftaran ini masih menunggu persetujuan.'];
    requestPatientReschedule($this, ['appointment_session_id' => $other->id])->assertUnprocessable()->assertJsonValidationErrors($message);
    $this->actingAs($this->registrar)->postJson(route('staff.appointments.reschedule', $this->old), ['whatsapp_send' => false, 'appointment_session_id' => $other->id, 'reason' => 'Alasan uji'])
        ->assertUnprocessable()->assertJsonValidationErrors($message);
    $this->assertDatabaseCount('appointments', 2);
    expect($this->old->refresh()->status)->toBe(AppointmentStatus::Registered);
});

it('D-131: setelah pengganti ditolak pasien boleh meminta ubah jadwal lagi', function () {
    requestPatientReschedule($this)->assertRedirect();
    replacementOf($this->old)->update(['status' => AppointmentStatus::Rejected]);
    $other = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'starts_at' => '2036-11-12 03:00:00', 'ends_at' => '2036-11-12 04:00:00']);
    requestPatientReschedule($this, ['appointment_session_id' => $other->id])->assertRedirect()->assertSessionHasNoErrors();
    $this->assertDatabaseCount('appointments', 3);
});

it('D-116/131: sesi target sama dengan sesi lama ditolak sebagai duplikat', function () {
    requestPatientReschedule($this, ['appointment_session_id' => $this->oldSession->id])->assertUnprocessable()
        ->assertJsonValidationErrors(['patient_id' => 'Anak Nadia sudah terdaftar di sesi ini (Terdaftar)']);
    $this->assertDatabaseCount('appointments', 1);
});

it('D-116/131: aturan sesi target sama dengan pendaftaran online', function (array $attributes, string $message) {
    $this->target->update($attributes);
    requestPatientReschedule($this)->assertUnprocessable()->assertJsonValidationErrors(['appointment_session_id' => $message]);
    $this->assertDatabaseCount('appointments', 1);
})->with([
    'sesi ditutup' => [['state' => 'closed'], 'Sesi ini sudah ditutup'],
    'sesi dibatalkan' => [['state' => 'cancelled'], 'Sesi ini sudah ditutup'],
    'kuota penuh' => [['capacity' => 0], 'Kuota sesi ini sudah penuh. Silakan pilih sesi lain.'],
]);

it('PK-27, D-131: petugas tidak bisa memindahkan pendaftaran ke sesi Dibatalkan', function () {
    $this->target->update(['state' => 'cancelled']);
    $this->actingAs($this->registrar)->postJson(route('staff.appointments.reschedule', $this->old), ['whatsapp_send' => false, 'appointment_session_id' => $this->target->id, 'reason' => 'Alasan uji'])
        ->assertUnprocessable()->assertJsonValidationErrors(['appointment_session_id' => 'Sesi ini sudah ditutup']);
    expect($this->old->refresh()->status)->toBe(AppointmentStatus::Registered);
    $this->assertDatabaseCount('appointments', 1);
});

it('D-131: body pasien wajib ID sesi yang ada', function (array $payload, string $message) {
    $this->actingAs($this->owner)->postJson(route('patient.appointments.reschedule', $this->old), $payload)
        ->assertUnprocessable()->assertJsonValidationErrors(['appointment_session_id' => $message]);
})->with([
    'kosong' => [[], 'Sesi wajib diisi.'],
    'hilang' => [['appointment_session_id' => 99999999], 'Sesi yang dipilih tidak valid.'],
]);

it('TC-20: target hampir penuh — slot terakhir dipakai sekali dan booking lama pemohon berikutnya tidak hilang', function () {
    Appointment::factory()->create(['appointment_session_id' => $this->target->id]);
    requestPatientReschedule($this)->assertRedirect()->assertSessionHasNoErrors();

    $otherOwner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $otherPatient = Patient::query()->where('account_user_id', $otherOwner->id)->sole();
    $otherOld = Appointment::factory()->registered()->create(['patient_id' => $otherPatient->id, 'appointment_session_id' => $this->oldSession->id, 'queue_number' => 4, 'sort_order' => 4]);
    $before = $otherOld->refresh()->getRawOriginal();
    $this->actingAs($otherOwner)->postJson(route('patient.appointments.reschedule', $otherOld), ['appointment_session_id' => $this->target->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['appointment_session_id' => 'Kuota sesi ini sudah penuh. Silakan pilih sesi lain.']);
    expect($otherOld->refresh()->getRawOriginal())->toBe($before)->and(replacementOf($otherOld))->toBeNull()
        ->and($this->target->appointments()->consumingCapacity()->count())->toBe(2);

    $staffOld = Appointment::factory()->registered()->create(['appointment_session_id' => $this->oldSession->id, 'queue_number' => 5, 'sort_order' => 5]);
    $staffBefore = $staffOld->refresh()->getRawOriginal();
    $this->actingAs($this->registrar)->postJson(route('staff.appointments.reschedule', $staffOld), ['whatsapp_send' => false, 'appointment_session_id' => $this->target->id, 'reason' => 'Alasan uji'])
        ->assertUnprocessable()->assertJsonValidationErrors(['appointment_session_id' => 'Kuota sesi ini sudah penuh. Silakan pilih sesi lain.'])
        ->assertJsonStructure(['alternativeSessions']);
    expect($staffOld->refresh()->getRawOriginal())->toBe($staffBefore)->and(replacementOf($staffOld))->toBeNull()
        ->and($this->oldSession->refresh()->queue_version)->toBe(4);
});

it('domains/04-booking/spec.md §4.7 (dulu Q61), D-131: pengganti ditolak membuat booking lama tidak berubah', function () {
    Notification::fake();
    requestPatientReschedule($this)->assertRedirect();
    $before = $this->old->refresh()->getRawOriginal();
    $this->actingAs($this->staff)->post(route('staff.appointments.reject', replacementOf($this->old)), ['whatsapp_send' => false, 'rejection_reason' => 'Dokter cuti'])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect(replacementOf($this->old)->status)->toBe(AppointmentStatus::Rejected)
        ->and($this->old->refresh()->getRawOriginal())->toBe($before)->and($this->oldSession->refresh()->queue_version)->toBe(4);
    Notification::assertSentTo($this->owner, AppointmentRejected::class);
    Notification::assertNotSentTo($this->owner, AppointmentRescheduled::class);
});

it('domains/04-booking/spec.md §4.7 (dulu Q61) dan domains/04-booking/backend.md §3, D-131: pengganti disetujui membatalkan booking lama dengan alasan Dipindahkan ke BK-…', function (string $oldStatus) {
    Notification::fake();
    requestPatientReschedule($this)->assertRedirect();
    // Booking lama dapat menjadi Terlambat setelah permintaan dikirim.
    $this->old->update(['status' => $oldStatus]);
    $new = replacementOf($this->old);
    $this->travel(5)->minutes();
    Activity::query()->delete();
    AppointmentEvent::query()->delete();

    $this->actingAs($this->staff)->from(route('staff.dashboard'))->post(route('staff.appointments.approve', $new), ['whatsapp_send' => false])
        ->assertRedirect(route('staff.dashboard'))->assertSessionHasNoErrors();

    $new->refresh();
    $old = $this->old->refresh();
    expect($new->status)->toBe(AppointmentStatus::Registered)->and($new->queue_number)->toBe(1)
        ->and($old->status)->toBe(AppointmentStatus::Cancelled)->and($old->cancelled_at->equalTo(now('UTC')))->toBeTrue()
        ->and($old->cancelled_by_user_id)->toBe($this->staff->id)
        ->and($old->cancellation_reason)->toBe('Dipindahkan ke '.$new->reference_number)
        ->and($old->queue_number)->toBe(3)->and($old->sort_order)->toBe(3)
        ->and($this->oldSession->refresh()->queue_version)->toBe(5)->and($this->target->refresh()->queue_version)->toBe(11)
        ->and($this->oldSession->appointments()->consumingCapacity()->count())->toBe(0);
    $oldEvent = AppointmentEvent::query()->where('appointment_id', $old->id)->sole();
    expect($oldEvent->from_status->value)->toBe($oldStatus)->and($oldEvent->to_status)->toBe(AppointmentStatus::Cancelled)
        ->and($oldEvent->actor_user_id)->toBe($this->staff->id)->and($oldEvent->reason)->toBe('Dipindahkan ke '.$new->reference_number);
    expect(AppointmentEvent::query()->where('appointment_id', $new->id)->sole()->to_status)->toBe(AppointmentStatus::Registered);
    $audit = Activity::query()->sole();
    expect($audit->description)->toBe('reschedule_appointment')->and($audit->causer->is($this->staff))->toBeTrue()
        ->and($audit->subject->is($new))->toBeTrue()
        ->and(auditProperties($audit))->toBe([
            'after' => ['appointment_id' => $new->id, 'appointment_session_id' => $this->target->id, 'status' => 'registered'],
            'before' => ['appointment_id' => $old->id, 'appointment_session_id' => $this->oldSession->id, 'status' => $oldStatus],
            'method' => 'approval', 'source' => 'online',
        ]);
    Notification::assertSentTo($this->owner, AppointmentRescheduled::class, function (AppointmentRescheduled $notification) use ($new, $old) {
        return $notification->toArray($this->owner) === [
            'appointment_id' => $new->id, 'appointment_session_id' => $this->target->id, 'patient_id' => $this->patient->id,
            'patient_name' => 'Anak Nadia', 'reference_number' => $new->reference_number,
            'previous_appointment_id' => $old->id, 'previous_reference_number' => $old->reference_number, 'queue_number' => 1,
            'message' => 'Jadwal pendaftaran '.$old->reference_number.' untuk Anak Nadia dipindahkan ke '.$new->reference_number.'. Nomor antrean 1.',
        ];
    });
    Notification::assertNotSentTo($this->owner, AppointmentApproved::class);
    Notification::assertCount(1);
    $this->get(route('staff.dashboard'))->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Pendaftaran Anak Nadia disetujui. Nomor antrean 1.',
    ]));
})->with(['registered', 'late']);

it('D-131: booking lama yang sudah tidak memakai kuota tidak diubah dan pengganti disetujui biasa', function (string $oldStatus) {
    Notification::fake();
    requestPatientReschedule($this)->assertRedirect();
    $this->old->update(['status' => $oldStatus]);
    $before = $this->old->refresh()->getRawOriginal();
    Activity::query()->delete();
    $this->actingAs($this->staff)->post(route('staff.appointments.approve', replacementOf($this->old)), ['whatsapp_send' => false])->assertRedirect()->assertSessionHasNoErrors();
    expect(replacementOf($this->old)->status)->toBe(AppointmentStatus::Registered)
        ->and($this->old->refresh()->getRawOriginal())->toBe($before)->and($this->oldSession->refresh()->queue_version)->toBe(4);
    $this->assertDatabaseCount('activity_log', 0);
    Notification::assertSentTo($this->owner, AppointmentApproved::class);
    Notification::assertNotSentTo($this->owner, AppointmentRescheduled::class);
})->with(['cancelled', 'rejected', 'no_show']);

it('D-131: pengganti tidak dapat disetujui bila jadwal lama sudah berjalan', function (string $oldStatus) {
    Notification::fake();
    requestPatientReschedule($this)->assertRedirect();
    $new = replacementOf($this->old);
    $this->old->update(['status' => $oldStatus]);
    $oldBefore = $this->old->refresh()->getRawOriginal();
    $newBefore = $new->refresh()->getRawOriginal();
    $this->actingAs($this->staff)->postJson(route('staff.appointments.approve', $new), ['whatsapp_send' => false])->assertUnprocessable()
        ->assertJsonValidationErrors(['status' => 'Pendaftaran tidak dapat disetujui karena jadwal lama '.$this->old->reference_number.' sudah berjalan.']);
    expect($this->old->refresh()->getRawOriginal())->toBe($oldBefore)->and($new->refresh()->getRawOriginal())->toBe($newBefore)
        ->and($this->target->refresh()->queue_version)->toBe(10)->and($this->oldSession->refresh()->queue_version)->toBe(4);
    Notification::assertNothingSent();
})->with(['waiting', 'in_service', 'completed']);

it('BOOK-10, D-131: petugas memindahkan jadwal langsung Terdaftar dan membatalkan booking lama dalam satu transaksi', function (string $oldStatus) {
    Notification::fake();
    $this->old->update(['status' => $oldStatus]);
    Appointment::factory()->registered()->create(['appointment_session_id' => $this->target->id, 'queue_number' => 6, 'status' => AppointmentStatus::Cancelled]);
    $response = $this->actingAs($this->registrar)->post(route('staff.appointments.reschedule', $this->old), ['whatsapp_send' => false,
        'appointment_session_id' => $this->target->id, 'reason' => 'Alasan uji', 'cancellation_reason' => 'Sisipan', 'status' => 'completed',
    ]);
    $new = replacementOf($this->old);
    $response->assertRedirect(route('staff.walk-in.create', [
        'branch_id' => $this->branch->id, 'doctor_id' => $this->doctor->id, 'date' => '2036-11-11',
        'patient_id' => $this->patient->id, 'reschedule_appointment_id' => $this->old->id,
    ]))->assertSessionHasNoErrors();
    $old = $this->old->refresh();
    expect($new->status)->toBe(AppointmentStatus::Registered)->and($new->source)->toBe(AppointmentSource::Offline)
        ->and($new->queue_number)->toBe(7)->and($new->sort_order)->toBe(7)
        ->and($new->approved_by_user_id)->toBe($this->registrar->id)->and($new->created_by_user_id)->toBe($this->registrar->id)
        ->and($old->status)->toBe(AppointmentStatus::Cancelled)->and($old->cancelled_by_user_id)->toBe($this->registrar->id)
        ->and($old->cancellation_reason)->toBe('Dipindahkan ke '.$new->reference_number)
        ->and($this->oldSession->refresh()->queue_version)->toBe(5)->and($this->target->refresh()->queue_version)->toBe(10);
    $this->assertDatabaseCount('appointment_events', 2);
    $audit = Activity::query()->sole();
    expect(auditProperties($audit))->toBe([
        'after' => ['appointment_id' => $new->id, 'appointment_session_id' => $this->target->id, 'status' => 'registered'],
        'before' => ['appointment_id' => $old->id, 'appointment_session_id' => $this->oldSession->id, 'status' => $oldStatus],
        'method' => 'staff_override', 'reason' => 'Alasan uji', 'source' => 'offline',
    ])->and($audit->causer->is($this->registrar))->toBeTrue()->and($audit->subject->is($new))->toBeTrue();
    Notification::assertSentTo($this->owner, AppointmentRescheduled::class, fn (AppointmentRescheduled $n) => $n->toArray($this->owner)['queue_number'] === 7
        && $n->toArray($this->owner)['previous_reference_number'] === $old->reference_number);
    Notification::assertCount(1);
    $this->get(route('staff.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->hasFlash('walkInBooking.appointment.id', $new->id)->hasFlash('walkInBooking.queue.0.is_new', false)
        ->missingFlash('toast'));
})->with(['registered', 'late']);

it('D-128/131: petugas menerima JSON 201 berisi ringkasan walk-in', function () {
    $this->actingAs($this->registrar)->postJson(route('staff.appointments.reschedule', $this->old), ['whatsapp_send' => false, 'appointment_session_id' => $this->target->id, 'reason' => 'Alasan uji'])
        ->assertCreated()->assertJsonPath('booking.appointment.id', replacementOf($this->old)->id)
        ->assertJsonPath('booking.appointment.status', 'registered')->assertJsonPath('booking.temporary_account_message', null);
});

it('D-131: petugas tidak memindahkan status selain Terdaftar atau Terlambat', function (string $status) {
    $this->old->update(['status' => $status]);
    $before = $this->old->refresh()->getRawOriginal();
    $this->actingAs($this->registrar)->postJson(route('staff.appointments.reschedule', $this->old), ['whatsapp_send' => false, 'appointment_session_id' => $this->target->id, 'reason' => 'Alasan uji'])
        ->assertUnprocessable()->assertJsonValidationErrors(['status' => 'Pendaftaran ini tidak dapat dipindahkan karena pasien sudah check-in atau pendaftaran sudah selesai.']);
    expect($this->old->refresh()->getRawOriginal())->toBe($before)->and($this->target->refresh()->queue_version)->toBe(9);
    $this->assertDatabaseCount('appointments', 1);
})->with(['pending_approval', 'waiting', 'in_service', 'completed', 'no_show', 'cancelled', 'rejected']);

it('D-131: petugas tanpa batas waktu dan state sesi lama', function (string $state) {
    $this->oldSession->update(['state' => $state]);
    $this->travelTo(CarbonImmutable::parse('2036-11-10 03:30:00', 'UTC'));
    $this->actingAs($this->registrar)->postJson(route('staff.appointments.reschedule', $this->old), ['whatsapp_send' => false, 'appointment_session_id' => $this->target->id, 'reason' => 'Alasan uji'])->assertCreated();
    expect($this->old->refresh()->status)->toBe(AppointmentStatus::Cancelled);
})->with(['open', 'closed', 'cancelled']);

it('D-131: kegagalan event atau audit membatalkan pemindahan petugas seluruhnya', function (string $failing) {
    Notification::fake();
    $before = $this->old->refresh()->getRawOriginal();
    $model = $failing === 'event' ? AppointmentEvent::class : Activity::class;
    Event::listen('eloquent.creating: '.$model, fn () => throw new RuntimeException('Gagal'));
    expect(fn () => app(RescheduleAppointment::class)->handle($this->old, $this->registrar, $this->target, true, whatsapp: new WhatsappSendChoice(false, null)))->toThrow(RuntimeException::class, 'Gagal');
    expect($this->old->refresh()->getRawOriginal())->toBe($before)->and($this->oldSession->refresh()->queue_version)->toBe(4)
        ->and($this->target->refresh()->queue_version)->toBe(9);
    $this->assertDatabaseCount('appointments', 1);
    $this->assertDatabaseCount('appointment_events', 0);
    Notification::assertNothingSent();
})->with(['event', 'audit']);

it('D-131: kegagalan pembatalan booking lama saat persetujuan membatalkan persetujuan seluruhnya', function () {
    Notification::fake();
    requestPatientReschedule($this)->assertRedirect();
    $new = replacementOf($this->old);
    $newBefore = $new->refresh()->getRawOriginal();
    $oldBefore = $this->old->refresh()->getRawOriginal();
    Event::listen('eloquent.creating: '.Activity::class, fn () => throw new RuntimeException('Gagal'));
    expect(fn () => app(ApproveAppointment::class)->handle($new, $this->staff, new WhatsappSendChoice(false, null)))->toThrow(RuntimeException::class, 'Gagal');
    expect($new->refresh()->getRawOriginal())->toBe($newBefore)->and($this->old->refresh()->getRawOriginal())->toBe($oldBefore)
        ->and($this->target->refresh()->queue_version)->toBe(10)->and($this->oldSession->refresh()->queue_version)->toBe(4);
    Notification::assertNothingSent();
});

it('domains/04-booking/data.md §3, D-131, D-691: kunci kedua sesi urut id dalam satu SELECT, didahului hanya bacaan id dokter dan cabang serta kunci bersama keduanya', function (bool $targetFirst, string $operation) {
    if ($targetFirst) {
        // Sesi lama dibuat ulang agar id-nya lebih besar dari sesi target.
        $this->oldSession = AppointmentSession::factory()->create([
            'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
            'starts_at' => '2036-11-10 05:00:00', 'ends_at' => '2036-11-10 06:00:00',
        ]);
        $this->old->update(['appointment_session_id' => $this->oldSession->id]);
    }
    $new = null;
    if ($operation === 'approve') {
        requestPatientReschedule($this)->assertRedirect();
        $new = replacementOf($this->old);
    }
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        if (str_starts_with(strtolower($query->sql), 'select')) {
            $queries[] = ['sql' => strtolower($query->sql), 'bindings' => $query->bindings];
        }
    });
    match ($operation) {
        'patient' => app(RescheduleAppointment::class)->handle($this->old, $this->owner, $this->target, false),
        'staff' => app(RescheduleAppointment::class)->handle($this->old, $this->registrar, $this->target, true, whatsapp: new WhatsappSendChoice(false, null)),
        'approve' => app(ApproveAppointment::class)->handle($new, $this->staff, new WhatsappSendChoice(false, null)),
    };
    // D-691: sebelum kunci sesi hanya ada bacaan id (di luar transaksi) lalu kunci bersama dokter dan cabang, urutan itu.
    $sessionLock = collect($queries)->search(fn (array $query): bool => str_starts_with($query['sql'], 'select * from `appointment_sessions`'));
    $beforeLock = array_column(array_slice($queries, 0, $sessionLock), 'sql');
    [$doctorLock, $branchLock] = array_slice($beforeLock, -2);
    expect($doctorLock)->toContain('from `doctors`')->toContain('lock in share mode')
        ->and($branchLock)->toContain('from `branches`')->toContain('lock in share mode')
        ->and(array_slice($beforeLock, 0, -2))->each->toMatch('/^select `(doctor_id`, `branch_id` from `appointment_sessions`|appointment_session_id` from `appointments`)/');
    expect($targetFirst ? $this->target->id < $this->oldSession->id : $this->oldSession->id < $this->target->id)->toBeTrue()
        ->and($queries[$sessionLock]['sql'])->toStartWith('select * from `appointment_sessions`')->toContain('order by `id` asc')->toEndWith('for update');
    $sql = Str::replaceArray('?', $queries[$sessionLock]['bindings'], $queries[$sessionLock]['sql']);
    expect($sql)->toMatch('/\b'.$this->target->id.'\b/')->toMatch('/\b'.($operation === 'approve' ? $this->old->id : $this->oldSession->id).'\b/');
})->with([false, true])->with(['patient', 'staff', 'approve']);

it('ACCESS, D-131: pasien tanpa role atau izin 403 dan booking asing atau offline 404', function () {
    $foreignOwner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->actingAs($foreignOwner)->postJson(route('patient.appointments.reschedule', $this->old), ['appointment_session_id' => $this->target->id])->assertNotFound();
    $offline = Appointment::factory()->registered()->for(Patient::factory()->state(['account_user_id' => null]))->create();
    $this->actingAs($this->owner)->postJson(route('patient.appointments.reschedule', $offline), ['appointment_session_id' => $this->target->id])->assertNotFound();
    $this->actingAs($this->staff)->postJson(route('patient.appointments.reschedule', $this->old), ['appointment_session_id' => $this->target->id])->assertForbidden();
    Role::findByName('patient')->revokePermissionTo('appointments.book-own');
    $this->actingAs($this->owner)->postJson(route('patient.appointments.reschedule', $this->old), ['appointment_session_id' => $this->target->id])->assertForbidden();
    $this->assertDatabaseCount('appointments', 2);
});

it('ACCESS, D-131: petugas wajib appointments.manage dan scope sesi lama serta sesi target', function () {
    $foreignSession = AppointmentSession::factory()->create();
    $this->actingAs($this->registrar)->postJson(route('staff.appointments.reschedule', $this->old), ['whatsapp_send' => false, 'appointment_session_id' => $foreignSession->id, 'reason' => 'Alasan uji'])->assertNotFound();
    $this->actingAs($this->registrar)->postJson(route('staff.appointments.reschedule', $this->old), ['whatsapp_send' => false, 'appointment_session_id' => 99999999, 'reason' => 'Alasan uji'])->assertNotFound();
    $foreignOld = Appointment::factory()->registered()->create(['appointment_session_id' => $foreignSession->id]);
    $this->actingAs($this->registrar)->postJson(route('staff.appointments.reschedule', $foreignOld), ['whatsapp_send' => false, 'appointment_session_id' => $this->target->id])->assertNotFound();
    $this->actingAs($this->owner)->postJson(route('staff.appointments.reschedule', $this->old), ['whatsapp_send' => false, 'appointment_session_id' => $this->target->id])->assertForbidden();
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $this->actingAs($assistant)->postJson(route('staff.appointments.reschedule', $this->old), ['whatsapp_send' => false, 'appointment_session_id' => $this->target->id, 'reason' => 'Alasan uji'])->assertCreated();
    $this->assertDatabaseCount('appointments', 3);
    expect($foreignOld->refresh()->status)->toBe(AppointmentStatus::Registered);
});

it('D-131: halaman booking pasien mode ubah jadwal mengirim rescheduleAppointment dan filter awal dari booking lama', function () {
    $this->actingAs($this->owner)->get(route('patient.booking.create', ['reschedule_appointment_id' => $this->old->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('patient/booking/create')
            ->where('filters.branch_id', $this->branch->id)->where('filters.doctor_id', $this->doctor->id)->where('filters.date', '2036-11-10')
            ->where('rescheduleAppointment', [
                'id' => $this->old->id, 'reference_number' => $this->old->reference_number,
                'patient_id' => $this->patient->id, 'patient_name' => 'Anak Nadia',
                'doctor_id' => $this->doctor->id, 'doctor_name' => $this->doctor->display_name,
                'branch_id' => $this->branch->id, 'branch_name' => $this->branch->name, 'branch_timezone' => $this->branch->timezone,
                'starts_at' => '2036-11-10T03:00:00.000000Z', 'ends_at' => '2036-11-10T04:00:00.000000Z',
                'status' => 'registered', 'status_label' => 'Terdaftar', 'reschedule_deadline_at' => '2036-11-10T02:00:00.000000Z',
            ]));
    $this->get(route('patient.booking.create'))->assertInertia(fn (Assert $page) => $page->where('rescheduleAppointment', null));
    $this->get(route('patient.booking.create', ['reschedule_appointment_id' => $this->old->id, 'date' => '2036-11-11']))
        ->assertInertia(fn (Assert $page) => $page->where('filters.date', '2036-11-11'));
});

it('TC-36, D-131: mode ubah jadwal pasien menolak booking asing offline hilang atau ID tidak sah', function () {
    // Nama tetap: halaman 404 memuat nama akun pemilik (`auth.user.name`, Faker), yang bisa sama dengan nama acak pasien asing dan membuat asersi di bawah gagal kebetulan.
    $foreign = Appointment::factory()->registered()->for(Patient::factory()->state(['name' => 'Pasien Asing Uji']))->create();
    $offline = Appointment::factory()->registered()->for(Patient::factory()->state(['account_user_id' => null]))->create();
    $this->actingAs($this->owner);
    foreach ([$foreign->id, $offline->id, 99999999] as $id) {
        $this->get(route('patient.booking.create', ['reschedule_appointment_id' => $id]))->assertNotFound()->assertDontSee($foreign->patient->name);
    }
    $this->get(route('patient.booking.create', ['reschedule_appointment_id' => 'abc']))->assertSessionHasErrors('reschedule_appointment_id');
});

it('D-131: halaman walk-in petugas mode ubah jadwal memilih pasien dan mengirim rescheduleAppointment', function () {
    $this->actingAs($this->registrar)->get(route('staff.walk-in.create', ['reschedule_appointment_id' => $this->old->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('staff/walk-in/create')
            ->where('filters.branch_id', $this->branch->id)->where('filters.doctor_id', $this->doctor->id)->where('filters.date', '2036-11-10')
            ->where('selectedPatient.id', $this->patient->id)
            ->where('rescheduleAppointment.id', $this->old->id)->where('rescheduleAppointment.reschedule_deadline_at', null)
            ->where('rescheduleAppointment.status', 'registered'));
    $this->get(route('staff.walk-in.create'))->assertInertia(fn (Assert $page) => $page->where('rescheduleAppointment', null));
    $foreign = Appointment::factory()->registered()->create();
    $this->get(route('staff.walk-in.create', ['reschedule_appointment_id' => $foreign->id]))->assertNotFound();
    $this->get(route('staff.walk-in.create', ['reschedule_appointment_id' => 99999999]))->assertNotFound();
});
