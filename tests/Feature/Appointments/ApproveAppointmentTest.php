<?php

use App\Actions\Appointments\ApproveAppointment;
use App\Actions\Appointments\RejectAppointment;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Consent;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Notifications\AppointmentApproved;
use App\Notifications\AppointmentRejected;
use App\Support\WhatsappSendChoice;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo(now('UTC')->setDate(2036, 11, 10)->startOfDay());
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00',
    ]);
    $this->appointment = Appointment::factory()->create(['appointment_session_id' => $this->session->id]);
    // Argumen Action keputusan: Setujui menerima pilihan WhatsApp, Tolak menerima alasan lalu pilihan WhatsApp.
    $this->decisionArguments = fn (string $operation): array => $operation === 'approve'
        ? [new WhatsappSendChoice(false, null)] : ['Pilih sesi lain', new WhatsappSendChoice(false, null)];
});

dataset('aksi keputusan pendaftaran', [
    'setujui' => ['approve', ApproveAppointment::class, AppointmentApproved::class],
    'tolak' => ['reject', RejectAppointment::class, AppointmentRejected::class],
]);

it('BOOK-14/15, TC-41: persetujuan memakai max nomor sesi termasuk yang dibatalkan dan tidak memakai sort_order', function () {
    Appointment::factory()->registered()->create(['appointment_session_id' => $this->session->id, 'queue_number' => 2, 'sort_order' => 30]);
    Appointment::factory()->registered()->create(['appointment_session_id' => $this->session->id, 'queue_number' => 7, 'status' => AppointmentStatus::Cancelled]);
    Appointment::factory()->registered()->create(['queue_number' => 99]);
    $this->session->update(['capacity' => 2]);
    $this->appointment->patient->update(['name' => 'Nadia']);
    $before = $this->appointment->refresh()->getRawOriginal();

    $this->actingAs($this->staff)->from(route('dashboard'))
        ->post(route('staff.appointments.approve', $this->appointment), ['whatsapp_send' => false, 'queue_number' => 200, 'status' => 'completed'])
        ->assertRedirect(route('dashboard'))->assertSessionHasNoErrors();

    $approved = $this->appointment->refresh();
    expect($approved->status)->toBe(AppointmentStatus::Registered)
        ->and($approved->queue_number)->toBe(8)->and($approved->sort_order)->toBe(8)
        ->and($approved->approved_by_user_id)->toBe($this->staff->id)
        ->and($approved->approved_at->equalTo(now()))->toBeTrue()
        ->and($approved->getRawOriginal('created_by_user_id'))->toBe($before['created_by_user_id'])
        ->and($approved->reference_number)->toBe($before['reference_number'])
        ->and($this->session->refresh()->queue_version)->toBe(1)->and($this->session->capacity)->toBe(2)
        ->and($this->session->appointments()->consumingCapacity()->count())->toBe(2);
    $event = AppointmentEvent::query()->sole();
    expect($event->event_type->value)->toBe('status_changed')->and($event->from_status->value)->toBe('pending_approval')
        ->and($event->to_status->value)->toBe('registered')->and($event->actor_user_id)->toBe($this->staff->id)
        ->and($event->reason)->toBeNull()->and($event->occurred_at->equalTo(now()))->toBeTrue();
    $this->get(route('staff.dashboard'))->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Pendaftaran Nadia disetujui. Nomor antrean 8.',
    ]));
});

it('BOOK-14, TC-41: nomor pertama satu lalu bertambah menurut urutan persetujuan', function () {
    $second = Appointment::factory()->create(['appointment_session_id' => $this->session->id]);
    app(ApproveAppointment::class)->handle($second, $this->staff, new WhatsappSendChoice(false, null));
    app(ApproveAppointment::class)->handle($this->appointment, $this->staff, new WhatsappSendChoice(false, null));
    expect($second->refresh()->queue_number)->toBe(1)->and($second->sort_order)->toBe(1)
        ->and($this->appointment->refresh()->queue_number)->toBe(2)->and($this->appointment->sort_order)->toBe(2);
});

