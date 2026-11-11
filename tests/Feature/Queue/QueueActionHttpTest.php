<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Consent;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

/**
 * D-148, MT-T5.1-03 bagian A (QUEUE-01/04/10, TC-36, TC-50): route POST aksi antrean memanggil Action D-147.
 */
beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:10:00', 'UTC'));
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00',
    ]);
    $this->makeRow = function (AppointmentStatus $status, int $number, ?int $sortOrder = null, string $name = 'Nadia Putri'): Appointment {
        $appointment = Appointment::factory()->registered()->for(Patient::factory()->state(['name' => $name]))->create([
            'appointment_session_id' => $this->session->id, 'status' => $status, 'queue_number' => $number, 'sort_order' => $sortOrder ?? $number,
        ]);
        if ($status === AppointmentStatus::InService) {
            Visit::factory()->create([
                'appointment_id' => $appointment->id, 'patient_id' => $appointment->patient_id,
                'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'started_at' => now(), 'finished_at' => null,
            ]);
            $this->session->update(['current_appointment_id' => $appointment->id]);
        }

        return $appointment;
    };
});

dataset('aksi antrean HTTP', [
    'check-in' => ['staff.appointments.check-in', AppointmentStatus::Registered, AppointmentStatus::Waiting, 'Pasien Nadia Putri (nomor 4) sudah check-in.'],
    'check-in terlambat' => ['staff.appointments.check-in', AppointmentStatus::Late, AppointmentStatus::Waiting, 'Pasien Nadia Putri (nomor 4) sudah check-in.'],
    'panggil' => ['staff.appointments.call', AppointmentStatus::Waiting, AppointmentStatus::InService, 'Memanggil pasien Nadia Putri (nomor 4).'],
    'selesai' => ['staff.appointments.complete', AppointmentStatus::InService, AppointmentStatus::Completed, 'Pemeriksaan pasien Nadia Putri (nomor 4) selesai.'],
]);

it('QUEUE-01/04/10, D-148: aksi memanggil Action, redirect kembali, dan toast sukses', function (string $routeName, AppointmentStatus $from, AppointmentStatus $to, string $message) {
    $appointment = ($this->makeRow)($from, 4);
    $this->actingAs($this->staff)->from('/staff/queue?session_id='.$this->session->id)->post(route($routeName, $appointment), ['status' => 'completed', 'queue_number' => 99])
        ->assertRedirect('/staff/queue?session_id='.$this->session->id)->assertSessionHasNoErrors();

    expect($appointment->refresh()->status)->toBe($to)->and($appointment->queue_number)->toBe(4)
        ->and($this->session->refresh()->queue_version)->toBe(1);
    $event = AppointmentEvent::query()->sole();
    expect($event->appointment_id)->toBe($appointment->id)->and($event->from_status)->toBe($from)->and($event->to_status)->toBe($to)
        ->and($event->actor_user_id)->toBe($this->staff->id);
    $this->get('/staff/queue')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', ['type' => 'success', 'message' => $message]));
})->with('aksi antrean HTTP');

it('QUEUE-01, D-148: Panggil membuat kunjungan dan pointer, Selesai menutupnya', function () {
    $waiting = ($this->makeRow)(AppointmentStatus::Waiting, 1);
    $this->actingAs($this->staff)->post(route('staff.appointments.call', $waiting))->assertRedirect();
    expect($this->session->refresh()->current_appointment_id)->toBe($waiting->id)
        ->and($waiting->visit()->sole()->finished_at)->toBeNull();
    $this->post(route('staff.appointments.complete', $waiting))->assertRedirect();
    expect($this->session->refresh()->current_appointment_id)->toBeNull()->and($waiting->visit()->sole()->finished_at)->not->toBeNull();
});

it('D-48/147/148: transisi ilegal lewat HTTP memberi 422 key status tanpa perubahan', function (string $routeName, AppointmentStatus $status) {
    $appointment = ($this->makeRow)($status, 1);
    $this->actingAs($this->staff)->postJson(route($routeName, $appointment))->assertUnprocessable()->assertJsonValidationErrors('status');
    expect($appointment->refresh()->status)->toBe($status)->and($this->session->refresh()->queue_version)->toBe(0);
    $this->assertDatabaseCount('appointment_events', 0);
})->with([
    'check-in dari no_show' => ['staff.appointments.check-in', AppointmentStatus::NoShow],
    'check-in dari waiting' => ['staff.appointments.check-in', AppointmentStatus::Waiting],
    'panggil dari registered' => ['staff.appointments.call', AppointmentStatus::Registered],
    'selesai dari waiting' => ['staff.appointments.complete', AppointmentStatus::Waiting],
]);

it('DL-36, D-147/148: Panggil saat masih ada pasien diperiksa memberi 422 dengan pesan nomor pasien itu', function () {
    ($this->makeRow)(AppointmentStatus::InService, 3);
    $waiting = ($this->makeRow)(AppointmentStatus::Waiting, 4);
    $this->actingAs($this->staff)->postJson(route('staff.appointments.call', $waiting))->assertUnprocessable()
        ->assertJsonValidationErrors(['status' => 'Pasien nomor 3 masih diperiksa. Selesaikan pemeriksaan itu sebelum memanggil pasien berikutnya.']);
    expect($waiting->refresh()->status)->toBe(AppointmentStatus::Waiting);
});

