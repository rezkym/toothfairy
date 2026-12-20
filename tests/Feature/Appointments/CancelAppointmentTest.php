<?php

use App\Actions\Appointments\CancelAppointment;
use App\Enums\AppointmentStatus;
use App\Enums\FamilyRelationship;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Consent;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Notifications\AppointmentCancelledByStaff;
use App\Support\WhatsappSendChoice;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-11 00:00:00', 'UTC'));
    $this->owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->patient = Patient::factory()->create(['account_user_id' => $this->owner->id, 'name' => 'Anak Nadia', 'relationship_to_account' => FamilyRelationship::Child]);
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'capacity' => 3, 'queue_version' => 7,
        'starts_at' => '2036-11-11 01:00:00', 'ends_at' => '2036-11-11 02:00:00',
    ]);
    $this->appointment = Appointment::factory()->create(['patient_id' => $this->patient->id, 'appointment_session_id' => $this->session->id]);
});

dataset('batas waktu pembatalan mandiri', [
    'pending jauh sebelum sesi' => ['pending_approval', '00:00:00', true, null],
    'pending lewat cutoff' => ['pending_approval', '00:00:01', true, null],
    'pending sesi berjalan' => ['pending_approval', '01:00:00', true, null],
    'pending satu detik sebelum akhir' => ['pending_approval', '01:59:59', true, null],
    'pending tepat akhir' => ['pending_approval', '02:00:00', false, 'Sesi ini sudah selesai. Pendaftaran tidak dapat ditarik.'],
    'pending lewat akhir' => ['pending_approval', '02:00:01', false, 'Sesi ini sudah selesai. Pendaftaran tidak dapat ditarik.'],
    'registered sebelum cutoff' => ['registered', '23:59:59', true, null],
    'registered tepat 60 menit' => ['registered', '00:00:00', true, null],
    'registered lewat satu detik' => ['registered', '00:00:01', false, 'Pembatalan mandiri paling lambat 60 menit sebelum sesi dimulai. Silakan hubungi klinik.'],
    'registered sesi berjalan' => ['registered', '01:00:00', false, 'Pembatalan mandiri paling lambat 60 menit sebelum sesi dimulai. Silakan hubungi klinik.'],
]);

it('BOOK-07, TC-03/19, D-130: batas waktu mandiri inklusif cutoff dan eksklusif akhir sesi', function (string $status, string $time, bool $allowed, ?string $message) {
    $this->appointment->update(['status' => $status]);
    $date = $time === '23:59:59' ? '2036-11-10' : '2036-11-11';
    $this->travelTo(CarbonImmutable::parse($date.' '.$time, 'UTC'));
    $response = $this->actingAs($this->owner)->postJson(route('patient.appointments.cancel', $this->appointment));
    if ($allowed) {
        $response->assertRedirect()->assertSessionHasNoErrors();
        expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::Cancelled)
            ->and($this->session->refresh()->queue_version)->toBe(8);
        $this->assertDatabaseCount('activity_log', 1);
        $this->assertDatabaseCount('appointment_events', 1);
    } else {
        $response->assertUnprocessable()->assertJsonValidationErrors(['appointment_session_id' => $message]);
        expect($this->appointment->refresh()->status->value)->toBe($status)->and($this->session->refresh()->queue_version)->toBe(7);
        $this->assertDatabaseCount('activity_log', 0);
        $this->assertDatabaseCount('appointment_events', 0);
    }
    $this->assertDatabaseCount('notifications', 0);
})->with('batas waktu pembatalan mandiri');

it('BOOK-07, D-130: cutoff membaca config dan mandiri tidak bergantung state sesi', function (string $state) {
    config(['clinic.self_cancellation_cutoff_minutes' => 30]);
    $this->session->update(['state' => $state]);
    $this->appointment->update(['status' => AppointmentStatus::Registered]);
    $this->travel(30)->minutes();
    $this->actingAs($this->owner)->post(route('patient.appointments.cancel', $this->appointment))->assertRedirect()->assertSessionHasNoErrors();
    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::Cancelled);
})->with(['open', 'closed', 'cancelled']);

