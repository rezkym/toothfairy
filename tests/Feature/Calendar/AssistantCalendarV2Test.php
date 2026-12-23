<?php

use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Http\Requests\Staff\AssistantCalendarRequest;
use App\Http\Resources\AssistantCalendarResource;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Support\AssistantCalendarData;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;

// domains/08-assistant-calendar/backend.md §5 (props v2) (D-313..D-317, D-323). Harapan diambil dari kontrak, bukan dari kode.
beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:00:00', 'UTC')); // 08.00 WIB
    $this->doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->doctorUser->doctor()->sole();
    $this->doctor->update(['display_name' => 'drg. Rina']);
    $this->branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $this->makeSession = fn (array $attributes = [], ?Doctor $doctor = null, ?Branch $branch = null): AppointmentSession => AppointmentSession::factory()->create([
        'doctor_id' => ($doctor ?? $this->doctor)->id, 'branch_id' => ($branch ?? $this->branch)->id, 'capacity' => 10,
        'starts_at' => '2036-11-10 02:00:00', 'ends_at' => '2036-11-10 03:00:00', ...$attributes,
    ]);
    $this->session = ($this->makeSession)();
    $this->make = fn (AppointmentStatus $status, ?int $sortOrder = 1, ?AppointmentSession $session = null, array $attributes = []): Appointment => Appointment::factory()->registered()
        ->for($session ?? $this->session, 'session')->create(['status' => $status, 'queue_number' => $sortOrder, 'sort_order' => $sortOrder, ...$attributes]);
    $this->pending = fn (array $attributes = [], ?AppointmentSession $session = null): Appointment => Appointment::factory()->pendingApproval()
        ->for($session ?? $this->session, 'session')->create($attributes);
    $this->calendar = fn (string $query = '') => $this->actingAs($this->assistant)->get('/staff/dashboard'.$query)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('staff/assistant-dashboard', false))->inertiaProps();
    $this->sessionOf = fn (array $props, int $id): array => collect($props['calendar']['columns'])->flatMap(fn (array $column): array => $column['sessions'])->firstWhere('id', $id);
    $this->revoke = function (string $permission): void {
        $this->assistant->roles->each(fn ($role) => $role->revokePermissionTo($permission));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assistant = $this->assistant->fresh();
    };
});

it('D-317 (i): kotak berantrean urut sort_order lalu id, nomor tetap queue_number, dengan field v2', function () {
    $patient = Patient::factory()->create(['name' => 'Pasien A']);
    $a = ($this->make)(AppointmentStatus::Registered, 3, null, ['queue_number' => 1, 'patient_id' => $patient->id]);
    $b = ($this->make)(AppointmentStatus::Waiting, 1, null, ['queue_number' => 2]);
    $c = ($this->make)(AppointmentStatus::Late, 2, null, ['queue_number' => 3]);
    $d = ($this->make)(AppointmentStatus::Completed, 2, null, ['queue_number' => 4]); // sort_order sama: urut id
    $boxes = ($this->sessionOf)(($this->calendar)(), $this->session->id)['appointments'];
    expect(array_column($boxes, 'id'))->toBe([$b->id, $c->id, $d->id, $a->id])
        ->and(array_column($boxes, 'queue_number'))->toBe([2, 3, 4, 1])
        ->and(array_column($boxes, 'sort_order'))->toBe([1, 2, 2, 3])
        ->and($boxes[3])->toBe([
            'id' => $a->id, 'is_pending' => false, 'queue_number' => 1, 'sort_order' => 3,
            'patient_name' => 'Pasien A', 'medical_record_number' => $patient->medical_record_number,
            'status' => 'registered', 'status_label' => 'Terdaftar', 'source' => 'offline', 'source_label' => 'Langsung (petugas)', 'source_short_label' => 'Langsung',
            'can_reorder' => true, 'can_reschedule' => true, 'can_drag' => true,
        ]);
});

it('D-316 (3): can_reorder, can_reschedule, can_drag per status', function (AppointmentStatus $status, bool $reorder, bool $reschedule) {
    $appointment = ($this->make)($status, 1);
    $box = ($this->sessionOf)(($this->calendar)(), $this->session->id)['appointments'][0];
    expect($box['id'])->toBe($appointment->id)
        ->and([$box['can_reorder'], $box['can_reschedule'], $box['can_drag']])->toBe([$reorder, $reschedule, $reorder || $reschedule]);
})->with([
    'registered' => [AppointmentStatus::Registered, true, true],
    'late' => [AppointmentStatus::Late, true, true],
    'waiting' => [AppointmentStatus::Waiting, true, false],
    'in_service' => [AppointmentStatus::InService, false, false],
    'completed' => [AppointmentStatus::Completed, false, false],
    'no_show' => [AppointmentStatus::NoShow, false, false],
]);

