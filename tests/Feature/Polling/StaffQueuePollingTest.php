<?php

use App\Actions\Queue\SaveSessionDelay;
use App\Enums\AppointmentStatus;
use App\Enums\AssignmentStatus;
use App\Enums\SessionDelayReason;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Consent;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:20:00', 'UTC'));
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->doctor->update(['display_name' => 'drg. Rina']);
    $this->branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    $this->practice = DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'queue_version' => 7,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00',
    ]);
    $this->queueUrl = '/polling/staff/sessions/'.$this->session->id.'/queue';
    $this->makeSession = fn (array $attributes = []): AppointmentSession => AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'starts_at' => '2036-11-10 03:00:00', 'ends_at' => '2036-11-10 04:00:00', ...$attributes,
    ]);
});

it('LIVE-02, D-148/151/152/153/156: JSON datar persis lima props halaman dengan rekomendasi dan whitelist privasi', function () {
    $patient = Patient::factory()->create(['name' => 'Nadia Putri', 'phone' => '6281234567800', 'nik' => '3201010101019999', 'address' => 'Alamat privat']);
    $rows = [];
    foreach ([
        [AppointmentStatus::Waiting, 2, 1, [false, false, false, true, false]],
        [AppointmentStatus::Registered, 3, 2, [true, false, false, true, false]],
        [AppointmentStatus::InService, 1, 3, [false, false, true, false, false]],
        [AppointmentStatus::Late, 4, 4, [true, false, false, true, true]],
        [AppointmentStatus::Completed, 5, 5, [false, false, false, false, false]],
        [AppointmentStatus::NoShow, 6, 6, [false, false, false, false, true]],
    ] as [$status, $number, $sortOrder, $actions]) {
        $row = Appointment::factory()->registered()->for($patient)->for($this->session, 'session')->create([
            'status' => $status, 'queue_number' => $number, 'sort_order' => $sortOrder,
            'approved_at' => '2036-11-10 00:30:00', 'checked_in_at' => null,
        ]);
        $rows[] = [
            'id' => $row->id, 'queue_number' => $number, 'sort_order' => $sortOrder,
            'patient_name' => 'Nadia Putri', 'medical_record_number' => $patient->medical_record_number,
            'status' => $status->value, 'status_label' => $status->label(),
            'approved_at' => '2036-11-10T00:30:00.000000Z', 'checked_in_at' => null,
            'visit_url' => null,
            'actions' => array_combine(['check_in', 'call', 'complete', 'mark_no_show', 'restore'], $actions),
        ];
    }
    foreach ([AppointmentStatus::PendingApproval, AppointmentStatus::Rejected, AppointmentStatus::Cancelled] as $status) {
        Appointment::factory()->for($this->session, 'session')->create(['status' => $status]);
    }
    $foreign = Appointment::factory()->registered()->for(Patient::factory()->state(['name' => 'Pasien sesi lain privat']))->create();
    $expected = [
        'session' => [
            'id' => $this->session->id, 'doctor_name' => 'drg. Rina', 'branch_name' => 'Cabang Utama', 'branch_timezone' => 'Asia/Jakarta',
            'starts_at' => '2036-11-10T01:00:00.000000Z', 'ends_at' => '2036-11-10T02:00:00.000000Z',
            'state' => 'open', 'state_label' => 'Dibuka', 'queue_version' => 7, 'now_serving_number' => 1,
            'delay' => null, 'can_manage_delay' => true, 'delay_blocked_reason' => null, 'past_hours_unserved_count' => null,
        ],
        'counts' => ['registered' => 1, 'waiting' => 1, 'late' => 1, 'completed' => 1],
        'appointments' => $rows,
        'call_next' => ['enabled' => false, 'reason' => 'Pasien nomor 1 masih diperiksa. Selesaikan pemeriksaan itu sebelum memanggil pasien berikutnya.'],
        'reorder' => ['enabled' => true, 'appointment_ids' => [$rows[0]['id'], $rows[1]['id'], $rows[3]['id']]],
    ];

    $response = $this->actingAs($this->staff)->getJson($this->queueUrl)->assertOk()->assertExactJson($expected)
        ->assertDontSee($patient->phone)->assertDontSee($patient->nik)->assertDontSee('Alamat privat')
        ->assertDontSee($foreign->reference_number)->assertDontSee('Pasien sesi lain privat');
    $props = $this->get('/staff/queue?session_id='.$this->session->id)->assertOk()->inertiaProps();
    expect($response->json())->toEqual(Arr::only($props, ['session', 'counts', 'appointments', 'call_next', 'reorder']));
    expect(route('polling.staff.sessions.queue', $this->session, false))->toBe($this->queueUrl);
    $this->assertDatabaseCount('appointment_events', 0);
});