it('BOOK-16, TC-42: persetujuan boleh tepat sesi mulai dan sampai satu detik sebelum selesai', function (string $time) {
    $this->travelTo(now()->setTimeFromTimeString($time));
    $this->actingAs($this->staff)->post(route('staff.appointments.approve', $this->appointment), ['whatsapp_send' => false])->assertRedirect()->assertSessionHasNoErrors();
    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::Registered);
})->with(['01:00:00', '01:59:59']);

it('BOOK-16, D-120: sesi ditutup dibatalkan atau tepat selesai tidak dapat disetujui', function (string $state, string $time) {
    $this->session->update(['state' => $state]);
    $this->travelTo(now()->setTimeFromTimeString($time));
    $this->actingAs($this->staff)->postJson(route('staff.appointments.approve', $this->appointment), ['whatsapp_send' => false])
        ->assertUnprocessable()->assertJsonValidationErrors(['appointment_session_id' => 'Sesi ini sudah ditutup']);
    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::PendingApproval)
        ->and($this->session->refresh()->queue_version)->toBe(0);
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with([['closed', '00:00:00'], ['cancelled', '00:00:00'], ['open', '02:00:00']]);

it('D-48/120: status selain pending ditolak tanpa perubahan keputusan versi atau notifikasi', function (string $operation, string $action, string $notification, string $status) {
    $this->appointment->update(['status' => $status]);
    $before = $this->appointment->refresh()->getRawOriginal();
    $target = $operation === 'approve' ? 'Terdaftar' : 'Ditolak';
    $label = AppointmentStatus::from($status)->label();
    $this->actingAs($this->staff)->postJson(route('staff.appointments.'.$operation, $this->appointment), ['rejection_reason' => 'Pilih sesi lain', 'whatsapp_send' => false])
        ->assertUnprocessable()->assertJsonValidationErrors(['status' => 'Status pendaftaran tidak dapat diubah dari "'.$label.'" ke "'.$target.'".']);
    expect($this->appointment->refresh()->getRawOriginal())->toBe($before)
        ->and($this->session->refresh()->queue_version)->toBe(0);
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with('aksi keputusan pendaftaran')->with(['registered', 'rejected', 'waiting', 'in_service', 'completed', 'late', 'no_show', 'cancelled']);

it('D-120: Action membaca status terbaru walau model pemanggil masih pending', function (string $operation, string $action) {
    $stale = $this->appointment->fresh();
    app(ApproveAppointment::class)->handle($this->appointment, $this->staff, new WhatsappSendChoice(false, null));
    expect(fn () => app($action)->handle($stale, $this->staff, ...($this->decisionArguments)($operation)))->toThrow(ValidationException::class);
    expect($this->session->refresh()->queue_version)->toBe(1);
    $this->assertDatabaseCount('appointment_events', 1);
    $this->assertDatabaseCount('notifications', 1);
})->with('aksi keputusan pendaftaran');

it('ACCESS-07, D-120: permission wajib walau memiliki scope atau role Superadmin', function (string $operation) {
    Role::findByName('doctor')->revokePermissionTo('appointments.manage');
    $this->actingAs($this->staff)->postJson(route('staff.appointments.'.$operation, $this->appointment), ['rejection_reason' => 'Pilih sesi lain', 'whatsapp_send' => false])->assertForbidden();
    $superadmin = User::factory()->withCurrentConsent()->create();
    $superadmin->assignRole('superadmin');
    Role::findByName('superadmin')->revokePermissionTo('appointments.manage');
    $this->actingAs($superadmin)->postJson(route('staff.appointments.'.$operation, $this->appointment), ['rejection_reason' => 'Pilih sesi lain', 'whatsapp_send' => false])->assertForbidden();
    $this->assertDatabaseCount('appointment_events', 0);
})->with('aksi keputusan pendaftaran');

it('TC-36, D-120: asisten hanya memutuskan pasangan dokter dan cabang aktifnya', function (string $operation) {
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $otherBranch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id]);
    $otherSession = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id]);
    $foreign = Appointment::factory()->create(['appointment_session_id' => $otherSession->id]);
    $this->actingAs($assistant)->postJson(route('staff.appointments.'.$operation, $foreign), ['rejection_reason' => 'Pilih sesi lain', 'whatsapp_send' => false])->assertNotFound();
    $this->post(route('staff.appointments.'.$operation, $this->appointment), ['rejection_reason' => 'Pilih sesi lain', 'whatsapp_send' => false])->assertRedirect()->assertSessionHasNoErrors();
    expect($this->appointment->refresh()->status->value)->toBe($operation === 'approve' ? 'registered' : 'rejected')
        ->and($foreign->refresh()->status)->toBe(AppointmentStatus::PendingApproval);
})->with('aksi keputusan pendaftaran');

