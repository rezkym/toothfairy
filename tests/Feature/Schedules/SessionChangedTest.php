<?php

use App\Actions\Schedules\UpdateSession;
use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Notifications\AppointmentCancelledWithSession;
use App\Notifications\SessionChanged;
use App\Support\WhatsappSendChoice;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->travelTo(now('UTC')->setDate(2036, 11, 9)->startOfDay());
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->branch = Branch::factory()->withOpeningHours()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 01:30:00',
    ]);
});

it('SCHED-12, D-103: perubahan waktu mengirim SessionChanged database sesudah commit kepada akun pemilik pasien', function () {
    Notification::fake();
    $patient = Patient::factory()->create(['account_user_id' => $this->owner->id, 'name' => 'Pasien Contoh']);
    $appointment = Appointment::factory()->create([
        'patient_id' => $patient->id, 'appointment_session_id' => $this->session->id,
        'reference_number' => 'BK-20361110-0001',
    ]);
    expect($appointment->patient->accountUser->id)->toBe($this->owner->id);

    $connection = DB::connection();
    $connection->beginTransaction();
    app(UpdateSession::class)->handle($this->session, ['start_time' => '08:05', 'end_time' => '08:35'], $this->owner, fn (): WhatsappSendChoice => new WhatsappSendChoice(false, null));
    Notification::assertNothingSent();
    $connection->commit();

    expect(Activity::query()->sole()->properties->get('affected_appointment_ids'))->toBe([$appointment->id]);
    Notification::assertSentTo($this->owner, SessionChanged::class);
    expect(Notification::sent($this->owner, SessionChanged::class)->sole()->toArray($this->owner))->toBe([
        'appointment_id' => $appointment->id,
        'appointment_session_id' => $this->session->id,
        'patient_id' => $patient->id,
        'patient_name' => 'Pasien Contoh',
        'reference_number' => 'BK-20361110-0001',
        'branch_timezone' => 'Asia/Jakarta',
        'before' => ['starts_at' => '2036-11-10T01:00:00.000000Z', 'ends_at' => '2036-11-10T01:30:00.000000Z', 'state' => 'open'],
        'after' => ['starts_at' => '2036-11-10T01:05:00.000000Z', 'ends_at' => '2036-11-10T01:35:00.000000Z', 'state' => 'open'],
        'message' => 'Sesi pendaftaran BK-20361110-0001 untuk Pasien Contoh berubah. Silakan periksa jadwal terbaru atau hubungi klinik.',
    ]);
});

it('SCHED-12, D-103, D-568: daftar terdampak tetap tersedia pada GET berikutnya, hanya dengan nomor HP dan tanda akun, tanpa data akun lain atau klinis', function () {
    $patient = Patient::factory()->create(['name' => 'Pasien Tanpa Akun', 'phone' => '6281234567890']);
    $appointment = Appointment::factory()->create([
        'patient_id' => $patient->id, 'appointment_session_id' => $this->session->id,
        'reference_number' => 'BK-20361110-0002', 'status' => AppointmentStatus::Completed,
    ]);
    Activity::query()->create([
        'log_name' => 'schedules', 'description' => 'update_session', 'subject_type' => $this->session::class,
        'subject_id' => $this->session->id, 'properties' => ['affected_appointment_ids' => [$appointment->id]],
    ]);

    $this->actingAs($this->owner)->get(route('staff.sessions.index', ['date' => '2036-11-10']))
        ->assertInertia(fn (Assert $page) => $page->where('sessions.data.0.affected_appointments', [[
            'id' => $appointment->id, 'reference_number' => 'BK-20361110-0002',
            'patient_id' => $patient->id, 'patient_name' => 'Pasien Tanpa Akun',
            'contact_phone' => '6281234567890', 'has_account' => false,
            'status' => 'completed', 'status_label' => 'Selesai',
        ]]));
});