it('BOOK-08, D-130: batal mencatat aktor alasan event audit dan versi sekali tanpa mengubah nomor', function (bool $byStaff, string $status, string $method) {
    $this->appointment->update(['status' => $status, 'queue_number' => 5, 'sort_order' => 8]);
    $actor = $byStaff ? $this->staff : $this->owner;
    $reason = $byStaff ? 'Dokter berhalangan' : null;
    $routeName = $byStaff ? 'staff.appointments.cancel' : 'patient.appointments.cancel';
    $this->actingAs($actor)->from(route('dashboard'))->post(route($routeName, $this->appointment), [
        'whatsapp_send' => false, 'cancellation_reason' => $reason ?? 'Sisipan diabaikan', 'by_staff' => ! $byStaff,
        'cancelled_by_user_id' => $this->staff->id, 'queue_number' => 90, 'status' => 'completed',
    ])->assertRedirect(route('dashboard'))->assertSessionHasNoErrors();
    $result = $this->appointment->refresh();
    expect($result->status)->toBe(AppointmentStatus::Cancelled)->and($result->cancelled_at->equalTo(now('UTC')))->toBeTrue()
        ->and($result->cancelled_by_user_id)->toBe($actor->id)->and($result->cancellation_reason)->toBe($reason)
        ->and($result->queue_number)->toBe(5)->and($result->sort_order)->toBe(8)
        ->and($this->session->refresh()->capacity)->toBe(3)->and($this->session->queue_version)->toBe(8)
        ->and($this->session->appointments()->consumingCapacity()->count())->toBe(0);
    $event = AppointmentEvent::query()->sole();
    expect($event->from_status->value)->toBe($status)->and($event->to_status)->toBe(AppointmentStatus::Cancelled)
        ->and($event->actor_user_id)->toBe($actor->id)->and($event->reason)->toBe($reason)
        ->and($event->event_type->value)->toBe('status_changed')->and($event->occurred_at->equalTo(now()))->toBeTrue();
    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('appointments')->and($audit->description)->toBe('cancel_appointment')
        ->and($audit->causer->is($actor))->toBeTrue()->and($audit->subject->is($result))->toBeTrue()
        ->and($audit->properties->sortKeys()->all())->toBe([
            'after' => ['status' => 'cancelled'], 'appointment_session_id' => $this->session->id,
            'before' => ['status' => $status], 'cancellation_reason' => $reason,
            'method' => $method, 'source' => 'online',
        ]);
    $this->get(route($byStaff ? 'staff.dashboard' : 'patient.booking.create'))->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => ! $byStaff && $status === 'pending_approval' ? 'Pendaftaran Anak Nadia ditarik.' : 'Pendaftaran Anak Nadia dibatalkan.',
    ]));
    $before = $result->getRawOriginal();
    $this->travel(1)->minutes();
    $this->postJson(route($routeName, $result), ['whatsapp_send' => false, 'cancellation_reason' => 'Alasan lain'])->assertUnprocessable()
        ->assertJsonValidationErrors(['status' => 'Status pendaftaran tidak dapat diubah dari "Dibatalkan" ke "Dibatalkan".']);
    expect($result->refresh()->getRawOriginal())->toBe($before)->and($this->session->refresh()->queue_version)->toBe(8)
        ->and($this->session->appointments()->consumingCapacity()->count())->toBe(0);
    $this->assertDatabaseCount('appointment_events', 1);
    $this->assertDatabaseCount('activity_log', 1);
    $this->assertDatabaseCount('notifications', $byStaff ? 1 : 0);
})->with([[false, 'pending_approval', 'self_withdrawal'], [false, 'registered', 'self_cancellation'], [true, 'registered', 'staff_override']]);

it('BOOK-10, D-130: petugas membatalkan setiap status sah kapan pun dan pada semua state sesi', function (string $status, string $state, string $time) {
    $this->appointment->update(['status' => $status]);
    $this->session->update(['state' => $state]);
    $this->travelTo(CarbonImmutable::parse('2036-11-11 '.$time, 'UTC'));
    $this->actingAs($this->staff)->post(route('staff.appointments.cancel', $this->appointment), ['whatsapp_send' => false, 'cancellation_reason' => 'Dokter berhalangan'])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::Cancelled);
})->with(['pending_approval', 'registered', 'waiting', 'late'])->with(['open', 'closed', 'cancelled'])->with(['00:00:01', '03:00:00']);