it('D-316 (3), RescheduleAppointment.php:34-36: pendaftaran dengan pengganti pending_approval tidak bisa dipindah, tetap bisa diurutkan', function () {
    $original = ($this->make)(AppointmentStatus::Registered, 1);
    $free = ($this->make)(AppointmentStatus::Registered, 2);
    $other = ($this->makeSession)(['starts_at' => '2036-11-11 02:00:00', 'ends_at' => '2036-11-11 03:00:00']);
    ($this->pending)(['rescheduled_from_appointment_id' => $original->id, 'patient_id' => $original->patient_id], $other);
    // Pengganti yang sudah ditolak tidak menghalangi.
    Appointment::factory()->for($other, 'session')->create(['status' => AppointmentStatus::Rejected, 'rescheduled_from_appointment_id' => $free->id, 'patient_id' => $free->patient_id]);
    $boxes = collect(($this->sessionOf)(($this->calendar)(), $this->session->id)['appointments'])->keyBy('id');
    expect($boxes[$original->id])->toMatchArray(['can_reorder' => true, 'can_reschedule' => false, 'can_drag' => true])
        ->and($boxes[$free->id])->toMatchArray(['can_reorder' => true, 'can_reschedule' => true, 'can_drag' => true]);
});

it('D-316: tanpa queue.manage kotak dan sesi tidak bisa diurutkan, pindah jadwal tetap boleh', function () {
    ($this->make)(AppointmentStatus::Waiting, 1);
    ($this->make)(AppointmentStatus::Registered, 2);
    ($this->revoke)('queue.manage');
    $session = ($this->sessionOf)(($this->calendar)(), $this->session->id);
    expect($session['can_reorder'])->toBeFalse()
        ->and(array_map(fn (array $box): array => [$box['status'], $box['can_reorder'], $box['can_reschedule'], $box['can_drag']], $session['appointments']))
        ->toBe([['waiting', false, false, false], ['registered', false, true, true]]);
});

it('D-315: pending dikirim di pending_appointments dengan bentuk kontrak, urut created_at lalu id, tidak dihitung', function () {
    $queued = ($this->make)(AppointmentStatus::Registered, 1);
    $patient = Patient::factory()->create(['name' => 'Pasien Baru']);
    $later = ($this->pending)(['created_at' => '2036-11-09 05:00:00']);
    $first = ($this->pending)(['created_at' => '2036-11-09 03:00:00', 'patient_id' => $patient->id]);
    $sameTime = ($this->pending)(['created_at' => '2036-11-09 05:00:00']);
    foreach ([AppointmentStatus::Rejected, AppointmentStatus::Cancelled] as $hidden) {
        Appointment::factory()->for($this->session, 'session')->create(['status' => $hidden]);
    }
    $props = ($this->calendar)();
    $session = ($this->sessionOf)($props, $this->session->id);
    expect(array_column($session['appointments'], 'id'))->toBe([$queued->id])
        ->and(array_column($session['pending_appointments'], 'id'))->toBe([$first->id, $later->id, $sameTime->id])
        ->and($session['pending_appointments'][0])->toBe([
            'id' => $first->id, 'is_pending' => true, 'queue_number' => null,
            'patient_name' => 'Pasien Baru', 'medical_record_number' => $patient->medical_record_number,
            'status' => 'pending_approval', 'status_label' => 'Menunggu Persetujuan', 'source' => 'online', 'source_label' => 'Online', 'source_short_label' => 'Online',
            'submitted_at' => '2036-11-09T03:00:00.000000Z', 'can_approve' => true, 'can_reject' => true, 'can_drag' => false, 'is_reschedule_request' => false,
        ])
        // Pending tidak dihitung "N janji temu"/"Pasien hari ini", tetapi tetap memakai kuota.
        ->and($props['calendar']['appointment_count'])->toBe(1)
        ->and($props['calendar']['columns'][0]['patient_count'])->toBe(1)
        ->and($session['filled_capacity'])->toBe(4);
});

