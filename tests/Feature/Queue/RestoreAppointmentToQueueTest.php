<?php

use App\Actions\Queue\RestoreAppointmentToQueue;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * D-152, MT-T5.3-01 (QUEUE-08; TC-23; domains/05-queue/spec.md §Tidak Hadir dan pemulihan (dulu Q44); domains/05-queue/backend.md §3): `late`/`no_show` → `waiting`,
 * posisi = pilihan petugas (`after_appointment_id`), default paling akhir.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:30:00', 'UTC'));
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'queue_version' => 4,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00',
    ]);
    $this->makeRow = fn (AppointmentStatus $status, int $number, ?int $sortOrder = null, string $name = 'Nadia Putri', ?AppointmentSession $session = null, ?string $checkedInAt = null): Appointment => Appointment::factory()->registered()
        ->for(Patient::factory()->state(['name' => $name]))->create([
            'appointment_session_id' => ($session ?? $this->session)->id, 'status' => $status, 'queue_number' => $number,
            'sort_order' => $sortOrder ?? $number, 'checked_in_at' => $checkedInAt,
        ]);
    $this->sortOrders = fn (): array => Appointment::query()->where('appointment_session_id', $this->session->id)
        ->orderBy('queue_number')->pluck('sort_order', 'queue_number')->all();
});

