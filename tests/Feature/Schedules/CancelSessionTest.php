<?php

use App\Actions\Appointments\CancelAppointment;
use App\Actions\Queue\CompleteAppointment;
use App\Actions\Schedules\UpdateSession;
use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use App\Notifications\AppointmentCancelledByStaff;
use App\Notifications\AppointmentCancelledWithSession;
use App\Notifications\SessionChanged;
use App\Support\WhatsappSendChoice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/**
 * Membatalkan sesi (PK-27, PK-28a, PK-28b): domains/03-schedule-sessions/spec.md §4 "Perubahan sesi dan pasien terdampak",
 * domains/04-booking/spec.md §4.9 dan §4.10, domains/09-notifications/spec.md §4.10.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 00:00:00', 'UTC'));
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->branch = Branch::factory()->withOpeningHours()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->makeSession = fn (string $startsAt, string $endsAt): AppointmentSession => AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'capacity' => 20, 'queue_version' => 7,
        'starts_at' => $startsAt, 'ends_at' => $endsAt,
    ]);
    // Senin, 21 Desember 2026 08.00–12.00 WIB.
    $this->session = ($this->makeSession)('2026-12-21 01:00:00', '2026-12-21 05:00:00');
    $this->book = fn (AppointmentStatus $status = AppointmentStatus::Registered, array $patient = [], array $appointment = []): Appointment => Appointment::factory()
        ->for(Patient::factory()->state(['account_user_id' => User::factory(), ...$patient]))
        ->create(['appointment_session_id' => $this->session->id, 'status' => $status, ...$appointment]);
    $this->cancelSession = fn (array $changes = []): AppointmentSession => app(UpdateSession::class)
        ->handle($this->session, ['state' => 'cancelled', ...$changes], $this->staff, fn (): WhatsappSendChoice => new WhatsappSendChoice(false, null));
    $this->affectedRows = fn (): array => $this->actingAs($this->staff)->get(route('staff.sessions.index', ['date' => '2026-12-21']))
        ->assertOk()->viewData('page')['props']['sessions']['data'][0]['affected_appointments'];
});

dataset('status berjalan', [
    'Menunggu Persetujuan' => AppointmentStatus::PendingApproval, 'Terdaftar' => AppointmentStatus::Registered,
    'Terlambat' => AppointmentStatus::Late, 'Menunggu' => AppointmentStatus::Waiting,
]);

it('PK-27, D-436: pendaftaran berjalan ikut Dibatalkan dengan pelaku, alasan, satu event, satu audit, dan kuota kembali', function (AppointmentStatus $status) {
    $appointment = ($this->book)($status, appointment: ['queue_number' => 5, 'sort_order' => 8]);
    expect($this->session->appointments()->consumingCapacity()->count())->toBe(1);

    $this->actingAs($this->staff)->patch(route('staff.sessions.update', $this->session), ['state' => 'cancelled', 'whatsapp_send' => false])
        ->assertRedirect(route('staff.sessions.index'))->assertSessionHasNoErrors();

    $appointment->refresh();
    expect($appointment->status)->toBe(AppointmentStatus::Cancelled)
        ->and($appointment->cancelled_at->equalTo(now('UTC')))->toBeTrue()
        ->and($appointment->cancelled_by_user_id)->toBe($this->staff->id)
        ->and($appointment->cancellation_reason)->toBe('Sesi dibatalkan oleh klinik.')
        ->and($appointment->appointment_session_id)->toBe($this->session->id)
        ->and($appointment->queue_number)->toBe(5)->and($appointment->sort_order)->toBe(8)
        ->and($this->session->refresh()->state)->toBe(SessionState::Cancelled)->and($this->session->queue_version)->toBe(8)
        ->and($this->session->appointments()->consumingCapacity()->count())->toBe(0);

    $event = AppointmentEvent::query()->sole();
    expect($event->appointment_id)->toBe($appointment->id)->and($event->event_type->value)->toBe('status_changed')
        ->and($event->from_status)->toBe($status)->and($event->to_status)->toBe(AppointmentStatus::Cancelled)
        ->and($event->actor_user_id)->toBe($this->staff->id)->and($event->reason)->toBe('Sesi dibatalkan oleh klinik.')
        ->and($event->occurred_at->equalTo(now()))->toBeTrue();

    $audit = Activity::query()->where('description', 'cancel_appointment')->sole();
    expect($audit->log_name)->toBe('appointments')->and($audit->causer->is($this->staff))->toBeTrue()
        ->and($audit->subject->is($appointment))->toBeTrue()
        ->and($audit->properties->sortKeys()->all())->toBe([
            'after' => ['status' => 'cancelled'], 'appointment_session_id' => $this->session->id,
            'before' => ['status' => $status->value], 'cancellation_reason' => 'Sesi dibatalkan oleh klinik.',
            'method' => 'session_cancelled', 'source' => 'online',
        ]);
})->with('status berjalan');

it('PK-27, D-436: Selesai, Tidak Hadir, Dibatalkan, dan Ditolak tidak disentuh dan pemiliknya tidak diberi tahu', function (AppointmentStatus $status) {
    Notification::fake();
    $appointment = ($this->book)($status);
    $before = $appointment->refresh()->getRawOriginal();

    ($this->cancelSession)();

    expect($appointment->refresh()->getRawOriginal())->toBe($before)
        ->and($this->session->refresh()->state)->toBe(SessionState::Cancelled);
    $this->assertDatabaseCount('appointment_events', 0);
    Notification::assertNothingSent();
    expect(Activity::query()->sole()->properties->has('affected_appointment_ids'))->toBeFalse();
})->with([AppointmentStatus::Completed, AppointmentStatus::NoShow, AppointmentStatus::Cancelled, AppointmentStatus::Rejected]);

it('PK-27, D-645: satu audit perubahan sesi memuat tepat pendaftaran yang dibatalkan dan versi antrean naik sekali', function () {
    $running = collect([AppointmentStatus::PendingApproval, AppointmentStatus::Registered, AppointmentStatus::Late, AppointmentStatus::Waiting])
        ->map(fn (AppointmentStatus $status): int => ($this->book)($status)->id);
    ($this->book)(AppointmentStatus::Completed);
    ($this->book)(AppointmentStatus::NoShow);

    ($this->cancelSession)();

    $audit = Activity::query()->where('description', 'update_session')->sole();
    expect($audit->properties->get('affected_appointment_ids'))->toBe($running->all())
        ->and($audit->properties->get('before')['state'])->toBe('open')->and($audit->properties->get('after')['state'])->toBe('cancelled')
        ->and(Activity::query()->where('description', 'cancel_appointment')->count())->toBe(4)
        ->and($this->session->refresh()->queue_version)->toBe(8);
    $this->assertDatabaseCount('appointment_events', 4);
});

it('PK-27, D-512: pasien Sedang Diperiksa menahan pembatalan tanpa perubahan apa pun, dan yang disebut pasien pertama menurut id', function () {
    Notification::fake();
    ($this->book)();
    ($this->book)(AppointmentStatus::InService, ['name' => 'Siti Aminah']);
    ($this->book)(AppointmentStatus::InService, ['name' => 'Budi Santoso']);
    $session = $this->session->refresh()->getRawOriginal();
    $appointments = Appointment::query()->orderBy('id')->get()->map->getRawOriginal()->all();

    $this->actingAs($this->staff)->patchJson(route('staff.sessions.update', $this->session), ['state' => 'cancelled'])
        ->assertUnprocessable()->assertExactJson([
            'message' => 'Sesi tidak dapat dibatalkan karena Siti Aminah sedang diperiksa. Tandai pasien itu Selesai dulu, lalu batalkan sesi.',
            'errors' => ['state' => ['Sesi tidak dapat dibatalkan karena Siti Aminah sedang diperiksa. Tandai pasien itu Selesai dulu, lalu batalkan sesi.']],
        ]);

    expect($this->session->refresh()->getRawOriginal())->toBe($session)
        ->and(Appointment::query()->orderBy('id')->get()->map->getRawOriginal()->all())->toBe($appointments);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('appointment_events', 0);
    Notification::assertNothingSent();
});

it('PK-27, D-512: setelah pasien itu Selesai pembatalan diterima dan pendaftarannya tetap Selesai', function () {
    $inService = ($this->book)(AppointmentStatus::InService);
    Visit::factory()->create(['appointment_id' => $inService->id]);
    $this->session->update(['current_appointment_id' => $inService->id]);
    $registered = ($this->book)();
    $this->travelTo(CarbonImmutable::parse('2026-12-21 00:30:00', 'UTC'));
    expect(fn () => ($this->cancelSession)())->toThrow(ValidationException::class);

    app(CompleteAppointment::class)->handle($inService, $this->staff);
    ($this->cancelSession)();

    expect($inService->refresh()->status)->toBe(AppointmentStatus::Completed)
        ->and($registered->refresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and($this->session->refresh()->state)->toBe(SessionState::Cancelled);
});

it('PK-27, D-512: Sedang Diperiksa hanya menahan pembatalan, bukan penutupan sesi', function () {
    ($this->book)(AppointmentStatus::InService);

    app(UpdateSession::class)->handle($this->session, ['state' => 'closed'], $this->staff);

    expect($this->session->refresh()->state)->toBe(SessionState::Closed);
});

it('PK-27, D-100: sesi berjalan atau selesai tetap tidak bisa dibatalkan dan pendaftarannya utuh', function (string $now, string $message) {
    $appointment = ($this->book)();
    $this->travelTo(CarbonImmutable::parse($now, 'UTC'));

    $this->actingAs($this->staff)->patchJson(route('staff.sessions.update', $this->session), ['state' => 'cancelled'])
        ->assertUnprocessable()->assertJsonValidationErrors(['state' => $message]);

    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Registered)
        ->and($this->session->refresh()->state)->toBe(SessionState::Open);
    $this->assertDatabaseCount('appointment_events', 0);
})->with([
    'tepat mulai' => ['2026-12-21 01:00:00', 'Sesi harus dimulai di masa depan.'],
    'tepat selesai' => ['2026-12-21 05:00:00', 'Sesi yang sudah selesai tidak dapat diubah.'],
]);

it('PK-27, D-645: event atau audit yang gagal mengembalikan sesi dan semua pendaftaran tanpa notifikasi', function (string $model) {
    Notification::fake();
    ($this->book)();
    ($this->book)(AppointmentStatus::Waiting);
    $appointments = Appointment::query()->orderBy('id')->get()->map->getRawOriginal()->all();
    $writes = 0;
    Event::listen('eloquent.creating: '.$model, function () use (&$writes): void {
        $writes++;
        if ($writes === 2) {
            throw new RuntimeException('Pencatatan gagal');
        }
    });

    expect(fn () => ($this->cancelSession)())->toThrow(RuntimeException::class, 'Pencatatan gagal');

    expect(Appointment::query()->orderBy('id')->get()->map->getRawOriginal()->all())->toBe($appointments)
        ->and($this->session->refresh()->state)->toBe(SessionState::Open)->and($this->session->queue_version)->toBe(7);
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('activity_log', 0);
    Notification::assertNothingSent();
})->with([AppointmentEvent::class, Activity::class]);

it('PK-27, D-645: pendaftaran yang masuk sesudah id pasien dibaca tetapi sebelum sesi terkunci tetap ikut dibatalkan', function () {
    $first = ($this->book)();
    $late = null;
    DB::listen(function (QueryExecuted $query) use (&$late): void {
        if ($late === null && str_contains($query->sql, 'distinct `patient_id`')) {
            $late = false;
            $late = ($this->book)(AppointmentStatus::PendingApproval);
        }
    });

    ($this->cancelSession)();

    expect($late)->toBeInstanceOf(Appointment::class)
        ->and($late->refresh()->status)->toBe(AppointmentStatus::Cancelled)->and($first->refresh()->status)->toBe(AppointmentStatus::Cancelled);
});

it('PK-27, D-645, D-680: kunci berurutan dokter, cabang (bersama), sesi, pasien, dan pendaftaran baru dibaca sesudahnya tanpa bacaan biasa di antaranya', function () {
    ($this->book)();
    $baseLevel = DB::transactionLevel();
    $selects = [];
    DB::listen(function (QueryExecuted $query) use (&$selects, $baseLevel): void {
        if (DB::transactionLevel() > $baseLevel && str_starts_with($query->sql, 'select')) {
            $selects[] = $query->sql;
        }
    });

    ($this->cancelSession)();

    // D-680 (03-schedule-sessions/data.md §3): kunci bersama cabang tepat sesudah kunci dokter, sebelum sesi.
    foreach ([['`doctors`', 'for update'], ['`branches`', 'lock in share mode'], ['`appointment_sessions`', 'for update'], ['`patients`', 'for update']] as $index => [$table, $lock]) {
        expect($selects[$index])->toContain('from '.$table)->toContain($lock);
    }
    expect(collect($selects)->filter(fn (string $sql): bool => str_contains($sql, 'from `appointments`') && str_contains($sql, 'for update')))->toBeEmpty();
});

it('PK-27, D-246: pendaftaran asal yang batal bersama sesi tidak mengubah pengganti yang menunggu di sesi lain', function () {
    $other = ($this->makeSession)('2026-12-22 01:00:00', '2026-12-22 05:00:00');
    $origin = ($this->book)();
    $replacement = Appointment::factory()->pendingApproval()->create([
        'patient_id' => $origin->patient_id, 'appointment_session_id' => $other->id, 'rescheduled_from_appointment_id' => $origin->id,
    ]);
    $before = $replacement->refresh()->getRawOriginal();

    ($this->cancelSession)();

    expect($origin->refresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and($replacement->refresh()->getRawOriginal())->toBe($before)->and($other->refresh()->queue_version)->toBe(7);
});

it('PK-27, D-645: pengganti yang menunggu di sesi yang dibatalkan ikut batal dan pendaftaran asalnya tetap sah', function () {
    $other = ($this->makeSession)('2026-12-22 01:00:00', '2026-12-22 05:00:00');
    $patient = Patient::factory()->create(['account_user_id' => User::factory()]);
    $origin = Appointment::factory()->registered()->create(['patient_id' => $patient->id, 'appointment_session_id' => $other->id]);
    $replacement = Appointment::factory()->pendingApproval()->create([
        'patient_id' => $patient->id, 'appointment_session_id' => $this->session->id, 'rescheduled_from_appointment_id' => $origin->id,
    ]);
    $before = $origin->refresh()->getRawOriginal();

    ($this->cancelSession)();

    expect($replacement->refresh()->status)->toBe(AppointmentStatus::Cancelled)->and($origin->refresh()->getRawOriginal())->toBe($before);
});

it('PK-27, D-645: membuka kembali sesi tidak menghidupkan pendaftarannya dan tidak memberi tahu pemiliknya', function (string $state) {
    $appointment = ($this->book)();
    ($this->cancelSession)();
    $before = $appointment->refresh()->getRawOriginal();
    Notification::fake();

    app(UpdateSession::class)->handle($this->session, ['state' => $state], $this->staff);

    expect($this->session->refresh()->state->value)->toBe($state)
        ->and($appointment->refresh()->getRawOriginal())->toBe($before)
        ->and($this->session->appointments()->consumingCapacity()->count())->toBe(0)
        ->and(array_column(($this->affectedRows)(), 'id'))->toBe([$appointment->id]);
    Notification::assertNothingSent();
    $this->assertDatabaseCount('appointment_events', 1);
})->with(['open', 'closed']);

it('PK-27, D-645: pendaftaran yang lebih dulu dibatalkan petugas atau pasien tidak mendapat event atau notifikasi kedua', function (bool $byStaff) {
    $appointment = ($this->book)();
    $account = $appointment->patient->accountUser;
    $account->assignRole('patient');
    app(CancelAppointment::class)->handle($appointment, $byStaff ? $this->staff : $account, ['by_staff' => $byStaff, 'cancellation_reason' => $byStaff ? 'Dokter berhalangan' : null], $byStaff ? new WhatsappSendChoice(false, null) : null);
    $before = $appointment->refresh()->getRawOriginal();

    ($this->cancelSession)();

    expect($appointment->refresh()->getRawOriginal())->toBe($before)
        ->and($account->notifications()->pluck('type')->all())->toBe($byStaff ? [AppointmentCancelledByStaff::class] : []);
    $this->assertDatabaseCount('appointment_events', 1);
})->with(['petugas' => true, 'pasien' => false]);

it('PK-27, D-645: petugas atau pasien yang membatalkan sesaat sesudah sesi dibatalkan ditolak tanpa event atau notifikasi kedua', function (bool $byStaff) {
    $appointment = ($this->book)();
    $account = $appointment->patient->accountUser;
    $account->assignRole('patient');
    ($this->cancelSession)();
    $before = $appointment->refresh()->getRawOriginal();

    expect(fn () => app(CancelAppointment::class)->handle($appointment, $byStaff ? $this->staff : $account, ['by_staff' => $byStaff, 'cancellation_reason' => $byStaff ? 'Dokter berhalangan' : null], $byStaff ? new WhatsappSendChoice(false, null) : null))
        ->toThrow(ValidationException::class, 'Status pendaftaran tidak dapat diubah dari "Dibatalkan" ke "Dibatalkan".');

    expect($appointment->refresh()->getRawOriginal())->toBe($before)
        ->and($account->notifications()->pluck('type')->all())->toBe([AppointmentCancelledWithSession::class]);
    $this->assertDatabaseCount('appointment_events', 1);
})->with(['petugas' => true, 'pasien' => false]);

it('PK-28a, D-453, D-567, D-646: pemilik akun mendapat satu notifikasi website dengan teks persis di zona cabang', function (string $timezone, string $startsAt, string $endsAt, string $range) {
    $this->branch->update(['timezone' => $timezone]);
    $this->session->update(['starts_at' => $startsAt, 'ends_at' => $endsAt]);
    $appointment = ($this->book)(patient: ['name' => 'Siti Aminah'], appointment: ['reference_number' => 'BK-20261221-0003']);

    ($this->cancelSession)();

    $stored = $appointment->patient->accountUser->notifications()->sole();
    expect($stored->type)->toBe(AppointmentCancelledWithSession::class)->and($stored->read_at)->toBeNull()
        ->and($stored->data)->toBe([
            'appointment_id' => $appointment->id, 'appointment_session_id' => $this->session->id,
            'patient_id' => $appointment->patient_id, 'patient_name' => 'Siti Aminah', 'reference_number' => 'BK-20261221-0003',
            'message' => 'Pendaftaran BK-20261221-0003 untuk Siti Aminah dibatalkan karena sesi Senin, 21 Desember 2026 '.$range.' dibatalkan klinik. Silakan pilih sesi lain atau hubungi klinik.',
            'cancellation_reason' => 'Sesi dibatalkan oleh klinik.',
        ]);
    $this->assertDatabaseCount('notifications', 1);
})->with([
    'WIB' => ['Asia/Jakarta', '2026-12-21 01:00:00', '2026-12-21 05:00:00', '08.00–12.00 WIB'],
    'WITA' => ['Asia/Makassar', '2026-12-21 00:00:00', '2026-12-21 04:00:00', '08.00–12.00 WITA'],
    'WIT, tanggal UTC sehari sebelumnya' => ['Asia/Jayapura', '2026-12-20 23:00:00', '2026-12-21 03:00:00', '08.00–12.00 WIT'],
]);

it('PK-28a, D-646: bila jam dan status diubah dalam satu simpanan, pesan menyebut jam lama', function () {
    $appointment = ($this->book)();

    ($this->cancelSession)(['date' => '2026-12-23', 'start_time' => '13:00', 'end_time' => '15:00']);

    expect($appointment->patient->accountUser->notifications()->sole()->data['message'])
        ->toContain('sesi Senin, 21 Desember 2026 08.00–12.00 WIB dibatalkan klinik')
        ->and($this->session->refresh()->starts_at->toISOString())->toBe('2026-12-23T06:00:00.000000Z');
});

it('PK-28a, D-453: satu akun dengan dua anggota keluarga mendapat dua notifikasi, pasien tanpa akun dilewati, tanpa SessionChanged', function () {
    Notification::fake();
    $account = User::factory()->create();
    ($this->book)(patient: ['account_user_id' => $account->id, 'name' => 'Anak Pertama']);
    ($this->book)(patient: ['account_user_id' => $account->id, 'name' => 'Anak Kedua']);
    $offline = ($this->book)(patient: ['account_user_id' => null]);

    ($this->cancelSession)();

    Notification::assertSentToTimes($account, AppointmentCancelledWithSession::class, 2);
    Notification::assertCount(2);
    Notification::assertSentTimes(SessionChanged::class, 0);
    $messages = Notification::sent($account, AppointmentCancelledWithSession::class)
        ->map(fn (AppointmentCancelledWithSession $notification): string => $notification->toArray($account)['patient_name']);
    expect($messages->all())->toBe(['Anak Pertama', 'Anak Kedua'])
        ->and($offline->refresh()->status)->toBe(AppointmentStatus::Cancelled);
});

it('PK-28a, D-103: notifikasi menunggu commit terluar dengan isi dan penerima yang dibekukan', function () {
    Notification::fake();
    $appointment = ($this->book)(patient: ['name' => 'Siti Aminah']);
    $account = $appointment->patient->accountUser;
    $newAccount = User::factory()->create();

    DB::beginTransaction();
    ($this->cancelSession)();
    $appointment->patient->update(['name' => 'Nama berubah', 'account_user_id' => $newAccount->id]);
    Notification::assertNothingSent();
    DB::commit();

    Notification::assertSentToTimes($account, AppointmentCancelledWithSession::class, 1);
    Notification::assertCount(1);
    $sent = Notification::sent($account, AppointmentCancelledWithSession::class)->sole();
    expect($sent->via($account))->toBe(['database'])->and($sent->toArray($account)['patient_name'])->toBe('Siti Aminah');
});

it('PK-28a, D-103: rollback terluar membuang pembatalan dan notifikasinya', function () {
    Notification::fake();
    $appointment = ($this->book)();

    DB::beginTransaction();
    ($this->cancelSession)();
    DB::rollBack();

    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Registered)
        ->and($this->session->refresh()->state)->toBe(SessionState::Open);
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('activity_log', 0);
    Notification::assertNothingSent();
    ($this->cancelSession)();
    Notification::assertCount(1);
});

it('PK-28a, D-103: perubahan jam tanpa pembatalan tetap memakai SessionChanged dan tidak membatalkan pendaftaran', function () {
    Notification::fake();
    $appointment = ($this->book)();

    app(UpdateSession::class)->handle($this->session, ['start_time' => '08:30'], $this->staff, fn (): WhatsappSendChoice => new WhatsappSendChoice(false, null));

    Notification::assertSentToTimes($appointment->patient->accountUser, SessionChanged::class, 1);
    Notification::assertCount(1);
    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Registered);
});

it('PK-28b, D-480, D-568: daftar terdampak memuat yang batal karena sesi dengan nomor HP dan tanda tanpa akun', function () {
    $own = ($this->book)(patient: ['name' => 'Punya HP', 'phone' => '6281111111111']);
    $viaAccount = ($this->book)(patient: ['name' => 'HP akun', 'phone' => null, 'account_user_id' => User::factory()->state(['phone' => '6282222222222'])]);
    $offline = ($this->book)(patient: ['name' => 'Tanpa akun', 'phone' => '6283333333333', 'account_user_id' => null]);
    $unreachable = ($this->book)(patient: ['name' => 'Tanpa kontak', 'phone' => null, 'account_user_id' => null]);

    ($this->cancelSession)();

    $row = fn (Appointment $appointment, string $name, ?string $phone, bool $hasAccount): array => [
        'id' => $appointment->id, 'reference_number' => $appointment->reference_number, 'patient_id' => $appointment->patient_id,
        'patient_name' => $name, 'contact_phone' => $phone, 'has_account' => $hasAccount,
        'status' => 'cancelled', 'status_label' => 'Dibatalkan',
    ];
    expect(($this->affectedRows)())->toBe([
        $row($own, 'Punya HP', '6281111111111', true), $row($viaAccount, 'HP akun', '6282222222222', true),
        $row($offline, 'Tanpa akun', '6283333333333', false), $row($unreachable, 'Tanpa kontak', null, false),
    ]);
});

it('PK-28b, D-645: yang batal sendiri sebelum sesi dibatalkan, walau pernah terdampak perubahan jam, tidak tampil', function () {
    $cancelledEarlier = ($this->book)();
    $cancelledWithSession = ($this->book)();
    app(UpdateSession::class)->handle($this->session, ['start_time' => '08:30'], $this->staff, fn (): WhatsappSendChoice => new WhatsappSendChoice(false, null));
    // Alasan yang diketik petugas kebetulan sama persis; yang menentukan adalah jalur pembatalannya.
    app(CancelAppointment::class)->handle($cancelledEarlier, $this->staff, ['by_staff' => true, 'cancellation_reason' => 'Sesi dibatalkan oleh klinik.'], new WhatsappSendChoice(false, null));

    ($this->cancelSession)();

    expect(array_column(($this->affectedRows)(), 'id'))->toBe([$cancelledWithSession->id]);
});

it('PK-28b, D-645: pendaftaran baru yang dibatalkan sendiri sesudah sesi dibuka kembali tidak tampil', function () {
    $withSession = ($this->book)();
    ($this->cancelSession)();
    app(UpdateSession::class)->handle($this->session, ['state' => 'open'], $this->staff);
    $later = ($this->book)();
    app(CancelAppointment::class)->handle($later, $this->staff, ['by_staff' => true, 'cancellation_reason' => 'Dokter berhalangan'], new WhatsappSendChoice(false, null));

    expect(array_column(($this->affectedRows)(), 'id'))->toBe([$withSession->id]);
});

it('PK-28b, D-645: yang batal karena sesi hanya tampil di sesinya sendiri', function () {
    $other = ($this->makeSession)('2026-12-21 06:00:00', '2026-12-21 08:00:00');
    $moved = ($this->book)();
    ($this->cancelSession)();
    $moved->update(['appointment_session_id' => $other->id]);

    $this->actingAs($this->staff)->get(route('staff.sessions.index', ['date' => '2026-12-21']))->assertInertia(fn (Assert $page) => $page
        ->has('sessions.data', 2)->where('sessions.data.0.affected_appointments', [])->where('sessions.data.1.affected_appointments', []));
});

it('PK-28b, D-568: nomor HP terdampak tidak terlihat petugas di luar lingkup sesi', function () {
    ($this->book)(patient: ['phone' => '6281111111111']);
    ($this->cancelSession)();
    $outsider = User::factory()->doctor()->withCurrentConsent()->create();

    $this->actingAs($outsider)->get(route('staff.sessions.index', ['date' => '2026-12-21']))->assertOk()
        ->assertDontSee('6281111111111')->assertInertia(fn (Assert $page) => $page->where('sessions.data', []));
});

it('PK-28b, D-104: jumlah query daftar sesi sama untuk satu dan banyak pendaftaran terdampak', function () {
    $load = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        ($this->affectedRows)();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    ($this->book)(patient: ['phone' => null]);
    ($this->cancelSession)();
    $load();
    $single = $load();

    $other = ($this->makeSession)('2026-12-21 06:00:00', '2026-12-21 08:00:00');
    foreach (range(1, 3) as $index) {
        Appointment::factory()->for(Patient::factory()->state(['phone' => null, 'account_user_id' => User::factory()]))->create(['appointment_session_id' => $other->id]);
    }
    app(UpdateSession::class)->handle($other, ['state' => 'cancelled'], $this->staff, fn (): WhatsappSendChoice => new WhatsappSendChoice(false, null));

    expect($load())->toBe($single);
    $this->get(route('staff.sessions.index', ['date' => '2026-12-21']))->assertInertia(fn (Assert $page) => $page
        ->has('sessions.data.0.affected_appointments', 1)->has('sessions.data.1.affected_appointments', 3));
});

it('PK-27, D-436, QUEUE-11: pembaca pendaftaran menampilkan pembatalan karena sesi dengan benar di hari sesinya', function () {
    $account = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $appointment = ($this->book)(AppointmentStatus::Waiting, ['account_user_id' => $account->id]);
    $pending = ($this->book)(AppointmentStatus::PendingApproval);
    $this->travelTo(CarbonImmutable::parse('2026-12-21 00:30:00', 'UTC'));
    ($this->cancelSession)();

    // Pasien: hilang dari beranda; detail memuat alasan dan riwayat; polling status dan sisa kuota ikut berubah.
    $this->actingAs($account)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('upcomingAppointments', []));
    $this->get(route('patient.appointments.show', $appointment))->assertInertia(fn (Assert $page) => $page
        ->where('appointment.status', 'cancelled')->where('appointment.cancellation_reason', 'Sesi dibatalkan oleh klinik.')
        ->where('appointment.can_cancel', false)->where('appointment.can_reschedule', false)
        ->where('events.0.to_status', 'cancelled')->where('events.0.reason', 'Sesi dibatalkan oleh klinik.'));
    $this->getJson(route('polling.my-appointments.show', $appointment))->assertOk()->assertJsonPath('status', 'cancelled');
    $this->getJson(route('polling.sessions.summary', $this->session))->assertOk()
        ->assertJsonPath('remaining_capacity', 20)->assertJsonPath('queue_version', 8)->assertJsonPath('current_queue_number', null);

    // Petugas: detail memuat alasan; dashboard, antrean, kalender, dan persetujuan tidak lagi memuat sesi atau pendaftarannya.
    $this->actingAs($this->staff)->get(route('staff.appointments.show', $appointment))->assertInertia(fn (Assert $page) => $page
        ->where('appointment.status', 'cancelled')->where('appointment.cancellation_reason', 'Sesi dibatalkan oleh klinik.')
        ->where('appointment.can_cancel', false)->where('appointment.can_reschedule', false));
    foreach ([[$this->staff, 'staff.dashboard'], [$assistant, 'staff.dashboard'], [$this->staff, 'staff.queue.show'], [$this->staff, 'staff.approvals.index']] as [$viewer, $routeName]) {
        $this->actingAs($viewer)->get(route($routeName))->assertOk()
            ->assertDontSee($appointment->reference_number)->assertDontSee($pending->reference_number);
    }
    $this->actingAs($superadmin)->get(route('staff.reports.index', ['date_from' => '2026-12-21', 'date_to' => '2026-12-21']))->assertInertia(fn (Assert $page) => $page
        ->where('report.counts.cancelled', 2)->where('report.counts.registered', 0));
});