it('SCHED-12, D-103: rollback tidak mengirim SessionChanged atau menyimpan daftar terdampak', function () {
    Notification::fake();
    $patient = Patient::factory()->create(['account_user_id' => $this->owner->id]);
    Appointment::factory()->create(['patient_id' => $patient->id, 'appointment_session_id' => $this->session->id]);
    Event::listen('eloquent.creating: '.Activity::class, fn () => throw new RuntimeException('Audit gagal'));

    expect(fn () => app(UpdateSession::class)->handle($this->session, ['state' => 'cancelled'], $this->owner, fn (): WhatsappSendChoice => new WhatsappSendChoice(false, null)))
        ->toThrow(RuntimeException::class, 'Audit gagal');

    Notification::assertNothingSent();
    expect($this->session->refresh()->state->value)->toBe('open');
    $this->assertDatabaseCount('activity_log', 0);
});

it('SCHED-12, D-103: perubahan kapasitas saja tidak mengirim SessionChanged', function () {
    Notification::fake();
    $patient = Patient::factory()->create(['account_user_id' => $this->owner->id]);
    Appointment::factory()->create(['patient_id' => $patient->id, 'appointment_session_id' => $this->session->id]);

    app(UpdateSession::class)->handle($this->session, ['capacity' => 8], $this->owner);

    Notification::assertNothingSent();
    expect(Activity::query()->sole()->properties->has('affected_appointment_ids'))->toBeFalse();
});

// D-639: pasien Tidak Hadir tidak lagi pemakai kuota sehingga tidak masuk daftar terdampak dan tidak diberi tahu (akibat yang disadari, 09-notifications/backend.md §6.2).
it('SCHED-12, D-103, D-639: setiap status pemakai kuota menentukan daftar dan penerima tanpa mengubah booking', function (string $status, bool $isAffected) {
    Notification::fake();
    $appointment = Appointment::factory()->create(['appointment_session_id' => $this->session->id, 'status' => $status]);
    $account = $appointment->patient->accountUser;
    $before = $appointment->refresh()->getRawOriginal();

    $this->actingAs($this->owner)->patch(route('staff.sessions.update', $this->session), ['end_time' => '08:45', 'whatsapp_send' => false])
        ->assertRedirect(route('staff.sessions.index'))->assertSessionHasNoErrors();

    if ($isAffected) {
        Notification::assertSentToTimes($account, SessionChanged::class, 1);
        expect(Activity::query()->sole()->properties->get('affected_appointment_ids'))->toBe([$appointment->id]);
    } else {
        Notification::assertNothingSent();
        expect(Activity::query()->sole()->properties->has('affected_appointment_ids'))->toBeFalse();
    }
    expect($appointment->refresh()->getRawOriginal())->toBe($before);
    $this->get(route('staff.sessions.index', ['date' => '2036-11-10']))->assertInertia(fn (Assert $page) => $page
        ->has('sessions.data.0.affected_appointments', $isAffected ? 1 : 0));
})->with([
    ['pending_approval', true], ['registered', true], ['waiting', true], ['in_service', true],
    ['completed', true], ['late', true], ['no_show', false], ['rejected', false], ['cancelled', false],
]);

it('SCHED-12, D-103: setiap transisi state selain pembatalan pada sesi berpendaftar menghasilkan satu notifikasi', function (string $from, string $to) {
    Notification::fake();
    $this->session->update(['state' => $from]);
    $appointment = Appointment::factory()->create(['appointment_session_id' => $this->session->id]);
    $account = $appointment->patient->accountUser;

    $this->actingAs($this->owner)->patch(route('staff.sessions.update', $this->session), ['state' => $to])->assertSessionHasNoErrors();

    Notification::assertSentToTimes($account, SessionChanged::class, 1);
    $notification = Notification::sent($account, SessionChanged::class)->sole();
    expect($notification->via($account))->toBe(['database'])
        ->and($notification->toArray($account)['before']['state'])->toBe($from)
        ->and($notification->toArray($account)['after']['state'])->toBe($to)
        ->and($this->session->refresh()->queue_version)->toBe(1);
})->with([
    ['open', 'closed'], ['closed', 'open'], ['cancelled', 'open'], ['cancelled', 'closed'],
]);