it('LIVE-02, D-156: sesi kosong dan waiting memakai state panggil serta reorder yang sama dengan halaman', function () {
    $this->actingAs($this->staff)->getJson($this->queueUrl)->assertOk()
        ->assertJsonPath('counts', ['registered' => 0, 'waiting' => 0, 'late' => 0, 'completed' => 0])
        ->assertJsonPath('appointments', [])->assertJsonPath('session.now_serving_number', null)
        ->assertJsonPath('call_next', ['enabled' => false, 'reason' => 'Belum ada pasien yang menunggu di sesi ini.'])
        ->assertJsonPath('reorder', ['enabled' => false, 'appointment_ids' => []]);
    $waiting = Appointment::factory()->registered()->for($this->session, 'session')->create(['status' => AppointmentStatus::Waiting]);
    $this->getJson($this->queueUrl)->assertOk()->assertJsonPath('appointments.0.actions.call', true)
        ->assertJsonPath('appointments.0.id', $waiting->id)->assertJsonPath('call_next', ['enabled' => true, 'reason' => null])
        ->assertJsonPath('reorder', ['enabled' => false, 'appointment_ids' => [$waiting->id]]);
});

it('D-148/156: dokter pemilik asisten terassign dan Superadmin berizin boleh membaca sesi yang terikat route', function () {
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    foreach ([$this->staff, $assistant, $superadmin] as $actor) {
        $this->actingAs($actor)->getJson($this->queueUrl.'?session_id=999999')->assertOk()->assertJsonPath('session.id', $this->session->id);
    }
    $this->doctor->update(['is_active' => false]);
    $this->branch->update(['is_active' => false]);
    $this->practice->update(['is_active' => false]);
    $this->actingAs($superadmin)->getJson($this->queueUrl)->assertOk();
    $this->actingAs($assistant)->getJson($this->queueUrl)->assertNotFound();
    $this->actingAs($this->staff)->getJson($this->queueUrl)->assertNotFound();
});

it('D-90/148/156: praktik cabang dokter nonaktif atau assignment dicabut segera menutup scope sebelum evaluasi', function () {
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    // Assignment aktif lain mempertahankan akses melewati gerbang onboarding saat scope target dicabut.
    $otherPractice = DoctorBranch::factory()->create();
    DoctorAssistantAssignment::factory()->create([
        'assistant_user_id' => $assistant->id, 'doctor_id' => $otherPractice->doctor_id,
        'branch_id' => $otherPractice->branch_id, 'status' => AssignmentStatus::Active, 'configured_at' => now(),
    ]);
    $this->actingAs($assistant)->getJson($this->queueUrl)->assertOk();
    $this->doctor->update(['late_after_minutes' => 5]);
    $appointment = Appointment::factory()->registered()->for($this->session, 'session')->create(['approved_at' => now()->subHour()]);
    $version = $this->session->refresh()->queue_version;
    $events = $appointment->events()->count();
    foreach ([$this->doctor, $this->branch, $this->practice] as $scope) {
        $scope->update(['is_active' => false]);
        $this->getJson($this->queueUrl)->assertNotFound();
        $scope->update(['is_active' => true]);
    }
    foreach ([AssignmentStatus::PendingConfiguration, AssignmentStatus::Revoked] as $status) {
        DoctorAssistantAssignment::query()->where('assistant_user_id', $assistant->id)->where('doctor_id', $this->doctor->id)
            ->update(['status' => $status]);
        if ($status === AssignmentStatus::PendingConfiguration) {
            $this->getJson($this->queueUrl)->assertRedirect();
        } else {
            $this->getJson($this->queueUrl)->assertNotFound();
        }
    }
    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Registered)
        ->and($this->session->refresh()->queue_version)->toBe($version)->and($appointment->events()->count())->toBe($events);
});

it('D-148/156: hanya hari lokal cabang ini atau sesi berjalan dan tanpa cancelled termasuk untuk Superadmin', function () {
    $this->actingAs($this->staff);
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    foreach ([
        ['2036-11-10 03:00:00', '2036-11-10 04:00:00', 'closed', 200],
        ['2036-11-09 17:30:00', '2036-11-09 18:30:00', 'open', 200],
        ['2036-11-09 16:00:00', '2036-11-10 01:30:00', 'open', 200],
        ['2036-11-10 18:00:00', '2036-11-10 19:00:00', 'open', 404],
        ['2036-11-09 15:00:00', '2036-11-09 16:00:00', 'open', 404],
        ['2036-11-10 05:00:00', '2036-11-10 06:00:00', 'cancelled', 404],
    ] as [$startsAt, $endsAt, $state, $status]) {
        $session = ($this->makeSession)(['starts_at' => $startsAt, 'ends_at' => $endsAt, 'state' => $state]);
        $this->getJson('/polling/staff/sessions/'.$session->id.'/queue')->assertStatus($status);
        $this->actingAs($superadmin)->getJson('/polling/staff/sessions/'.$session->id.'/queue')->assertStatus($status);
        $this->actingAs($this->staff);
    }
});

