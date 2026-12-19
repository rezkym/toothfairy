<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Support\ListPagination;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * D-271, T13.8 (MT-T13.8-01), TC-36: validasi `ids`, izin, dan cakupan kedua endpoint aksi massal
 * (setujui yang dipilih, tandai tidak hadir). Id di luar cakupan dilewati dengan alasan yang sama dengan id yang tidak ada.
 */
dataset('endpoint aksi massal pendaftaran', [
    'setujui yang dipilih' => ['staff.appointments.approve-selected', 'pendingApproval'],
    'tandai tidak hadir' => ['staff.appointments.no-show-selected', 'registered'],
]);

const NOT_FOUND_REASON = 'Pendaftaran tidak ditemukan atau tidak dapat diproses.';

function selectedScope(): array
{
    $branchA = Branch::factory()->create();
    $branchB = Branch::factory()->create();
    $doctorA = Doctor::factory()->create();
    $doctorB = Doctor::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctorA->id, 'branch_id' => $branchA->id]);
    DoctorBranch::factory()->create(['doctor_id' => $doctorB->id, 'branch_id' => $branchB->id]);
    $sessionStart = ['starts_at' => now('UTC')->addDay()->toDateTimeString(), 'ends_at' => now('UTC')->addDay()->addHour()->toDateTimeString()];

    return [
        'adminA' => User::factory()->withCurrentConsent()->adminOf($branchA)->create(),
        'sessionA' => AppointmentSession::factory()->create(['doctor_id' => $doctorA->id, 'branch_id' => $branchA->id, ...$sessionStart]),
        'sessionB' => AppointmentSession::factory()->create(['doctor_id' => $doctorB->id, 'branch_id' => $branchB->id, ...$sessionStart]),
    ];
}

function selectedAppointment(AppointmentSession $session, string $state, string $name = 'Identitas privat'): Appointment
{
    return Appointment::factory()->{$state}()->for(Patient::factory()->state(['name' => $name]))
        ->create(['appointment_session_id' => $session->id]);
}

beforeEach(function () {
    $this->toast = function () {
        $toast = null;
        $this->get(route('staff.approvals.index'))->assertInertia(function (Assert $page) use (&$toast): void {
            $toast = $page->toArray()['flash']['toast'] ?? null;
        });

        return $toast;
    };
});

it('D-271, D-286: ids wajib berupa daftar id unik berisi 1 sampai batas halaman terbesar (MAX_PER_PAGE), tanpa mengubah data', function (string $routeName, string $state, mixed $ids, string $errorKey) {
    $scope = selectedScope();
    $appointment = selectedAppointment($scope['sessionA'], $state);
    $before = $appointment->refresh()->getRawOriginal();
    $payload = $ids === null ? [] : ['ids' => $ids];

    $this->actingAs($scope['adminA'])->from(route('staff.approvals.index'))->post(route($routeName), $payload)
        ->assertRedirect(route('staff.approvals.index'))->assertSessionHasErrors($errorKey);

    expect($appointment->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('appointment_events', 0);
})->with('endpoint aksi massal pendaftaran')->with([
    'ids tidak dikirim' => [null, 'ids'],
    'ids kosong' => [[], 'ids'],
    'ids bukan daftar' => ['1,2', 'ids'],
    'id bukan bilangan bulat' => [['abc'], 'ids.0'],
    'id ganda' => [[5, 5], 'ids.0'],
    'di atas batas halaman terbesar' => [range(1, ListPagination::MAX_PER_PAGE + 1), 'ids'],
]);

it('D-286: tepat MAX_PER_PAGE (50) id diterima validasi; satu halaman terbesar daftar bisa dipilih seluruhnya', function (string $routeName, string $state) {
    $scope = selectedScope();
    $appointment = selectedAppointment($scope['sessionA'], $state);
    $before = $appointment->refresh()->getRawOriginal();
    $ids = range($appointment->id + 1000, $appointment->id + 1000 + ListPagination::MAX_PER_PAGE - 1); // id yang tidak ada dilewati, bukan galat

    expect($ids)->toHaveCount(ListPagination::MAX_PER_PAGE);
    $this->actingAs($scope['adminA'])->from(route('staff.approvals.index'))->post(route($routeName), ['ids' => $ids, 'whatsapp_send' => false])
        ->assertRedirect(route('staff.approvals.index'))->assertSessionHasNoErrors();

    expect($appointment->refresh()->getRawOriginal())->toBe($before);
})->with('endpoint aksi massal pendaftaran');

it('TC-36, D-271: tamu diarahkan ke login dan akun tanpa izin ditolak 403, tanpa mengubah data', function (string $routeName, string $state) {
    $scope = selectedScope();
    $appointment = selectedAppointment($scope['sessionA'], $state);
    $before = $appointment->refresh()->getRawOriginal();
    $patientAccount = User::factory()->withCurrentConsent()->patientWithSelfProfile()->create();

    $this->post(route($routeName), ['ids' => [$appointment->id]])->assertRedirect(route('login'));
    $this->actingAs($patientAccount)->post(route($routeName), ['ids' => [$appointment->id]])->assertForbidden();

    expect($appointment->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('appointment_events', 0);
})->with('endpoint aksi massal pendaftaran');

it('TC-36, D-271: id praktik lain dan id yang tidak ada dilewati dengan alasan yang sama, tanpa membocorkan identitas', function (string $routeName, string $state) {
    $scope = selectedScope();
    $foreign = selectedAppointment($scope['sessionB'], $state, 'Identitas privat');
    $before = $foreign->refresh()->getRawOriginal();

    $this->actingAs($scope['adminA'])->from(route('staff.approvals.index'))->post(route($routeName), ['ids' => [$foreign->id], 'whatsapp_send' => false])
        ->assertRedirect(route('staff.approvals.index'))->assertSessionHasNoErrors();
    $foreignToast = ($this->toast)();
    $this->from(route('staff.approvals.index'))->post(route($routeName), ['ids' => [$foreign->id + 1000], 'whatsapp_send' => false])->assertSessionHasNoErrors();
    $missingToast = ($this->toast)();

    expect($foreignToast)->toBe($missingToast)->and($foreignToast['type'])->toBe('warning')
        ->and($foreignToast['message'])->toContain(NOT_FOUND_REASON.' (1)')->not->toContain('Identitas privat')
        ->and($foreign->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('appointment_events', 0);
})->with('endpoint aksi massal pendaftaran');

it('TC-36, D-271: id praktik lain tidak menghalangi baris sendiri yang sah', function (string $routeName, string $state) {
    $scope = selectedScope();
    $own = selectedAppointment($scope['sessionA'], $state);
    $foreign = selectedAppointment($scope['sessionB'], $state);
    $this->travelTo($scope['sessionA']->starts_at); // D-635: aksi antrean hanya pada hari sesi; harapan tidak berubah.

    $this->actingAs($scope['adminA'])->from(route('staff.approvals.index'))->post(route($routeName), ['ids' => [$foreign->id, $own->id], 'whatsapp_send' => false])
        ->assertSessionHasNoErrors();

    expect($own->refresh()->status)->not->toBe($foreign->refresh()->status);
    $this->assertDatabaseCount('appointment_events', 1);
    expect(($this->toast)()['message'])->toContain('1 dilewati')->toContain(NOT_FOUND_REASON.' (1)');
})->with('endpoint aksi massal pendaftaran');