it('SCHED-12, PK-28a, D-453: pembatalan sesi dari Dibuka atau Ditutup mengirim satu notifikasi pembatalan dan tanpa SessionChanged', function (string $from) {
    Notification::fake();
    $this->session->update(['state' => $from]);
    $account = Appointment::factory()->create(['appointment_session_id' => $this->session->id])->patient->accountUser;

    $this->actingAs($this->owner)->patch(route('staff.sessions.update', $this->session), ['state' => 'cancelled', 'whatsapp_send' => false])->assertSessionHasNoErrors();

    Notification::assertSentToTimes($account, AppointmentCancelledWithSession::class, 1);
    Notification::assertNotSentTo($account, SessionChanged::class);
    expect($this->session->refresh()->queue_version)->toBe(1);
})->with(['open', 'closed']);

it('SCHED-12, D-103, D-104: daftar terdampak diurutkan menurut ID pendaftaran, bukan menurut urutan ID di audit', function () {
    [$first, $second, $third] = Appointment::factory()->count(3)->sequence(
        ['reference_number' => 'BK-20361110-0011'], ['reference_number' => 'BK-20361110-0012'], ['reference_number' => 'BK-20361110-0013'],
    )->create(['appointment_session_id' => $this->session->id]);
    // Dua audit dengan ID tidak berurutan dan sebagian terbalik; hasil harus tetap naik menurut ID pendaftaran.
    foreach ([[$third->id, $first->id], [$second->id, $third->id]] as $ids) {
        Activity::query()->create([
            'log_name' => 'schedules', 'description' => 'update_session', 'subject_type' => $this->session::class,
            'subject_id' => $this->session->id, 'properties' => ['affected_appointment_ids' => $ids],
        ]);
    }

    $this->actingAs($this->owner)->get(route('staff.sessions.index', ['date' => '2036-11-10']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('sessions.data.0.affected_appointments', 3)
            ->where('sessions.data.0.affected_appointments.0.id', $first->id)
            ->where('sessions.data.0.affected_appointments.1.id', $second->id)
            ->where('sessions.data.0.affected_appointments.2.id', $third->id));
});

it('SCHED-12, D-103: akun keluarga menerima satu notifikasi database untuk setiap pasien tanpa fallback pasien offline', function () {
    $account = User::factory()->create();
    foreach (['Anak Pertama', 'Anak Kedua'] as $name) {
        $patient = Patient::factory()->create(['account_user_id' => $account->id, 'name' => $name]);
        Appointment::factory()->create(['patient_id' => $patient->id, 'appointment_session_id' => $this->session->id, 'created_by_user_id' => $this->owner->id]);
    }
    $offline = Patient::factory()->create(['account_user_id' => null, 'name' => 'Pasien Offline']);
    Appointment::factory()->create(['patient_id' => $offline->id, 'appointment_session_id' => $this->session->id]);
    $other = User::factory()->create();
    $before = Appointment::query()->orderBy('id')->get()->map->getRawOriginal()->all();

    DB::beginTransaction();
    app(UpdateSession::class)->handle($this->session, ['state' => 'closed'], $this->owner);
    $this->assertDatabaseCount('notifications', 0);
    DB::commit();

    $notifications = $account->notifications()->get();
    expect($notifications)->toHaveCount(2)
        ->and($notifications->pluck('data.patient_name')->sort()->values()->all())->toBe(['Anak Kedua', 'Anak Pertama'])
        ->and($this->owner->notifications()->count())->toBe(0)
        ->and($other->notifications()->count())->toBe(0)
        ->and(Appointment::query()->orderBy('id')->get()->map->getRawOriginal()->all())->toBe($before);
    foreach ($notifications as $notification) {
        expect($notification->type)->toBe(SessionChanged::class)->and($notification->read_at)->toBeNull()
            ->and(array_keys($notification->data))->toBe([
                'appointment_id', 'appointment_session_id', 'patient_id', 'patient_name', 'reference_number',
                'branch_timezone', 'before', 'after', 'message',
            ]);
        expect($notification->data['message'])->toContain($notification->data['patient_name']);
    }
    $this->assertDatabaseCount('notifications', 2);
    $this->actingAs($this->owner)->get(route('staff.sessions.index', ['date' => '2036-11-10']))
        ->assertInertia(fn (Assert $page) => $page->has('sessions.data.0.affected_appointments', 3));
});

it('SCHED-12, D-103: rollback transaksi luar membuang callback walau perubahan sesi dan audit sempat selesai', function () {
    Notification::fake();
    $appointment = Appointment::factory()->create(['appointment_session_id' => $this->session->id]);
    $before = $this->session->refresh()->getRawOriginal();
    DB::beginTransaction();
    app(UpdateSession::class)->handle($this->session, ['state' => 'closed'], $this->owner);
    $this->assertDatabaseCount('activity_log', 1);
    Notification::assertNothingSent();
    DB::rollBack();
    app(UpdateSession::class)->handle($this->session, ['capacity' => 8], $this->owner);

    Notification::assertNothingSent();
    expect($this->session->refresh()->state)->toBe(SessionState::Open)
        ->and($this->session->queue_version)->toBe(1)
        ->and(Activity::query()->sole()->properties->has('affected_appointment_ids'))->toBeFalse()
        ->and(Activity::query()->sole()->properties->get('before')['state'])->toBe($before['state']);
    $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'appointment_session_id' => $this->session->id]);
});