it('D-148/156: tanggal opsi memakai zona cabang bukan tanggal UTC', function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 16:30:00', 'UTC'));
    $this->branch->update(['timezone' => 'Asia/Jayapura']);
    $today = ($this->makeSession)(['starts_at' => '2036-11-10 15:00:00', 'ends_at' => '2036-11-10 16:00:00']);
    $tomorrow = ($this->makeSession)(['starts_at' => '2036-11-11 15:00:00', 'ends_at' => '2036-11-11 16:00:00']);
    $this->actingAs($this->staff)->getJson('/polling/staff/sessions/'.$today->id.'/queue')->assertOk();
    $this->getJson('/polling/staff/sessions/'.$tomorrow->id.'/queue')->assertNotFound();
});

it('D-148/156: queue.manage wajib termasuk Superadmin dan appointments.manage tidak menggantikannya', function () {
    foreach (['doctor', 'superadmin', 'admin', 'patient'] as $role) {
        Role::findByName($role)->revokePermissionTo('queue.manage');
        $user = User::factory()->withCurrentConsent()->create()->assignRole($role);
        $this->actingAs($user)->getJson($this->queueUrl)->assertForbidden();
    }
});

it('D-62/64/155/156: tamu dan gerbang global password consent onboarding tetap berlaku', function () {
    $this->get($this->queueUrl)->assertRedirect(route('login'));
    $this->getJson($this->queueUrl)->assertUnauthorized();
    $this->staff->update(['must_change_password' => true]);
    $this->actingAs($this->staff)->getJson($this->queueUrl)->assertRedirect(route('temporary-password.edit'));
    $this->staff->update(['must_change_password' => false]);
    Consent::query()->where('user_id', $this->staff->id)->delete();
    $this->getJson($this->queueUrl)->assertRedirect(route('consent.edit'));
    $assistant = User::factory()->withCurrentConsent()->create()->assignRole('assistant');
    $assignment = DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $assistant->id, 'doctor_id' => $this->doctor->id]);
    $this->actingAs($assistant)->getJson($this->queueUrl)->assertRedirect(route('staff.onboarding.show', $assignment));
});

it('QUEUE-06, D-150/156: evaluasi late mengikuti batas dan approval terbaru hanya sesi terkait lalu refresh versi secara idempoten', function () {
    $this->doctor->update(['late_after_minutes' => 15]);
    $late = Appointment::factory()->registered()->for($this->session, 'session')->create(['approved_at' => '2036-11-10 00:30:00']);
    $recent = Appointment::factory()->registered()->for($this->session, 'session')->create([
        'approved_at' => '2036-11-10 01:10:00', 'queue_number' => 2, 'sort_order' => 2,
    ]);
    $otherSession = ($this->makeSession)(['starts_at' => '2036-11-10 00:00:00', 'ends_at' => '2036-11-10 02:00:00']);
    $other = Appointment::factory()->registered()->for($otherSession, 'session')->create(['approved_at' => '2036-11-09 20:00:00']);
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:15:00', 'UTC'));
    $this->actingAs($this->staff)->getJson($this->queueUrl)->assertOk()->assertJsonPath('session.queue_version', 7)
        ->assertJsonPath('counts.registered', 2)->assertJsonPath('counts.late', 0);
    $this->travel(1)->seconds();
    $this->getJson($this->queueUrl)->assertOk()->assertJsonPath('session.queue_version', 8)
        ->assertJsonPath('counts.registered', 1)->assertJsonPath('counts.late', 1)
        ->assertJsonPath('appointments.0.status', 'late')->assertJsonPath('appointments.0.status_label', 'Terlambat')
        ->assertJsonPath('appointments.0.actions.mark_no_show', true);
    $this->getJson($this->queueUrl)->assertOk()->assertJsonPath('session.queue_version', 8);
    expect($late->refresh()->status)->toBe(AppointmentStatus::Late)
        ->and($recent->refresh()->status)->toBe(AppointmentStatus::Registered)
        ->and($other->refresh()->status)->toBe(AppointmentStatus::Registered)->and($otherSession->refresh()->queue_version)->toBe(0);
    $this->assertDatabaseCount('appointment_events', 1);
    $this->assertDatabaseHas('appointment_events', ['appointment_id' => $late->id, 'from_status' => 'registered', 'to_status' => 'late', 'actor_user_id' => null]);
});