it('D-48/130: status tanpa transisi cancelled ditolak dengan pesan enum', function (string $routeName, string $status) {
    $this->appointment->update(['status' => $status]);
    $actor = $routeName === 'patient.appointments.cancel' ? $this->owner : $this->staff;
    $before = $this->appointment->refresh()->getRawOriginal();
    $this->actingAs($actor)->postJson(route($routeName, $this->appointment), ['whatsapp_send' => false, 'cancellation_reason' => 'Alasan'])
        ->assertUnprocessable()->assertJsonValidationErrors(['status' => 'Status pendaftaran tidak dapat diubah dari "'.AppointmentStatus::from($status)->label().'" ke "Dibatalkan".']);
    expect($this->appointment->refresh()->getRawOriginal())->toBe($before)->and($this->session->refresh()->queue_version)->toBe(7);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with(['patient.appointments.cancel', 'staff.appointments.cancel'])->with(['no_show', 'in_service', 'completed', 'rejected', 'cancelled']);

it('D-130: pasien tidak bisa memakai transisi petugas waiting atau late', function (string $status) {
    $this->appointment->update(['status' => $status]);
    $this->actingAs($this->owner)->postJson(route('patient.appointments.cancel', $this->appointment), ['by_staff' => true, 'cancellation_reason' => 'Sisipan'])
        ->assertUnprocessable()->assertJsonValidationErrors(['status' => 'Pendaftaran hanya dapat ditarik saat menunggu persetujuan atau dibatalkan saat terdaftar.']);
    expect($this->appointment->refresh()->status->value)->toBe($status);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['waiting', 'late']);

it('BOOK-10, D-130: alasan wajib string maksimum 255 pada HTTP maupun Action petugas', function (mixed $reason, string $message) {
    $this->actingAs($this->staff)->postJson(route('staff.appointments.cancel', $this->appointment), ['whatsapp_send' => false, 'cancellation_reason' => $reason])
        ->assertUnprocessable()->assertJsonValidationErrors(['cancellation_reason' => $message]);
    expect(fn () => app(CancelAppointment::class)->handle($this->appointment, $this->staff, ['by_staff' => true, 'cancellation_reason' => $reason], new WhatsappSendChoice(false, null)))
        ->toThrow(ValidationException::class);
    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::PendingApproval)->and($this->session->refresh()->queue_version)->toBe(7);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with([[null, 'Alasan pembatalan wajib diisi.'], ['', 'Alasan pembatalan wajib diisi.'], [45, 'Alasan pembatalan harus berupa teks.'], [str_repeat('a', 256), 'Alasan pembatalan tidak boleh lebih dari 255 karakter.']]);

it('BOOK-10, D-130: alasan 255 karakter diterima dan notifikasi tersimpan hanya pemilik terkini tanpa fallback offline', function () {
    $currentOwner = User::factory()->create();
    $this->patient->update(['account_user_id' => $currentOwner->id]);
    $reason = str_repeat('a', 255);
    app(CancelAppointment::class)->handle($this->appointment, $this->staff, ['by_staff' => true, 'cancellation_reason' => $reason], new WhatsappSendChoice(false, null));
    $stored = $currentOwner->notifications()->sole();
    expect($stored->type)->toBe(AppointmentCancelledByStaff::class)->and($stored->read_at)->toBeNull()
        ->and($stored->data['cancellation_reason'])->toBe($reason)->and($this->owner->notifications()->count())->toBe(0);
    $offline = Appointment::factory()->for(Patient::factory()->state(['account_user_id' => null]))->create(['appointment_session_id' => $this->session->id]);
    app(CancelAppointment::class)->handle($offline, $this->staff, ['by_staff' => true, 'cancellation_reason' => 'Dokter berhalangan'], new WhatsappSendChoice(false, null));
    $this->assertDatabaseCount('notifications', 1);
});

it('D-117/120/130: role dan izin wajib termasuk akun Superadmin tanpa permission', function (string $kind) {
    if ($kind === 'patient_permission') {
        Role::findByName('patient')->revokePermissionTo('appointments.book-own');
        $actor = $this->owner;
    } elseif ($kind === 'patient_role') {
        $actor = User::factory()->withCurrentConsent()->create();
        $actor->givePermissionTo('appointments.book-own');
        $this->patient->update(['account_user_id' => $actor->id]);
    } else {
        $actor = $kind === 'superadmin' ? User::factory()->withCurrentConsent()->create()->assignRole('superadmin') : $this->staff;
        Role::findByName($kind === 'superadmin' ? 'superadmin' : 'doctor')->revokePermissionTo('appointments.manage');
    }
    $routeName = str_starts_with($kind, 'patient') ? 'patient.appointments.cancel' : 'staff.appointments.cancel';
    $this->actingAs($actor)->postJson(route($routeName, $this->appointment), ['cancellation_reason' => 'Alasan'])->assertForbidden();
    $this->assertDatabaseCount('activity_log', 0);
})->with(['patient_permission', 'patient_role', 'doctor', 'superadmin']);

it('D-130: petugas ber-role patient tetap tunduk cutoff pada endpoint mandiri', function () {
    $this->staff->assignRole('patient');
    $this->patient->update(['account_user_id' => $this->staff->id]);
    $this->appointment->update(['status' => AppointmentStatus::Registered]);
    $this->travel(1)->seconds();
    $this->actingAs($this->staff)->postJson(route('patient.appointments.cancel', $this->appointment), ['by_staff' => true, 'cancellation_reason' => 'Alasan'])
        ->assertUnprocessable()->assertJsonValidationErrors('appointment_session_id');
    $this->post(route('staff.appointments.cancel', $this->appointment), ['whatsapp_send' => false, 'cancellation_reason' => 'Alasan'])->assertRedirect()->assertSessionHasNoErrors();
});

it('D-120/130: Action memeriksa scope ulang setelah assignment dicabut atau pasien pindah', function (bool $byStaff) {
    $actor = $byStaff ? User::factory()->assistantOf($this->doctor, $this->branch)->create() : $this->owner;
    expect(Gate::forUser($actor)->inspect($byStaff ? 'cancelForStaff' : 'cancel', $this->appointment)->allowed())->toBeTrue();
    if ($byStaff) {
        DoctorAssistantAssignment::query()->where('assistant_user_id', $actor->id)->update(['status' => 'revoked']);
    } else {
        $this->patient->update(['account_user_id' => $this->staff->id]);
    }
    try {
        app(CancelAppointment::class)->handle($this->appointment, $actor, ['by_staff' => $byStaff, 'cancellation_reason' => $byStaff ? 'Alasan' : null], $byStaff ? new WhatsappSendChoice(false, null) : null);
        $this->fail('Scope terkini harus ditolak.');
    } catch (AuthorizationException $exception) {
        expect($exception->status())->toBe(404);
    }
    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::PendingApproval)->and($this->session->refresh()->queue_version)->toBe(7);
    $this->assertDatabaseCount('activity_log', 0);
})->with([false, true]);

it('D-120/130: asisten hanya pasangan cabang aktif dan Superadmin berizin bisa praktik nonaktif', function () {
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $foreign = Appointment::factory()->create();
    $this->actingAs($assistant)->postJson(route('staff.appointments.cancel', $foreign), ['whatsapp_send' => false, 'cancellation_reason' => 'Alasan'])->assertNotFound();
    $this->post(route('staff.appointments.cancel', $this->appointment), ['whatsapp_send' => false, 'cancellation_reason' => 'Alasan'])->assertRedirect()->assertSessionHasNoErrors();
    $this->doctor->update(['is_active' => false]);
    $second = Appointment::factory()->create(['appointment_session_id' => $this->session->id]);
    $this->actingAs($this->staff)->postJson(route('staff.appointments.cancel', $second), ['whatsapp_send' => false, 'cancellation_reason' => 'Alasan'])->assertNotFound();
    $admin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->actingAs($admin)->post(route('staff.appointments.cancel', $second), ['whatsapp_send' => false, 'cancellation_reason' => 'Alasan'])->assertRedirect()->assertSessionHasNoErrors();
});

it('AUTH-07, TC-53, D-130: kedua endpoint mengikuti login password dan persetujuan', function (bool $byStaff) {
    $actor = $byStaff ? $this->staff : $this->owner;
    $url = route($byStaff ? 'staff.appointments.cancel' : 'patient.appointments.cancel', $this->appointment);
    $payload = ['cancellation_reason' => 'Alasan'];
    $this->post($url, $payload)->assertRedirect(route('login'));
    $actor->update(['must_change_password' => true]);
    $this->actingAs($actor)->post($url, $payload)->assertRedirect(route('temporary-password.edit'));
    $actor->update(['must_change_password' => false]);
    Consent::query()->where('user_id', $actor->id)->delete();
    $this->post($url, $payload)->assertRedirect(route('consent.edit'));
    $this->assertDatabaseCount('activity_log', 0);
})->with([false, true]);

it('domains/04-booking/data.md §3, D-130, D-691: dokter dan cabang dikunci bersama lalu sesi sebelum pembacaan lain, dan Action membaca status serta waktu terbaru tanpa mutasi input', function () {
    $stale = $this->appointment->fresh();
    $this->appointment->update(['status' => AppointmentStatus::Registered]);
    $this->session->update(['starts_at' => now()->addMinutes(30)]);
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        if (str_starts_with(strtolower($query->sql), 'select')) {
            $queries[] = strtolower($query->sql);
        }
    });
    expect(fn () => app(CancelAppointment::class)->handle($stale, $this->owner, ['by_staff' => false, 'cancellation_reason' => null]))->toThrow(ValidationException::class);
    // D-691: bacaan id dokter dan cabang di luar transaksi, lalu kunci bersama dokter, kunci bersama cabang, dan kunci sesi; tidak ada bacaan lain sebelumnya.
    expect($queries[0])->toContain('from `appointment_sessions`')->not->toContain('for update')
        ->and($queries[1])->toContain('from `doctors`')->toContain('lock in share mode')
        ->and($queries[2])->toContain('from `branches`')->toContain('lock in share mode')
        ->and($queries[3])->toContain('from `appointment_sessions`')->toContain('for update');
    expect($stale->status)->toBe(AppointmentStatus::PendingApproval);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-130: kegagalan event atau audit rollback seluruh perubahan termasuk callback', function (string $model) {
    Notification::fake();
    $before = $this->appointment->refresh()->getRawOriginal();
    Event::listen('eloquent.creating: '.$model, fn () => throw new RuntimeException('Pencatatan gagal'));
    expect(fn () => app(CancelAppointment::class)->handle($this->appointment, $this->staff, ['by_staff' => true, 'cancellation_reason' => 'Alasan'], new WhatsappSendChoice(false, null)))
        ->toThrow(RuntimeException::class, 'Pencatatan gagal');
    expect($this->appointment->refresh()->getRawOriginal())->toBe($before)->and($this->session->refresh()->queue_version)->toBe(7)
        ->and($this->session->appointments()->consumingCapacity()->count())->toBe(1);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('appointment_events', 0);
    Notification::assertNothingSent();
})->with([AppointmentEvent::class, Activity::class]);

it('LIVE-01, D-103/130: notifikasi menunggu commit terluar dan payload serta penerima dibekukan', function () {
    Notification::fake();
    $reference = $this->appointment->reference_number;
    DB::beginTransaction();
    $result = app(CancelAppointment::class)->handle($this->appointment, $this->staff, ['by_staff' => true, 'cancellation_reason' => 'Dokter berhalangan'], new WhatsappSendChoice(false, null));
    $result->reference_number = 'BK-berubah';
    $result->cancellation_reason = 'Berubah';
    $this->patient->update(['name' => 'Nama berubah', 'account_user_id' => $this->staff->id]);
    Notification::assertNothingSent();
    DB::commit();
    Notification::assertSentToTimes($this->owner, AppointmentCancelledByStaff::class, 1);
    Notification::assertNotSentTo($this->staff, AppointmentCancelledByStaff::class);
    $sent = Notification::sent($this->owner, AppointmentCancelledByStaff::class)->sole();
    expect($sent->via($this->owner))->toBe(['database'])->and($sent->toArray($this->owner))->toBe([
        'appointment_id' => $this->appointment->id, 'appointment_session_id' => $this->session->id,
        'patient_id' => $this->patient->id, 'patient_name' => 'Anak Nadia', 'reference_number' => $reference,
        'message' => 'Pendaftaran '.$reference.' untuk Anak Nadia dibatalkan oleh petugas. Alasan: Dokter berhalangan.',
        'cancellation_reason' => 'Dokter berhalangan',
    ]);
});

it('D-103/130: rollback luar membuang audit event versi pembatalan dan callback', function () {
    Notification::fake();
    DB::beginTransaction();
    app(CancelAppointment::class)->handle($this->appointment, $this->staff, ['by_staff' => true, 'cancellation_reason' => 'Alasan'], new WhatsappSendChoice(false, null));
    $this->assertDatabaseCount('activity_log', 1);
    Notification::assertNothingSent();
    DB::rollBack();
    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::PendingApproval)->and($this->session->refresh()->queue_version)->toBe(7);
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('activity_log', 0);
    app(CancelAppointment::class)->handle($this->appointment, $this->staff, ['by_staff' => true, 'cancellation_reason' => 'Alasan'], new WhatsappSendChoice(false, null));
    Notification::assertSentTimes(AppointmentCancelledByStaff::class, 1);
});