it('QUEUE-08, TC-23: late atau no_show tanpa posisi menjadi waiting di urutan paling akhir dengan event dan versi +1', function (AppointmentStatus $from) {
    $target = ($this->makeRow)($from, 2, 2);
    ($this->makeRow)(AppointmentStatus::Waiting, 1, 1, 'Pasien Pertama', null, '2036-11-10 01:05:00');
    // sort_order terbesar milik pendaftaran yang dibatalkan tetap dihitung agar tidak bertabrakan.
    ($this->makeRow)(AppointmentStatus::Cancelled, 3, 9, 'Pasien Batal');

    $result = app(RestoreAppointmentToQueue::class)->handle($target, $this->staff);

    $target->refresh();
    expect($result->id)->toBe($target->id)
        ->and($target->status)->toBe(AppointmentStatus::Waiting)
        ->and($target->sort_order)->toBe(10)->and($target->queue_number)->toBe(2)
        ->and($this->session->refresh()->queue_version)->toBe(5)
        ->and(($this->sortOrders)())->toBe([1 => 1, 2 => 10, 3 => 9]);
    $event = $target->events()->sole();
    expect($event->event_type->value)->toBe('status_changed')
        ->and($event->from_status)->toBe($from)->and($event->to_status)->toBe(AppointmentStatus::Waiting)
        ->and($event->actor_user_id)->toBe($this->staff->id)->and($event->reason)->toBeNull()
        ->and($event->occurred_at->equalTo(now()))->toBeTrue();
    $this->assertDatabaseCount('appointment_events', 1);
    $this->assertDatabaseCount('visits', 0);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with([AppointmentStatus::Late, AppointmentStatus::NoShow]);

it('D-152: checked_in_at diisi waktu sekarang hanya bila masih kosong, nilai lama tidak ditimpa', function (?string $existing) {
    $target = ($this->makeRow)(AppointmentStatus::NoShow, 1, 1, 'Nadia Putri', null, $existing);

    app(RestoreAppointmentToQueue::class)->handle($target, $this->staff);

    expect($target->refresh()->checked_in_at->toISOString())->toBe(
        CarbonImmutable::parse($existing ?? '2036-11-10 01:30:00', 'UTC')->toISOString(),
    );
})->with(['belum pernah check-in' => [null], 'sudah check-in sebelumnya' => ['2036-11-10 01:05:00']]);

it('QUEUE-08, TC-23: posisi pilihan petugas menyisipkan setelah pasien itu dan menggeser yang di belakangnya dengan event reordered', function (int $targetSort, int $anchorNumber, array $expected, array $shifted) {
    $rows = [];
    foreach ([1 => AppointmentStatus::Waiting, 2 => AppointmentStatus::Registered, 3 => AppointmentStatus::Late, 4 => AppointmentStatus::Waiting, 5 => AppointmentStatus::Cancelled] as $number => $status) {
        $rows[$number] = ($this->makeRow)($status, $number, $number, 'Pasien '.$number);
    }
    $target = ($this->makeRow)(AppointmentStatus::NoShow, 6, $targetSort, 'Pasien Pulih');

    app(RestoreAppointmentToQueue::class)->handle($target, $this->staff, $rows[$anchorNumber]->id);

    expect($target->refresh()->status)->toBe(AppointmentStatus::Waiting)
        ->and(($this->sortOrders)())->toBe($expected)
        ->and($this->session->refresh()->queue_version)->toBe(5);
    foreach ($rows as $number => $row) {
        $events = $row->events()->get();
        if (! array_key_exists($number, $shifted)) {
            expect($events)->toHaveCount(0);

            continue;
        }
        expect($events)->toHaveCount(1);
        $event = $events->sole();
        expect($event->event_type->value)->toBe('reordered')
            ->and($event->from_status)->toBeNull()->and($event->to_status)->toBeNull()
            ->and($event->from_sort_order)->toBe($number)->and($event->to_sort_order)->toBe($shifted[$number])
            ->and($event->actor_user_id)->toBe($this->staff->id)
            ->and($event->reason)->toBe('Pasien nomor 6 dipulihkan ke antrean.');
    }
    $targetEvent = $target->events()->sole();
    expect($targetEvent->event_type->value)->toBe('status_changed')->and($targetEvent->from_status)->toBe(AppointmentStatus::NoShow);
    $this->assertDatabaseCount('appointment_events', 1 + count($shifted));
})->with([
    'setelah nomor 2, pasien semula di belakang' => [6, 2, [1 => 1, 2 => 2, 3 => 4, 4 => 5, 5 => 6, 6 => 3], [3 => 4, 4 => 5, 5 => 6]],
    'setelah nomor 4, pasien semula di depan' => [0, 4, [1 => 1, 2 => 2, 3 => 3, 4 => 4, 5 => 6, 6 => 5], [5 => 6]],
    'setelah nomor 1' => [3, 1, [1 => 1, 2 => 3, 3 => 4, 4 => 5, 5 => 6, 6 => 2], [2 => 3, 3 => 4, 4 => 5, 5 => 6]],
]);

it('QUEUE-08: posisi setelah baris paling belakang tidak menggeser siapa pun', function () {
    $last = ($this->makeRow)(AppointmentStatus::Waiting, 1, 7);
    $target = ($this->makeRow)(AppointmentStatus::Late, 2, 1);

    app(RestoreAppointmentToQueue::class)->handle($target, $this->staff, $last->id);

    expect(($this->sortOrders)())->toBe([1 => 7, 2 => 8]);
    $this->assertDatabaseCount('appointment_events', 1);
});

it('QUEUE-08, D-152: posisi sesudah pasien yang sedang diperiksa sah dan pemeriksaan tidak tergantikan', function () {
    $serving = ($this->makeRow)(AppointmentStatus::InService, 1, 1, 'Sedang Diperiksa');
    $this->session->update(['current_appointment_id' => $serving->id]);
    $target = ($this->makeRow)(AppointmentStatus::NoShow, 2, 2);

    app(RestoreAppointmentToQueue::class)->handle($target, $this->staff, $serving->id);

    expect($target->refresh()->status)->toBe(AppointmentStatus::Waiting)->and($target->sort_order)->toBe(2)
        ->and($serving->refresh()->status)->toBe(AppointmentStatus::InService)
        ->and($this->session->refresh()->current_appointment_id)->toBe($serving->id);
});

// D-639, D-640 (domains/05-queue/spec.md §Tidak Hadir dan pemulihan): menggantikan harapan lama "pulihkan tidak mengubah pemakaian kuota"
// (2 sebelum dan sesudah); Tidak Hadir tidak memakai kuota, jadi memulihkannya mengambil satu tempat (1 menjadi 2).
it('domains/04-booking/spec.md §4.3 butir 5, QUEUE-08, D-639: pulihkan dari Tidak Hadir mengambil kembali satu tempat kuota', function () {
    $this->session->update(['capacity' => 5]);
    ($this->makeRow)(AppointmentStatus::Waiting, 1);
    $target = ($this->makeRow)(AppointmentStatus::NoShow, 2);
    $count = fn (): int => Appointment::query()->consumingCapacity()->where('appointment_session_id', $this->session->id)->count();
    expect($count())->toBe(1);

    app(RestoreAppointmentToQueue::class)->handle($target, $this->staff);

    expect($count())->toBe(2);
});

it('D-640: pulihkan dari Terlambat tidak mengubah pemakaian kuota dan tidak pernah ditanya walau sesi penuh', function () {
    $this->session->update(['capacity' => 2]);
    ($this->makeRow)(AppointmentStatus::Waiting, 1);
    $target = ($this->makeRow)(AppointmentStatus::Late, 2);
    $count = fn (): int => Appointment::query()->consumingCapacity()->where('appointment_session_id', $this->session->id)->count();
    expect($count())->toBe(2);

    app(RestoreAppointmentToQueue::class)->handle($target, $this->staff);

    expect($count())->toBe(2)->and($target->refresh()->status)->toBe(AppointmentStatus::Waiting);
});

it('D-640: sesi sudah penuh tanpa konfirmasi ditolak 422 kunci confirm_full_session dengan nama pasien dan tanpa efek samping', function () {
    $this->session->update(['capacity' => 2]);
    ($this->makeRow)(AppointmentStatus::Waiting, 1, 1, 'Pasien Pertama', null, '2036-11-10 01:05:00');
    ($this->makeRow)(AppointmentStatus::Registered, 2);
    $target = ($this->makeRow)(AppointmentStatus::NoShow, 3, 3, 'Budi');
    $before = $target->refresh()->getRawOriginal();

    try {
        app(RestoreAppointmentToQueue::class)->handle($target, $this->staff);
        $this->fail('Sesi penuh tanpa konfirmasi harus ditolak.');
    } catch (ValidationException $exception) {
        expect($exception->status)->toBe(422)->and($exception->errors())->toBe([
            'confirm_full_session' => ['Kuota sesi ini sudah penuh. Konfirmasi untuk tetap memulihkan Budi ke antrean.'],
        ]);
    }

    expect($target->refresh()->getRawOriginal())->toBe($before)->and($this->session->refresh()->queue_version)->toBe(4);
    $this->assertDatabaseCount('appointment_events', 0);
});

it('D-640: sesi penuh dengan konfirmasi dipulihkan ke Menunggu dan kuota boleh terlewati', function () {
    $this->session->update(['capacity' => 2]);
    ($this->makeRow)(AppointmentStatus::Waiting, 1, 1, 'Pasien Pertama', null, '2036-11-10 01:05:00');
    ($this->makeRow)(AppointmentStatus::Registered, 2);
    $target = ($this->makeRow)(AppointmentStatus::NoShow, 3, 3, 'Budi');

    app(RestoreAppointmentToQueue::class)->handle($target, $this->staff, null, true);

    expect($target->refresh()->status)->toBe(AppointmentStatus::Waiting)->and($this->session->refresh()->queue_version)->toBe(5)
        ->and(Appointment::query()->consumingCapacity()->where('appointment_session_id', $this->session->id)->count())->toBe(3);
    $this->assertDatabaseCount('appointment_events', 1);
});

it('D-640: sesi belum penuh dipulihkan langsung tanpa konfirmasi, tepat satu tempat tersisa tidak ditanya', function () {
    $this->session->update(['capacity' => 3]);
    ($this->makeRow)(AppointmentStatus::Waiting, 1, 1, 'Pasien Pertama', null, '2036-11-10 01:05:00');
    ($this->makeRow)(AppointmentStatus::Registered, 2);
    $target = ($this->makeRow)(AppointmentStatus::NoShow, 3);

    app(RestoreAppointmentToQueue::class)->handle($target, $this->staff);

    expect($target->refresh()->status)->toBe(AppointmentStatus::Waiting);
});

it('D-640: sesi penuh dihitung dari pemakai kuota sehingga Dibatalkan, Ditolak, dan Tidak Hadir lain tidak ikut', function () {
    $this->session->update(['capacity' => 2]);
    ($this->makeRow)(AppointmentStatus::Waiting, 1, 1, 'Pasien Pertama', null, '2036-11-10 01:05:00');
    ($this->makeRow)(AppointmentStatus::Cancelled, 2, 2, 'Pasien Batal');
    ($this->makeRow)(AppointmentStatus::Rejected, 3, 3, 'Pasien Ditolak');
    ($this->makeRow)(AppointmentStatus::NoShow, 4, 4, 'Tidak Hadir Lain');
    $target = ($this->makeRow)(AppointmentStatus::NoShow, 5, 5);

    app(RestoreAppointmentToQueue::class)->handle($target, $this->staff);

    expect($target->refresh()->status)->toBe(AppointmentStatus::Waiting);
});

it('D-640, D-631: pemeriksaan irisan jam mendahului sesi penuh sehingga bentrok tetap muncul walau confirm_full_session true', function (bool $confirm) {
    $this->session->update(['capacity' => 1]);
    ($this->makeRow)(AppointmentStatus::Waiting, 1, 1, 'Pasien Pertama', null, '2036-11-10 01:05:00');
    $target = ($this->makeRow)(AppointmentStatus::NoShow, 2, 2, 'Budi');
    $other = AppointmentSession::factory()->create(['starts_at' => '2036-11-10 01:30:00', 'ends_at' => '2036-11-10 02:30:00']);
    Appointment::factory()->create(['patient_id' => $target->patient_id, 'appointment_session_id' => $other->id, 'status' => AppointmentStatus::Registered]);

    try {
        app(RestoreAppointmentToQueue::class)->handle($target, $this->staff, null, $confirm);
        $this->fail('Bentrok jam harus ditolak.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('status')->not->toHaveKey('confirm_full_session');
        expect($exception->errors()['status'][0])->toStartWith('Budi sudah punya pendaftaran lain di jam yang sama');
    }

    expect($target->refresh()->status)->toBe(AppointmentStatus::NoShow)->and($this->session->refresh()->queue_version)->toBe(4);
    $this->assertDatabaseCount('appointment_events', 0);
})->with(['tanpa konfirmasi' => [false], 'dengan konfirmasi' => [true]]);

it('D-640: konfirmasi pada sesi belum penuh tidak mengubah apa pun dan pemulihan tetap berhasil', function () {
    $this->session->update(['capacity' => 5]);
    $target = ($this->makeRow)(AppointmentStatus::NoShow, 1);

    app(RestoreAppointmentToQueue::class)->handle($target, $this->staff, null, true);

    expect($target->refresh()->status)->toBe(AppointmentStatus::Waiting);
});

it('QUEUE-04, D-48: pulihkan dari status selain late/no_show ditolak 422 tanpa efek samping', function (AppointmentStatus $status) {
    $target = ($this->makeRow)($status, 1);
    $before = $target->refresh()->getRawOriginal();

    try {
        app(RestoreAppointmentToQueue::class)->handle($target, $this->staff);
        $this->fail('Transisi ilegal harus ditolak.');
    } catch (ValidationException $exception) {
        expect($exception->status)->toBe(422)->and($exception->errors())->toBe([
            'status' => [sprintf('Status pendaftaran tidak dapat diubah dari "%s" ke "Menunggu".', $status->label())],
        ]);
    }

    expect($target->refresh()->getRawOriginal())->toBe($before)->and($this->session->refresh()->queue_version)->toBe(4);
    $this->assertDatabaseCount('appointment_events', 0);
})->with([
    AppointmentStatus::PendingApproval, AppointmentStatus::Rejected, AppointmentStatus::Registered, AppointmentStatus::Waiting,
    AppointmentStatus::InService, AppointmentStatus::Completed, AppointmentStatus::Cancelled,
]);

it('D-152: anchor tidak valid ditolak 422 key after_appointment_id tanpa efek samping', function (string $case) {
    $target = ($this->makeRow)(AppointmentStatus::NoShow, 1, 1);
    $otherSession = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'starts_at' => '2036-11-10 03:00:00', 'ends_at' => '2036-11-10 04:00:00',
    ]);
    $anchorId = match ($case) {
        'dirinya sendiri' => $target->id,
        'ID tidak ada' => $target->id + 1000,
        'sesi lain' => ($this->makeRow)(AppointmentStatus::Waiting, 1, 1, 'Pasien Sesi Lain', $otherSession)->id,
        'completed' => ($this->makeRow)(AppointmentStatus::Completed, 2, 2)->id,
        'no_show lain' => ($this->makeRow)(AppointmentStatus::NoShow, 2, 2)->id,
        'cancelled' => ($this->makeRow)(AppointmentStatus::Cancelled, 2, 2)->id,
        'pending_approval' => ($this->makeRow)(AppointmentStatus::PendingApproval, 2, 2)->id,
    };
    $before = Appointment::query()->orderBy('id')->get()->map->getRawOriginal()->all();

    try {
        app(RestoreAppointmentToQueue::class)->handle($target, $this->staff, $anchorId);
        $this->fail('Anchor tidak valid harus ditolak.');
    } catch (ValidationException $exception) {
        expect($exception->status)->toBe(422)->and($exception->errors())->toBe([
            'after_appointment_id' => ['Pilih pasien lain yang masih ada di antrean sesi ini.'],
        ]);
    }

    expect(Appointment::query()->orderBy('id')->get()->map->getRawOriginal()->all())->toBe($before)
        ->and($this->session->refresh()->queue_version)->toBe(4);
    $this->assertDatabaseCount('appointment_events', 0);
})->with(['dirinya sendiri', 'ID tidak ada', 'sesi lain', 'completed', 'no_show lain', 'cancelled', 'pending_approval']);

it('QUEUE-04, D-147: model basi dibaca ulang setelah kunci sehingga pulihkan ganda ditolak', function () {
    $target = ($this->makeRow)(AppointmentStatus::NoShow, 1);
    $stale = Appointment::query()->findOrFail($target->id);
    app(RestoreAppointmentToQueue::class)->handle($target, $this->staff);

    expect(fn () => app(RestoreAppointmentToQueue::class)->handle($stale, $this->staff))->toThrow(ValidationException::class);
    expect($this->session->refresh()->queue_version)->toBe(5);
    $this->assertDatabaseCount('appointment_events', 1);
});

it('QUEUE-08, D-152: route pulihkan tanpa body menaruh di paling akhir dengan toast', function () {
    ($this->makeRow)(AppointmentStatus::Waiting, 1, 1);
    $target = ($this->makeRow)(AppointmentStatus::NoShow, 2, 2);
    $this->actingAs($this->staff)->from('/staff/queue?session_id='.$this->session->id)
        ->post(route('staff.appointments.restore', $target), ['status' => 'completed', 'queue_number' => 99])
        ->assertRedirect('/staff/queue?session_id='.$this->session->id)->assertSessionHasNoErrors();

    expect($target->refresh()->status)->toBe(AppointmentStatus::Waiting)->and($target->sort_order)->toBe(3)->and($target->queue_number)->toBe(2);
    $this->get('/staff/queue')->assertInertia(fn (Assert $page) => $page
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Pasien Nadia Putri (nomor 2) dikembalikan ke antrean.']));
});

it('QUEUE-08, D-152: route pulihkan dengan after_appointment_id null atau ID sah', function () {
    $first = ($this->makeRow)(AppointmentStatus::Waiting, 1, 1);
    ($this->makeRow)(AppointmentStatus::Waiting, 2, 2);
    $target = ($this->makeRow)(AppointmentStatus::Late, 3, 3);
    $this->actingAs($this->staff)->post(route('staff.appointments.restore', $target), ['after_appointment_id' => $first->id])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(($this->sortOrders)())->toBe([1 => 1, 2 => 3, 3 => 2]);

    $again = ($this->makeRow)(AppointmentStatus::NoShow, 4, 4);
    $this->post(route('staff.appointments.restore', $again), ['after_appointment_id' => null])->assertRedirect()->assertSessionHasNoErrors();
    expect($again->refresh()->sort_order)->toBe(5);
});

it('D-152: route pulihkan menolak after_appointment_id bukan angka (422) dan anchor tidak valid (422) tanpa perubahan', function (mixed $value) {
    $target = ($this->makeRow)(AppointmentStatus::NoShow, 1);
    $this->actingAs($this->staff)->postJson(route('staff.appointments.restore', $target), ['after_appointment_id' => $value === 'self' ? $target->id : $value])
        ->assertUnprocessable()->assertJsonValidationErrors('after_appointment_id');
    expect($target->refresh()->status)->toBe(AppointmentStatus::NoShow)->and($this->session->refresh()->queue_version)->toBe(4);
    $this->assertDatabaseCount('appointment_events', 0);
})->with(['teks' => ['abc'], 'pecahan' => [1.5], 'dirinya sendiri' => ['self'], 'tidak ada' => [999999]]);

it('D-48, D-152: pulihkan dari status ilegal lewat HTTP memberi 422 key status', function (AppointmentStatus $status) {
    $target = ($this->makeRow)($status, 1);
    $this->actingAs($this->staff)->postJson(route('staff.appointments.restore', $target))->assertUnprocessable()->assertJsonValidationErrors('status');
    expect($target->refresh()->status)->toBe($status)->and($this->session->refresh()->queue_version)->toBe(4);
    $this->assertDatabaseCount('appointment_events', 0);
})->with([AppointmentStatus::Registered, AppointmentStatus::Waiting, AppointmentStatus::InService, AppointmentStatus::Cancelled]);

it('D-148, D-152: tanpa login diarahkan ke login dan tanpa queue.manage 403 tanpa perubahan', function () {
    $target = ($this->makeRow)(AppointmentStatus::NoShow, 1);
    $this->post(route('staff.appointments.restore', $target))->assertRedirect(route('login'));

    $outsider = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->actingAs($outsider)->postJson(route('staff.appointments.restore', $target))->assertForbidden();
    expect($target->refresh()->status)->toBe(AppointmentStatus::NoShow);
});

it('D-640: route pulihkan saat sesi penuh tanpa konfirmasi 422 kunci confirm_full_session, dengan konfirmasi true berhasil', function () {
    $this->session->update(['capacity' => 1]);
    ($this->makeRow)(AppointmentStatus::Waiting, 1, 1, 'Pasien Pertama', null, '2036-11-10 01:05:00');
    $target = ($this->makeRow)(AppointmentStatus::NoShow, 2, 2, 'Budi');
    $this->actingAs($this->staff);

    $this->postJson(route('staff.appointments.restore', $target), ['after_appointment_id' => null])
        ->assertUnprocessable()->assertJsonValidationErrors(['confirm_full_session' => 'Kuota sesi ini sudah penuh. Konfirmasi untuk tetap memulihkan Budi ke antrean.']);
    $this->postJson(route('staff.appointments.restore', $target), ['confirm_full_session' => false])
        ->assertUnprocessable()->assertJsonValidationErrors('confirm_full_session');
    expect($target->refresh()->status)->toBe(AppointmentStatus::NoShow)->and($this->session->refresh()->queue_version)->toBe(4);
    $this->assertDatabaseCount('appointment_events', 0);

    $this->post(route('staff.appointments.restore', $target), ['confirm_full_session' => true])->assertRedirect()->assertSessionHasNoErrors();

    expect($target->refresh()->status)->toBe(AppointmentStatus::Waiting)->and($target->sort_order)->toBe(3);
});

it('D-640: route pulihkan dengan confirm_full_session true dan posisi pilihan menyisipkan setelah pasien itu', function () {
    $this->session->update(['capacity' => 2]);
    $first = ($this->makeRow)(AppointmentStatus::Waiting, 1, 1, 'Pasien Pertama', null, '2036-11-10 01:05:00');
    ($this->makeRow)(AppointmentStatus::Registered, 2);
    $target = ($this->makeRow)(AppointmentStatus::NoShow, 3, 3, 'Budi');

    $this->actingAs($this->staff)->post(route('staff.appointments.restore', $target), ['after_appointment_id' => $first->id, 'confirm_full_session' => true])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(($this->sortOrders)())->toBe([1 => 1, 2 => 3, 3 => 2]);
});

it('D-640: route pulihkan menolak confirm_full_session bukan boolean (422) tanpa perubahan', function (mixed $value) {
    $target = ($this->makeRow)(AppointmentStatus::NoShow, 1);

    $this->actingAs($this->staff)->postJson(route('staff.appointments.restore', $target), ['confirm_full_session' => $value])
        ->assertUnprocessable()->assertJsonValidationErrors('confirm_full_session');

    expect($target->refresh()->status)->toBe(AppointmentStatus::NoShow)->and($this->session->refresh()->queue_version)->toBe(4);
    $this->assertDatabaseCount('appointment_events', 0);
})->with(['teks' => ['abc'], 'angka' => [7], 'larik' => [[1]]]);