it('D-120: Action memeriksa kembali scope setelah assignment dicabut meskipun Policy sebelumnya lolos', function (string $operation, string $action) {
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->create();
    expect(Gate::forUser($assistant)->inspect($operation, $this->appointment)->allowed())->toBeTrue();
    DoctorAssistantAssignment::query()->where('assistant_user_id', $assistant->id)->update(['status' => 'revoked']);
    try {
        app($action)->handle($this->appointment, $assistant, ...($this->decisionArguments)($operation));
        $this->fail('Scope yang dicabut harus ditolak.');
    } catch (AuthorizationException $exception) {
        expect($exception->status())->toBe(404);
    }
    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::PendingApproval)->and($this->session->refresh()->queue_version)->toBe(0);
    $this->assertDatabaseCount('appointment_events', 0);
})->with('aksi keputusan pendaftaran');

it('D-120: dokter atau praktik nonaktif ditolak tetapi Superadmin berizin dapat memutuskan', function (string $operation) {
    $this->doctor->update(['is_active' => false]);
    $this->actingAs($this->staff)->postJson(route('staff.appointments.'.$operation, $this->appointment), ['rejection_reason' => 'Pilih sesi lain', 'whatsapp_send' => false])->assertNotFound();
    $superadmin = User::factory()->withCurrentConsent()->create();
    $superadmin->assignRole('superadmin');
    $this->actingAs($superadmin)->post(route('staff.appointments.'.$operation, $this->appointment), ['rejection_reason' => 'Pilih sesi lain', 'whatsapp_send' => false])->assertRedirect()->assertSessionHasNoErrors();
})->with('aksi keputusan pendaftaran');

it('AUTH-07, TC-53, D-120: setiap keputusan mengikuti login password sementara dan persetujuan', function (string $operation) {
    $url = route('staff.appointments.'.$operation, $this->appointment);
    $payload = ['rejection_reason' => 'Pilih sesi lain'];
    $this->post($url, $payload)->assertRedirect(route('login'));
    $this->staff->update(['must_change_password' => true]);
    $this->actingAs($this->staff)->post($url, $payload)->assertRedirect(route('temporary-password.edit'));
    $this->staff->update(['must_change_password' => false]);
    Consent::query()->where('user_id', $this->staff->id)->delete();
    $this->post($url, $payload)->assertRedirect(route('consent.edit'));
    $this->assertDatabaseCount('appointment_events', 0);
})->with('aksi keputusan pendaftaran');

it('domains/04-booking/data.md §3, D-120: SELECT pertama Action mengunci sesi sebelum pembacaan validasi', function (string $operation, string $action) {
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        if (str_starts_with(strtolower($query->sql), 'select')) {
            $queries[] = strtolower($query->sql);
        }
    });
    app($action)->handle($this->appointment, $this->staff, ...($this->decisionArguments)($operation));
    expect($queries[0])->toContain('`appointment_sessions`')->toContain('for update');
})->with('aksi keputusan pendaftaran');

