<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\User;
use Spatie\Permission\PermissionRegistrar;

// 03-system-design §2.2 "Kontrak kalender dashboard asisten": route JSON detail dan riwayat, D-311.
beforeEach(function () {
    $this->withoutVite();
    $this->doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->doctorUser->doctor()->sole();
    $this->branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->appointment = Appointment::factory()->registered()->for($this->session, 'session')->create();
    $this->assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
});

it('D-311: nama dan path route detail serta riwayat persis kontrak', function () {
    expect(route('staff.calendar.appointments.show', $this->appointment, absolute: false))->toBe('/staff/calendar/appointments/'.$this->appointment->id)
        ->and(route('staff.calendar.appointments.visit-history', $this->appointment, absolute: false))->toBe('/staff/calendar/appointments/'.$this->appointment->id.'/visit-history');
});

it('D-311: tamu diarahkan ke login pada detail dan riwayat', function () {
    $this->get("/staff/calendar/appointments/{$this->appointment->id}")->assertRedirect('/login');
    $this->get("/staff/calendar/appointments/{$this->appointment->id}/visit-history")->assertRedirect('/login');
});

it('D-311: akun tanpa appointments.manage mendapat 403 pada detail dan riwayat', function () {
    $patient = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->actingAs($patient);
    $this->getJson("/staff/calendar/appointments/{$this->appointment->id}")->assertForbidden();
    $this->getJson("/staff/calendar/appointments/{$this->appointment->id}/visit-history")->assertForbidden();
});

it('D-311: pendaftaran di luar scope praktik mendapat 404 pada detail dan riwayat', function () {
    $other = DoctorBranch::factory()->create();
    $foreign = Appointment::factory()->registered()->for(
        AppointmentSession::factory()->create(['doctor_id' => $other->doctor_id, 'branch_id' => $other->branch_id]), 'session')->create();
    $this->actingAs($this->assistant);
    $this->getJson("/staff/calendar/appointments/{$foreign->id}")->assertNotFound();
    $this->getJson("/staff/calendar/appointments/{$foreign->id}/visit-history")->assertNotFound();
});

it('D-311: riwayat menolak 403 akun beriizin appointments.manage tetapi tanpa medical-records.view', function () {
    $assistant = $this->assistant;
    $assistant->revokePermissionTo('medical-records.view');
    $assistant->roles->each(fn ($role) => $role->revokePermissionTo('medical-records.view'));
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->actingAs($assistant->fresh());
    $this->getJson("/staff/calendar/appointments/{$this->appointment->id}")->assertOk();
    $this->getJson("/staff/calendar/appointments/{$this->appointment->id}/visit-history")->assertForbidden();
});

it('D-311: asisten dalam scope membaca detail dan riwayat sebagai JSON tanpa pembungkus data', function () {
    $this->actingAs($this->assistant);
    $this->getJson("/staff/calendar/appointments/{$this->appointment->id}")->assertOk()
        ->assertJsonPath('id', $this->appointment->id)->assertJsonMissingPath('data');
    $this->getJson("/staff/calendar/appointments/{$this->appointment->id}/visit-history")->assertOk()
        ->assertExactJson(['visits' => [], 'total' => 0]);
});