it('D-323: is_reschedule_request menandai pending hasil permintaan ubah jadwal pasien', function () {
    $original = ($this->make)(AppointmentStatus::Registered, 1, ($this->makeSession)(['starts_at' => '2036-11-12 02:00:00', 'ends_at' => '2036-11-12 03:00:00']));
    $request = ($this->pending)(['rescheduled_from_appointment_id' => $original->id, 'patient_id' => $original->patient_id]);
    $plain = ($this->pending)();
    $pending = collect(($this->sessionOf)(($this->calendar)(), $this->session->id)['pending_appointments'])->keyBy('id');
    expect($pending[$request->id]['is_reschedule_request'])->toBeTrue()->and($pending[$plain->id]['is_reschedule_request'])->toBeFalse()
        ->and(array_keys($pending[$request->id]))->not->toContain('rescheduled_from_appointment_id')->not->toContain('reschedule_from');
});

it('D-315: can_approve hanya bila sesi open dan belum selesai; can_reject tetap', function () {
    $closed = ($this->makeSession)(['starts_at' => '2036-11-10 04:00:00', 'ends_at' => '2036-11-10 05:00:00', 'state' => SessionState::Closed]);
    $finished = ($this->makeSession)(['starts_at' => '2036-11-09 23:00:00', 'ends_at' => '2036-11-10 00:30:00']);
    $running = ($this->makeSession)(['starts_at' => '2036-11-10 00:30:00', 'ends_at' => '2036-11-10 02:00:00']);
    foreach ([$this->session, $closed, $finished, $running] as $session) {
        ($this->pending)([], $session);
    }
    $props = ($this->calendar)();
    $flags = fn (AppointmentSession $session): array => [
        ($this->sessionOf)($props, $session->id)['pending_appointments'][0]['can_approve'],
        ($this->sessionOf)($props, $session->id)['pending_appointments'][0]['can_reject'],
    ];
    expect($flags($this->session))->toBe([true, true])->and($flags($running))->toBe([true, true])
        ->and($flags($closed))->toBe([false, true])->and($flags($finished))->toBe([false, true]);
});

it('D-315, D-311 (2): pending dokter atau praktik di luar scope tidak terlihat', function () {
    $foreign = DoctorBranch::factory()->create();
    $foreignSession = AppointmentSession::factory()->create(['doctor_id' => $foreign->doctor_id, 'branch_id' => $foreign->branch_id, 'starts_at' => '2036-11-10 02:00:00', 'ends_at' => '2036-11-10 03:00:00']);
    $foreignPending = ($this->pending)([], $foreignSession);
    $otherBranch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id]); // tanpa penugasan asisten ini
    $unassignedPending = ($this->pending)([], ($this->makeSession)(['starts_at' => '2036-11-10 05:00:00', 'ends_at' => '2036-11-10 06:00:00'], null, $otherBranch));
    $mine = ($this->pending)();
    $json = json_encode(($this->calendar)()['calendar']);
    $ids = collect(json_decode($json, true)['columns'])->flatMap(fn (array $column): array => $column['sessions'])
        ->flatMap(fn (array $session): array => $session['pending_appointments'])->pluck('id')->all();
    expect($ids)->toBe([$mine->id])->and($ids)->not->toContain($foreignPending->id)->not->toContain($unassignedPending->id);
});

it('D-316: move_target tersedia hanya bila open, belum selesai, dan ada sisa kuota; alasan dari lang berurutan', function () {
    $full = ($this->makeSession)(['starts_at' => '2036-11-10 03:00:00', 'ends_at' => '2036-11-10 04:00:00', 'capacity' => 1]);
    ($this->pending)([], $full); // pending memakai kuota
    $closed = ($this->makeSession)(['starts_at' => '2036-11-10 04:00:00', 'ends_at' => '2036-11-10 05:00:00', 'state' => SessionState::Closed, 'capacity' => 0]);
    $finished = ($this->makeSession)(['starts_at' => '2036-11-09 23:00:00', 'ends_at' => '2036-11-10 00:30:00', 'capacity' => 0]);
    $running = ($this->makeSession)(['starts_at' => '2036-11-10 00:30:00', 'ends_at' => '2036-11-10 02:00:00']);
    $props = ($this->calendar)();
    $target = fn (AppointmentSession $session): array => ($this->sessionOf)($props, $session->id)['move_target'];
    expect($target($this->session))->toBe(['available' => true, 'reason' => null])
        ->and($target($running))->toBe(['available' => true, 'reason' => null])
        ->and($target($full))->toBe(['available' => false, 'reason' => 'Kuota penuh.'])
        ->and($target($closed))->toBe(['available' => false, 'reason' => 'Sesi sudah ditutup.'])
        ->and($target($finished))->toBe(['available' => false, 'reason' => 'Sesi sudah selesai.'])
        ->and(($this->sessionOf)($props, $this->session->id)['can_reorder'])->toBeTrue();
});