it('TC-41, D-120: event gagal membatalkan keputusan versi dan notifikasi sekaligus', function (string $operation, string $action) {
    Notification::fake();
    $before = $this->appointment->refresh()->getRawOriginal();
    Event::listen('eloquent.creating: '.AppointmentEvent::class, fn () => throw new RuntimeException('Event gagal'));
    expect(fn () => app($action)->handle($this->appointment, $this->staff, ...($this->decisionArguments)($operation)))->toThrow(RuntimeException::class, 'Event gagal');
    expect($this->appointment->refresh()->getRawOriginal())->toBe($before)->and($this->session->refresh()->queue_version)->toBe(0);
    $this->assertDatabaseCount('appointment_events', 0);
    Notification::assertNothingSent();
})->with('aksi keputusan pendaftaran');

it('LIVE-01, D-103/120: notifikasi menunggu commit terluar dan membekukan pasien serta payload saat keputusan', function (string $operation, string $action, string $notification) {
    Notification::fake();
    $account = $this->appointment->patient->accountUser;
    $patient = $this->appointment->patient;
    $patient->update(['name' => 'Anak Nadia']);
    DB::beginTransaction();
    $result = app($action)->handle($this->appointment, $this->staff, ...($this->decisionArguments)($operation));
    $expected = [
        'appointment_id' => $result->id, 'appointment_session_id' => $this->session->id,
        'patient_id' => $patient->id, 'patient_name' => 'Anak Nadia', 'reference_number' => $result->reference_number,
        'message' => $operation === 'approve'
            ? 'Pendaftaran '.$result->reference_number.' untuk Anak Nadia disetujui. Nomor antrean 1.'
            : 'Pendaftaran '.$result->reference_number.' untuk Anak Nadia ditolak. Alasan: Pilih sesi lain.',
    ];
    $expected[$operation === 'approve' ? 'queue_number' : 'rejection_reason'] = $operation === 'approve' ? 1 : 'Pilih sesi lain';
    $result->id += 100;
    $result->queue_number = 50;
    $result->rejection_reason = 'Alasan berubah';
    $patient->update(['name' => 'Nama berubah', 'account_user_id' => $this->staff->id]);
    Notification::assertNothingSent();
    DB::commit();
    Notification::assertSentToTimes($account, $notification, 1);
    Notification::assertNotSentTo($this->staff, $notification);
    $sent = Notification::sent($account, $notification)->sole();
    expect($sent->via($account))->toBe(['database'])->and($sent->toArray($account))->toBe($expected);
})->with('aksi keputusan pendaftaran');

it('LIVE-01, D-103/120: rollback luar membuang callback keputusan yang sempat berhasil', function (string $operation, string $action, string $notification) {
    Notification::fake();
    DB::beginTransaction();
    app($action)->handle($this->appointment, $this->staff, ...($this->decisionArguments)($operation));
    $this->assertDatabaseCount('appointment_events', 1);
    Notification::assertNothingSent();
    DB::rollBack();
    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::PendingApproval)->and($this->session->refresh()->queue_version)->toBe(0);
    $this->assertDatabaseCount('appointment_events', 0);
    app($action)->handle($this->appointment, $this->staff, ...($this->decisionArguments)($operation));
    Notification::assertSentTimes($notification, 1);
})->with('aksi keputusan pendaftaran');

it('LIVE-01, D-120: notifikasi keputusan tersimpan pada akun pemilik terkini dan tanpa fallback pasien offline', function (string $operation, string $action, string $notification) {
    $account = User::factory()->create();
    $this->appointment->patient->update(['account_user_id' => $account->id]);
    app($action)->handle($this->appointment, $this->staff, ...($this->decisionArguments)($operation));
    $stored = $account->notifications()->sole();
    expect($stored->type)->toBe($notification)->and($stored->read_at)->toBeNull()
        ->and($stored->data['patient_id'])->toBe($this->appointment->patient_id);
    $offline = Appointment::factory()->for(Patient::factory()->state(['account_user_id' => null]))->create(['appointment_session_id' => $this->session->id]);
    app($action)->handle($offline, $this->staff, ...($this->decisionArguments)($operation));
    $this->assertDatabaseCount('notifications', 1);
})->with('aksi keputusan pendaftaran');