it('SCHED-09/12, TC-16, D-103: kuota di bawah jumlah pendaftar membatalkan seluruh perubahan dan notifikasi', function () {
    Notification::fake();
    Appointment::factory()->count(2)->create(['appointment_session_id' => $this->session->id]);
    $before = $this->session->refresh()->getRawOriginal();
    $bookings = Appointment::query()->orderBy('id')->get()->map->getRawOriginal()->all();

    $this->actingAs($this->owner)->patchJson(route('staff.sessions.update', $this->session), ['capacity' => 1, 'state' => 'cancelled'])
        ->assertUnprocessable()->assertJsonValidationErrors(['capacity' => 'Kuota tidak boleh kurang dari 2 pendaftar yang memakai kuota.']);

    expect($this->session->refresh()->getRawOriginal())->toBe($before)
        ->and(Appointment::query()->orderBy('id')->get()->map->getRawOriginal()->all())->toBe($bookings);
    Notification::assertNothingSent();
    $this->assertDatabaseCount('activity_log', 0);
});

it('SCHED-12, D-103: no-op tidak mencatat dampak atau mengirim ulang notifikasi', function () {
    Notification::fake();
    Appointment::factory()->create(['appointment_session_id' => $this->session->id]);
    $before = $this->session->refresh()->getRawOriginal();

    app(UpdateSession::class)->handle($this->session, ['start_time' => '08:00', 'end_time' => '08:30', 'state' => 'open', 'capacity' => 5], $this->owner, fn (): WhatsappSendChoice => new WhatsappSendChoice(false, null));

    Notification::assertNothingSent();
    expect($this->session->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
});

it('SCHED-12, D-103: payload setiap perubahan dibekukan sebelum commit transaksi luar', function () {
    Notification::fake();
    $appointment = Appointment::factory()->create(['appointment_session_id' => $this->session->id]);
    $account = $appointment->patient->accountUser;
    $name = $appointment->patient->name;
    DB::beginTransaction();
    $updated = app(UpdateSession::class)->handle($this->session, ['state' => 'closed'], $this->owner);
    app(UpdateSession::class)->handle($this->session, ['state' => 'open'], $this->owner);
    $updated->id = $updated->id + 100;
    $appointment->patient->update(['name' => 'Nama Sesudah Perubahan']);
    Notification::assertNothingSent();
    DB::commit();

    $payloads = Notification::sent($account, SessionChanged::class)->map(fn (SessionChanged $notification): array => $notification->toArray($account));
    expect($payloads)->toHaveCount(2)
        ->and($payloads->pluck('appointment_session_id')->all())->toBe([$this->session->id, $this->session->id])
        ->and($payloads->pluck('patient_name')->all())->toBe([$name, $name])
        ->and($payloads->pluck('before.state')->all())->toBe(['open', 'closed'])
        ->and($payloads->pluck('after.state')->all())->toBe(['closed', 'open']);
});

it('SCHED-12, D-103: daftar menggabungkan audit tanpa duplikasi dan menyingkirkan booking yang tidak lagi memakai kuota', function () {
    Notification::fake();
    $appointments = Appointment::factory()->count(3)->create(['appointment_session_id' => $this->session->id]);
    $this->actingAs($this->owner)->patch(route('staff.sessions.update', $this->session), ['state' => 'closed'])->assertSessionHasNoErrors();
    $this->patch(route('staff.sessions.update', $this->session), ['state' => 'open'])->assertSessionHasNoErrors();
    $appointments[1]->update(['status' => AppointmentStatus::Cancelled]);
    $appointments[2]->update(['status' => AppointmentStatus::Rejected]);
    Appointment::factory()->create(['appointment_session_id' => $this->session->id]);

    foreach (range(1, 2) as $reload) {
        $this->get(route('staff.sessions.index', ['date' => '2036-11-10']))->assertInertia(fn (Assert $page) => $page
            ->has('sessions.data.0.affected_appointments', 1)->where('sessions.data.0.affected_appointments.0.id', $appointments[0]->id));
    }
    Notification::assertCount(6);
});

it('SCHED-12, D-103: booking yang berpindah tidak masuk daftar sesi asal maupun tujuan tanpa audit dampak tujuan', function () {
    Notification::fake();
    $destination = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'starts_at' => '2036-11-10 02:00:00', 'ends_at' => '2036-11-10 02:30:00',
    ]);
    $appointment = Appointment::factory()->create(['appointment_session_id' => $this->session->id]);
    $this->actingAs($this->owner)->patch(route('staff.sessions.update', $this->session), ['state' => 'closed'])->assertSessionHasNoErrors();
    $appointment->update(['appointment_session_id' => $destination->id]);

    $this->get(route('staff.sessions.index', ['date' => '2036-11-10']))->assertInertia(fn (Assert $page) => $page
        ->where('sessions.data.0.affected_appointments', [])->where('sessions.data.1.affected_appointments', []));
});