it('DL-33, D-155/156: antrean membatasi 120 request lalu 429 Retry-After dan pulih detik ke-60', function () {
    $this->actingAs($this->staff);
    expect(config('clinic.polling_requests_per_minute'))->toBe(120);
    for ($attempt = 0; $attempt < 120; $attempt++) {
        $this->getJson($this->queueUrl)->assertOk();
    }
    $this->getJson($this->queueUrl)->assertTooManyRequests()->assertHeader('Retry-After', '60');
    $this->travel(60)->seconds();
    $this->getJson($this->queueUrl)->assertOk();
});

it('D-155/156: bucket bersama summary antrean notifikasi lintas sesi IP dan sesi login tetapi akun lain terpisah', function () {
    config(['clinic.polling_requests_per_minute' => 3]);
    $otherSession = ($this->makeSession)();
    $this->actingAs($this->staff)->getJson('/polling/sessions/'.$this->session->id.'/summary')->assertOk();
    $this->getJson($this->queueUrl)->assertOk();
    $this->getJson('/polling/notifications/unread-count')->assertOk();
    session()->regenerate();
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.45'])->getJson('/polling/staff/sessions/'.$otherSession->id.'/queue')->assertTooManyRequests();
    $this->getJson('/polling/sessions/'.$otherSession->id.'/summary')->assertTooManyRequests();
    $other = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->actingAs($other)->getJson($this->queueUrl)->assertOk();
});

/*
| Jadwal mundur di polling petugas (domains/05-queue/backend.md §5 Antrean petugas, domains/05-queue/spec.md §Jadwal mundur di antrean):
| key `session` membawa `delay`, `can_manage_delay`, dan `delay_blocked_reason`, sama dengan halaman; tetap lima key.
*/
it('domains/05-queue/backend.md §5: jadwal mundur aktif dibawa polling petugas dengan menit, alasan, catatan, pelaku, dan jam, sama dengan halaman', function () {
    Appointment::factory()->registered()->for($this->session, 'session')->create(['status' => AppointmentStatus::Waiting]);
    app(SaveSessionDelay::class)->handle($this->session, [
        'minutes' => 40, 'reason' => SessionDelayReason::Other, 'note' => 'Listrik padam', 'apply_to_following' => false,
    ], $this->staff);

    $response = $this->actingAs($this->staff)->getJson($this->queueUrl)->assertOk()->assertJsonCount(5)
        ->assertJsonPath('session.delay', [
            'minutes' => 40, 'reason' => 'other', 'reason_label' => 'Lainnya', 'note' => 'Listrik padam',
            'set_by_name' => $this->staff->name, 'set_at' => '2036-11-10T01:20:00.000000Z',
        ])->assertJsonPath('session.can_manage_delay', true)->assertJsonPath('session.delay_blocked_reason', null)
        ->assertJsonPath('session.queue_version', 8);
    $props = $this->get('/staff/queue?session_id='.$this->session->id)->assertOk()->inertiaProps();
    expect($response->json('session'))->toEqual($props['session']);
});

it('domains/05-queue/spec.md §Jadwal mundur di antrean: tanpa pasien belum dilayani tanda hilang dan tombol nonaktif dengan keterangan', function () {
    $patient = Appointment::factory()->registered()->for($this->session, 'session')->create();
    app(SaveSessionDelay::class)->handle($this->session, [
        'minutes' => 40, 'reason' => SessionDelayReason::DoctorLate, 'note' => null, 'apply_to_following' => false,
    ], $this->staff);
    Appointment::query()->whereKey($patient->id)->update(['status' => AppointmentStatus::Completed]);

    $this->actingAs($this->staff)->getJson($this->queueUrl)->assertOk()
        ->assertJsonPath('session.delay', null)->assertJsonPath('session.can_manage_delay', true)
        ->assertJsonPath('session.delay_blocked_reason', 'Belum ada pasien di sesi ini.');
});

it('04-security-privacy.md §Polling: jadwal mundur sesi lain tidak ikut di polling sesi ini', function () {
    Appointment::factory()->registered()->for($this->session, 'session')->create();
    $other = ($this->makeSession)();
    Appointment::factory()->registered()->for($other, 'session')->create();
    $installer = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create(['name' => 'Pemasang Sesi Lain']);
    app(SaveSessionDelay::class)->handle($other, [
        'minutes' => 25, 'reason' => SessionDelayReason::Other, 'note' => 'Catatan sesi lain', 'apply_to_following' => false,
    ], $installer);

    $response = $this->actingAs($this->staff)->getJson($this->queueUrl)->assertOk()->assertJsonPath('session.delay', null);

    foreach (['Catatan sesi lain', 'Pemasang Sesi Lain'] as $hidden) {
        expect($response->getContent())->not->toContain($hidden);
    }
});