it('D-266, D-316: dokter murni tidak bisa memindah jadwal (move_target forbidden, can_reschedule false)', function () {
    ($this->make)(AppointmentStatus::Registered, 1);
    $this->actingAs($this->doctorUser);
    $request = AssistantCalendarRequest::create('/staff/dashboard', 'GET');
    $request->setUserResolver(fn () => $this->doctorUser)->setContainer(app())->setRedirector(app('redirect'))->validateResolved();
    $props = (new AssistantCalendarResource(app(AssistantCalendarData::class)->build($this->doctorUser, $request)))->toArray($request);
    $session = ($this->sessionOf)($props, $this->session->id);
    expect($session['move_target'])->toBe(['available' => false, 'reason' => 'Anda tidak punya izin memindah jadwal.'])
        ->and($session['appointments'][0])->toMatchArray(['can_reorder' => true, 'can_reschedule' => false, 'can_drag' => true]);
});

it('R2a T13 (a): move_target hanya data props; server tetap 422 untuk sesi tujuan di luar 12 bulan', function () {
    $appointment = ($this->make)(AppointmentStatus::Registered, 1);
    $far = ($this->makeSession)(['starts_at' => '2038-01-10 02:00:00', 'ends_at' => '2038-01-10 03:00:00']);
    expect(($this->sessionOf)(($this->calendar)('?date=2038-01-10'), $far->id)['move_target'])->toBe(['available' => true, 'reason' => null]);
    $this->actingAs($this->assistant)->postJson(route('staff.appointments.reschedule', $appointment), ['whatsapp_send' => false, 'appointment_session_id' => $far->id, 'reason' => 'Pindah'])
        ->assertUnprocessable()->assertJsonValidationErrors('appointment_session_id');
});

it('D-311 (2): sesi di luar scope tidak pernah menjadi tujuan karena tidak dikirim', function () {
    $foreign = DoctorBranch::factory()->create();
    $foreignSession = AppointmentSession::factory()->create(['doctor_id' => $foreign->doctor_id, 'branch_id' => $foreign->branch_id, 'starts_at' => '2036-11-10 02:00:00', 'ends_at' => '2036-11-10 03:00:00']);
    $ids = collect(($this->calendar)()['calendar']['columns'])->flatMap(fn (array $column): array => $column['sessions'])->pluck('id')->all();
    expect($ids)->toBe([$this->session->id])->and($ids)->not->toContain($foreignSession->id);
});

it('D-313: semua kotak sesi dikirim (tanpa pemotongan +N di server)', function () {
    foreach (range(1, 8) as $order) {
        ($this->make)(AppointmentStatus::Registered, $order);
    }
    foreach (range(1, 3) as $index) {
        ($this->pending)();
    }
    $session = ($this->sessionOf)(($this->calendar)(), $this->session->id);
    expect($session['appointments'])->toHaveCount(8)->and($session['pending_appointments'])->toHaveCount(3);
});

it('D-315: pending di Week view ikut kolom harinya', function () {
    $monday = CarbonImmutable::parse('2036-11-10', 'Asia/Jakarta');
    $wednesday = ($this->makeSession)(['starts_at' => $monday->addDays(2)->setTime(9, 0)->utc(), 'ends_at' => $monday->addDays(2)->setTime(10, 0)->utc()]);
    $pending = ($this->pending)([], $wednesday);
    $columns = ($this->calendar)('?view=week')['calendar']['columns'];
    expect($columns[2]['sessions'][0]['pending_appointments'][0]['id'])->toBe($pending->id)
        ->and($columns[2]['patient_count'])->toBe(0);
});

it('D-315: penugasan asisten dokter kedua ikut membawa pending sesinya', function () {
    $second = User::factory()->doctor()->withCurrentConsent()->create()->doctor()->sole();
    DoctorBranch::factory()->create(['doctor_id' => $second->id, 'branch_id' => $this->branch->id]);
    DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $this->assistant->id, 'doctor_id' => $second->id, 'branch_id' => $this->branch->id, 'status' => 'active', 'configured_at' => now()]);
    $pending = ($this->pending)([], ($this->makeSession)([], $second));
    $props = ($this->calendar)();
    expect($props['calendar']['columns'][1]['sessions'][0]['pending_appointments'][0]['id'])->toBe($pending->id);
});