it('D-148: aksi tanpa login diarahkan ke login dan tanpa queue.manage 403 termasuk Superadmin', function () {
    $appointment = ($this->makeRow)(AppointmentStatus::Registered, 1);
    $this->post(route('staff.appointments.check-in', $appointment))->assertRedirect(route('login'));

    Role::findByName('superadmin')->revokePermissionTo('queue.manage');
    $admin = User::factory()->withCurrentConsent()->create();
    $admin->assignRole('superadmin');
    $this->actingAs($admin)->postJson(route('staff.appointments.check-in', $appointment))->assertForbidden();
    Role::findByName('doctor')->revokePermissionTo('queue.manage');
    $this->actingAs($this->staff)->postJson(route('staff.queue.call-next', $this->session))->assertForbidden();
    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Registered);
});

it('D-62/64/148: gerbang password dan consent berlaku pada aksi antrean', function (string $gate) {
    $appointment = ($this->makeRow)(AppointmentStatus::Registered, 1);
    if ($gate === 'password') {
        $this->staff->update(['must_change_password' => true]);
    } else {
        Consent::query()->where('user_id', $this->staff->id)->delete();
    }
    $this->actingAs($this->staff)->post(route('staff.appointments.check-in', $appointment))
        ->assertRedirect(route($gate === 'password' ? 'temporary-password.edit' : 'consent.edit'));
    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Registered);
})->with(['password', 'consent']);

it('TC-36, D-90/148: asisten hanya dalam scope; Action dan Panggil berikutnya luar scope 404', function () {
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $otherBranch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id]);
    $foreignSession = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id]);
    $foreign = Appointment::factory()->registered()->create(['appointment_session_id' => $foreignSession->id, 'status' => AppointmentStatus::Waiting]);
    $this->actingAs($assistant)->postJson(route('staff.appointments.call', $foreign))->assertNotFound();
    $this->postJson(route('staff.queue.call-next', $foreignSession))->assertNotFound();
    expect($foreign->refresh()->status)->toBe(AppointmentStatus::Waiting)->and($foreignSession->refresh()->queue_version)->toBe(0);

    $own = ($this->makeRow)(AppointmentStatus::Registered, 1);
    $this->post(route('staff.appointments.check-in', $own))->assertRedirect();
    expect($own->refresh()->status)->toBe(AppointmentStatus::Waiting);
});

it('TC-50, D-148: dokter tanpa asisten check-in, panggil, selesai lewat HTTP di sesinya sendiri', function () {
    $appointment = ($this->makeRow)(AppointmentStatus::Registered, 1);
    $this->actingAs($this->staff);
    $this->post(route('staff.appointments.check-in', $appointment))->assertRedirect();
    $this->post(route('staff.appointments.call', $appointment))->assertRedirect();
    $this->post(route('staff.appointments.complete', $appointment))->assertRedirect();
    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Completed)->and($this->session->refresh()->queue_version)->toBe(3);
});

it('QUEUE-01, D-148: Panggil berikutnya memanggil waiting dengan sort_order terkecil, tie-break id, lalu toast', function () {
    ($this->makeRow)(AppointmentStatus::Registered, 1, 1);
    ($this->makeRow)(AppointmentStatus::Waiting, 5, 9, 'Pasien Terakhir');
    $tieLater = ($this->makeRow)(AppointmentStatus::Waiting, 3, 2, 'Pasien Kedua');
    $first = ($this->makeRow)(AppointmentStatus::Waiting, 2, 2, 'Rina Aulia');
    $tieFirst = ($this->makeRow)(AppointmentStatus::Waiting, 4, 2, 'Pasien Ketiga');
    // Pasien dengan id terkecil pada sort_order terkecil dipilih; tieLater dibuat lebih dulu daripada first.
    $this->actingAs($this->staff)->from('/staff/queue')->post(route('staff.queue.call-next', $this->session))
        ->assertRedirect('/staff/queue')->assertSessionHasNoErrors();

    expect($tieLater->refresh()->status)->toBe(AppointmentStatus::InService)
        ->and($first->refresh()->status)->toBe(AppointmentStatus::Waiting)->and($tieFirst->refresh()->status)->toBe(AppointmentStatus::Waiting)
        ->and($this->session->refresh()->current_appointment_id)->toBe($tieLater->id)->and($this->session->queue_version)->toBe(1)
        ->and($tieLater->visit()->sole()->finished_at)->toBeNull();
    expect(AppointmentEvent::query()->sole()->appointment_id)->toBe($tieLater->id);
    $this->get('/staff/queue')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', ['type' => 'success', 'message' => 'Memanggil pasien Pasien Kedua (nomor 3).']));
});

it('D-148: Panggil berikutnya tanpa pasien menunggu memberi 422 key status tanpa perubahan', function () {
    ($this->makeRow)(AppointmentStatus::Registered, 1);
    $this->actingAs($this->staff)->postJson(route('staff.queue.call-next', $this->session))->assertUnprocessable()
        ->assertJsonValidationErrors(['status' => 'Belum ada pasien yang menunggu di sesi ini.']);
    expect($this->session->refresh()->queue_version)->toBe(0);
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('visits', 0);
});

it('DL-36, D-148: Panggil berikutnya saat masih ada pasien diperiksa memberi 422 dari Action tanpa perubahan', function () {
    ($this->makeRow)(AppointmentStatus::InService, 1);
    $waiting = ($this->makeRow)(AppointmentStatus::Waiting, 2);
    $this->actingAs($this->staff)->postJson(route('staff.queue.call-next', $this->session))->assertUnprocessable()
        ->assertJsonValidationErrors(['status' => 'Pasien nomor 1 masih diperiksa. Selesaikan pemeriksaan itu sebelum memanggil pasien berikutnya.']);
    expect($waiting->refresh()->status)->toBe(AppointmentStatus::Waiting)->and($this->session->refresh()->queue_version)->toBe(0);
});