it('SCHED-12, D-103: daftar dan notifikasi mengikuti tanggal baru serta zona cabang', function () {
    $this->branch->update(['timezone' => 'Asia/Jayapura']);
    $appointment = Appointment::factory()->create(['appointment_session_id' => $this->session->id]);
    $account = $appointment->patient->accountUser;

    $this->actingAs($this->owner)->patch(route('staff.sessions.update', $this->session), ['date' => '2036-11-11', 'whatsapp_send' => false])->assertSessionHasNoErrors();

    $payload = $account->notifications()->sole()->data;
    expect($payload['branch_timezone'])->toBe('Asia/Jayapura')
        ->and($payload['before']['starts_at'])->toBe('2036-11-10T01:00:00.000000Z')
        ->and($payload['after']['starts_at'])->toBe('2036-11-11T01:00:00.000000Z');
    $this->get(route('staff.sessions.index', ['date' => '2036-11-10']))->assertInertia(fn (Assert $page) => $page->where('sessions.data', []));
    $this->get(route('staff.sessions.index', ['date' => '2036-11-11', 'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]))
        ->assertInertia(fn (Assert $page) => $page->has('sessions.data.0.affected_appointments', 1));
    $this->assertDatabaseCount('notifications', 1);
});

it('SCHED-12, D-103: daftar pendaftar tidak bocor ke dokter di luar scope', function () {
    Notification::fake();
    $appointment = Appointment::factory()->create(['appointment_session_id' => $this->session->id]);
    $otherDoctor = User::factory()->doctor()->withCurrentConsent()->create();
    app(UpdateSession::class)->handle($this->session, ['state' => 'closed'], $this->owner);

    $this->actingAs($otherDoctor)->get(route('staff.sessions.index', ['date' => '2036-11-10']))
        ->assertInertia(fn (Assert $page) => $page->where('sessions.data', []));
    $this->patch(route('staff.sessions.update', $this->session), ['state' => 'open'])->assertNotFound();
    Notification::assertSentToTimes($appointment->patient->accountUser, SessionChanged::class, 1);
    Notification::assertNotSentTo($otherDoctor, SessionChanged::class);
    $this->assertDatabaseCount('activity_log', 1);
});

it('SCHED-12, D-103: perubahan sesi kosong tidak menghasilkan daftar atau notifikasi', function () {
    Notification::fake();

    $this->actingAs($this->owner)->patch(route('staff.sessions.update', $this->session), ['start_time' => '08:05', 'state' => 'cancelled'])
        ->assertRedirect(route('staff.sessions.index'))->assertSessionHasNoErrors();

    Notification::assertNothingSent();
    expect(Activity::query()->sole()->properties->has('affected_appointment_ids'))->toBeFalse();
    $this->get(route('staff.sessions.index', ['date' => '2036-11-10']))->assertInertia(fn (Assert $page) => $page
        ->where('sessions.data.0.affected_appointments', []));
});

it('SCHED-12, D-103: bentrok waktu membatalkan perubahan tanpa audit dampak atau notifikasi', function () {
    Notification::fake();
    Appointment::factory()->create(['appointment_session_id' => $this->session->id]);
    AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'starts_at' => '2036-11-10 01:30:00', 'ends_at' => '2036-11-10 02:00:00',
    ]);
    $before = $this->session->refresh()->getRawOriginal();

    $this->actingAs($this->owner)->patchJson(route('staff.sessions.update', $this->session), ['end_time' => '08:45', 'whatsapp_send' => false])
        ->assertUnprocessable()->assertJsonValidationErrors('start_time');

    Notification::assertNothingSent();
    expect($this->session->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
});

it('SCHED-12, D-103: memuat audit booking dan pasien secara kelompok tanpa N+1', function () {
    Notification::fake();
    foreach ([2, 3, 4] as $hour) {
        $session = AppointmentSession::factory()->create([
            'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
            'starts_at' => $this->session->starts_at->setTime($hour, 0),
            'ends_at' => $this->session->ends_at->setTime($hour, 30),
        ]);
        Appointment::factory()->create(['appointment_session_id' => $session->id]);
        app(UpdateSession::class)->handle($session, ['state' => 'closed'], $this->owner);
    }
    $patientQueries = [];
    DB::listen(function (QueryExecuted $query) use (&$patientQueries): void {
        if (str_starts_with($query->sql, 'select * from `patients`')) {
            $patientQueries[] = $query->sql;
        }
    });

    $this->actingAs($this->owner)->get(route('staff.sessions.index', ['date' => '2036-11-10']))
        ->assertInertia(fn (Assert $page) => $page->has('sessions.data', 4)
            ->has('sessions.data.1.affected_appointments', 1)->has('sessions.data.2.affected_appointments', 1)->has('sessions.data.3.affected_appointments', 1));

    expect($patientQueries)->toHaveCount(1);
});
