<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Consent;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

/**
 * D-148, MT-T5.1-03 bagian A (QUEUE-01, QUEUE-03 sisi petugas, TC-36, DL-32): data halaman `staff/queue/show`.
 * Sejak bagian B (D-149) halaman .tsx ada: `withoutVite()` dan `component(..., false)` dilepas.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:10:00', 'UTC'));
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->doctor->update(['display_name' => 'drg. Rina']);
    $this->branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    // 2036-11-10 08:00-09:00 WIB = 01:00-02:00 UTC: sedang berjalan pada 01:10 UTC.
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00',
    ]);
    $this->makeSession = fn (string $startsAt, string $endsAt, array $attributes = []): AppointmentSession => AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'starts_at' => $startsAt, 'ends_at' => $endsAt, ...$attributes,
    ]);
    $this->makeRow = fn (AppointmentStatus $status, int $number, ?int $sortOrder = null, array $attributes = []): Appointment => Appointment::factory()->registered()->create([
        'appointment_session_id' => $this->session->id, 'status' => $status, 'queue_number' => $number, 'sort_order' => $sortOrder ?? $number, ...$attributes,
    ]);
});

it('D-148: route GET /staff/queue bernama staff.queue.show dan aksi bernama sesuai kontrak', function () {
    expect(route('staff.queue.show', absolute: false))->toBe('/staff/queue')
        ->and(route('staff.appointments.check-in', 5, false))->toBe('/staff/appointments/5/check-in')
        ->and(route('staff.appointments.call', 5, false))->toBe('/staff/appointments/5/call')
        ->and(route('staff.appointments.complete', 5, false))->toBe('/staff/appointments/5/complete')
        ->and(route('staff.queue.call-next', 5, false))->toBe('/staff/queue/5/call-next');
});

it('D-148: halaman antrean mewajibkan login', function () {
    $this->get('/staff/queue')->assertRedirect(route('login'));
});

it('D-62/64/148: gerbang password dan consent berlaku pada halaman antrean', function (string $gate) {
    if ($gate === 'password') {
        $this->staff->update(['must_change_password' => true]);
    } else {
        Consent::query()->where('user_id', $this->staff->id)->delete();
    }
    $this->actingAs($this->staff)->get('/staff/queue')->assertRedirect(route($gate === 'password' ? 'temporary-password.edit' : 'consent.edit'));
})->with(['password', 'consent']);

it('D-148: permission queue.manage wajib termasuk superadmin dan appointments.manage tidak menggantikannya', function (string $role) {
    Role::findByName($role)->revokePermissionTo('queue.manage');
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole($role);
    $this->actingAs($user)->get('/staff/queue')->assertForbidden();
})->with(['patient', 'admin', 'superadmin', 'doctor']);

it('QUEUE-01, DL-32, D-148: props halaman antrean lengkap, urut sort_order, hanya whitelist', function () {
    $patient = Patient::factory()->create(['name' => 'Nadia Putri', 'nik' => '3201010101010001']);
    $inService = ($this->makeRow)(AppointmentStatus::InService, 1, 3, ['patient_id' => $patient->id, 'approved_at' => '2036-11-10 00:30:00', 'checked_in_at' => '2036-11-10 00:50:00']);
    $waiting = ($this->makeRow)(AppointmentStatus::Waiting, 2, 1, ['checked_in_at' => '2036-11-10 01:00:00']);
    $registered = ($this->makeRow)(AppointmentStatus::Registered, 3, 2, ['approved_at' => '2036-11-10 00:31:00']);
    $late = ($this->makeRow)(AppointmentStatus::Late, 4, 4);
    $completed = ($this->makeRow)(AppointmentStatus::Completed, 5, 5);
    $noShow = ($this->makeRow)(AppointmentStatus::NoShow, 6, 6);
    foreach ([AppointmentStatus::PendingApproval, AppointmentStatus::Rejected, AppointmentStatus::Cancelled] as $index => $hidden) {
        ($this->makeRow)($hidden, 7 + $index, 7 + $index);
    }
    $this->session->update(['current_appointment_id' => $inService->id, 'queue_version' => 9]);
    $row = fn (Appointment $appointment, array $actions): array => [
        'id' => $appointment->id, 'queue_number' => $appointment->queue_number, 'sort_order' => $appointment->sort_order,
        'patient_name' => $appointment->patient->name, 'medical_record_number' => $appointment->patient->medical_record_number,
        'status' => $appointment->status->value, 'status_label' => $appointment->status->label(),
        'approved_at' => $appointment->approved_at?->toISOString(), 'checked_in_at' => $appointment->checked_in_at?->toISOString(),
        'visit_url' => null, 'actions' => $actions,
    ];

    $response = $this->actingAs($this->staff)->get('/staff/queue')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('staff/queue/show')
        ->where('filters', ['session_id' => $this->session->id])
        ->where('session', [
            'id' => $this->session->id, 'doctor_name' => 'drg. Rina', 'branch_name' => 'Cabang Utama', 'branch_timezone' => 'Asia/Jakarta',
            'starts_at' => '2036-11-10T01:00:00.000000Z', 'ends_at' => '2036-11-10T02:00:00.000000Z',
            'state' => 'open', 'state_label' => 'Dibuka', 'queue_version' => 9, 'now_serving_number' => 1,
            'delay' => null, 'can_manage_delay' => true, 'delay_blocked_reason' => null, 'past_hours_unserved_count' => null,
        ])
        ->where('sessions', [[
            'id' => $this->session->id, 'doctor_name' => 'drg. Rina', 'branch_name' => 'Cabang Utama', 'branch_timezone' => 'Asia/Jakarta',
            'starts_at' => '2036-11-10T01:00:00.000000Z', 'ends_at' => '2036-11-10T02:00:00.000000Z',
            'state' => 'open', 'state_label' => 'Dibuka', 'is_running' => true,
        ]])
        ->where('counts', ['registered' => 1, 'waiting' => 1, 'late' => 1, 'completed' => 1])
        ->where('appointments', [
            $row($waiting, ['check_in' => false, 'call' => false, 'complete' => false, 'mark_no_show' => true, 'restore' => false]),
            $row($registered, ['check_in' => true, 'call' => false, 'complete' => false, 'mark_no_show' => true, 'restore' => false]),
            $row($inService, ['check_in' => false, 'call' => false, 'complete' => true, 'mark_no_show' => false, 'restore' => false]),
            $row($late, ['check_in' => true, 'call' => false, 'complete' => false, 'mark_no_show' => true, 'restore' => true]),
            $row($completed, ['check_in' => false, 'call' => false, 'complete' => false, 'mark_no_show' => false, 'restore' => false]),
            $row($noShow, ['check_in' => false, 'call' => false, 'complete' => false, 'mark_no_show' => false, 'restore' => true]),
        ])
        ->where('call_next', ['enabled' => false, 'reason' => 'Pasien nomor 1 masih diperiksa. Selesaikan pemeriksaan itu sebelum memanggil pasien berikutnya.']));
    $response->assertDontSee('3201010101010001')->assertDontSee($registered->reference_number)->assertDontSee($patient->phone ?? 'tidak-ada');
});

it('D-148: tombol Panggil per baris menyala hanya untuk waiting tanpa in_service dan Panggil berikutnya aktif', function () {
    $second = ($this->makeRow)(AppointmentStatus::Waiting, 2, 5);
    $first = ($this->makeRow)(AppointmentStatus::Waiting, 1, 5);
    ($this->makeRow)(AppointmentStatus::Registered, 3, 6);
    $this->actingAs($this->staff)->get('/staff/queue')->assertInertia(fn (Assert $page) => $page
        ->where('session.now_serving_number', null)
        ->where('appointments.0.id', $second->id)->where('appointments.0.actions.call', true)
        ->where('appointments.1.id', $first->id)->where('appointments.1.actions.call', true)
        ->where('appointments.2.actions.call', false)
        ->where('call_next', ['enabled' => true, 'reason' => null]));
});

it('D-148: Panggil berikutnya nonaktif dengan alasan bila tidak ada pasien menunggu', function () {
    ($this->makeRow)(AppointmentStatus::Registered, 1);
    $this->actingAs($this->staff)->get('/staff/queue')->assertInertia(fn (Assert $page) => $page
        ->where('call_next', ['enabled' => false, 'reason' => 'Belum ada pasien yang menunggu di sesi ini.']));
});

it('D-148: sesi tanpa pendaftar menampilkan baris kosong, kartu nol, dan alasan tidak ada yang menunggu', function () {
    $this->actingAs($this->staff)->get('/staff/queue')->assertInertia(fn (Assert $page) => $page
        ->where('appointments', [])->where('counts', ['registered' => 0, 'waiting' => 0, 'late' => 0, 'completed' => 0])
        ->where('call_next', ['enabled' => false, 'reason' => 'Belum ada pasien yang menunggu di sesi ini.']));
});

it('D-148: tanpa sesi hari ini props session null, daftar kosong, dan Panggil berikutnya nonaktif tanpa alasan', function () {
    $this->session->delete();
    ($this->makeSession)('2036-11-12 01:00:00', '2036-11-12 02:00:00');
    $this->actingAs($this->staff)->get('/staff/queue')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('staff/queue/show')->where('session', null)->where('sessions', [])->where('appointments', [])
        ->where('counts', ['registered' => 0, 'waiting' => 0, 'late' => 0, 'completed' => 0])
        ->where('call_next', ['enabled' => false, 'reason' => null])->where('filters', ['session_id' => null]));
});

it('D-148: opsi sesi = hari ini zona cabang atau sedang berjalan, tanpa cancelled, urut starts_at lalu id', function () {
    $closed = ($this->makeSession)('2036-11-10 03:00:00', '2036-11-10 04:00:00', ['state' => 'closed']);
    ($this->makeSession)('2036-11-10 05:00:00', '2036-11-10 06:00:00', ['state' => 'cancelled']);
    // 2036-11-10 18:00 UTC = 2036-11-11 01:00 WIB: bukan hari ini menurut cabang.
    ($this->makeSession)('2036-11-10 18:00:00', '2036-11-10 19:00:00');
    // 2036-11-09 17:30 UTC = 2036-11-10 00:30 WIB: hari ini menurut cabang.
    $early = ($this->makeSession)('2036-11-09 17:30:00', '2036-11-09 18:30:00');
    // Berjalan lintas tengah malam: mulai kemarin lokal, selesai sesudah now.
    $overnight = ($this->makeSession)('2036-11-09 16:00:00', '2036-11-10 01:30:00');
    // Sesi dokter/cabang lain di luar scope tidak muncul.
    AppointmentSession::factory()->create(['starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00']);

    $this->actingAs($this->staff)->get('/staff/queue')->assertInertia(fn (Assert $page) => $page
        ->where('sessions', fn ($sessions) => $sessions->pluck('id')->all() === [$overnight->id, $early->id, $this->session->id, $closed->id])
        ->where('sessions.0.is_running', true)->where('sessions.1.is_running', false)
        ->where('sessions.2.is_running', true)->where('sessions.3.state_label', 'Ditutup'));
});

it('D-148: default memilih sesi berjalan (starts_at terkecil), lalu berikutnya, lalu yang terakhir selesai', function () {
    $this->actingAs($this->staff);
    $other = ($this->makeSession)('2036-11-10 01:05:00', '2036-11-10 02:30:00');
    $this->get('/staff/queue')->assertInertia(fn (Assert $page) => $page->where('session.id', $this->session->id)->where('filters.session_id', $this->session->id));

    $this->session->update(['starts_at' => '2036-11-10 03:00:00', 'ends_at' => '2036-11-10 04:00:00']);
    $other->update(['starts_at' => '2036-11-10 05:00:00', 'ends_at' => '2036-11-10 06:00:00']);
    $this->get('/staff/queue')->assertInertia(fn (Assert $page) => $page->where('session.id', $this->session->id));

    $this->session->update(['starts_at' => '2036-11-09 23:00:00', 'ends_at' => '2036-11-10 00:00:00']);
    $other->update(['starts_at' => '2036-11-10 00:10:00', 'ends_at' => '2036-11-10 01:00:00']);
    $this->get('/staff/queue')->assertInertia(fn (Assert $page) => $page->where('session.id', $other->id));
});

it('D-148: session_id memilih sesi dari opsi dan sesi lain ikut jadi data halaman', function () {
    $second = ($this->makeSession)('2036-11-10 03:00:00', '2036-11-10 04:00:00');
    $registered = Appointment::factory()->registered()->create(['appointment_session_id' => $second->id]);
    ($this->makeRow)(AppointmentStatus::Waiting, 1);
    $this->actingAs($this->staff)->get('/staff/queue?session_id='.$second->id)->assertInertia(fn (Assert $page) => $page
        ->where('session.id', $second->id)->where('filters', ['session_id' => $second->id])
        ->where('appointments', fn ($rows) => $rows->pluck('id')->all() === [$registered->id])->where('counts.registered', 1)->where('counts.waiting', 0)
        ->has('sessions', 2));
});

it('D-148: session_id di luar opsi (bukan hari ini, cancelled, di luar scope, hilang) memberi 404 dan format salah 422', function () {
    $tomorrow = ($this->makeSession)('2036-11-11 01:00:00', '2036-11-11 02:00:00');
    $cancelled = ($this->makeSession)('2036-11-10 05:00:00', '2036-11-10 06:00:00', ['state' => 'cancelled']);
    $foreign = AppointmentSession::factory()->create(['starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00']);
    $this->actingAs($this->staff);
    foreach ([$tomorrow->id, $cancelled->id, $foreign->id, $foreign->id + 1000] as $id) {
        $this->get('/staff/queue?session_id='.$id)->assertNotFound();
    }
    $this->getJson('/staff/queue?session_id=abc')->assertUnprocessable()->assertJsonValidationErrors('session_id');
});

it('TC-36, D-90/148: asisten hanya melihat sesi pasangan dokter dan cabang aktifnya; berizin tanpa scope membuat daftar kosong', function () {
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $otherBranch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id]);
    AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id, 'starts_at' => '2036-11-10 03:00:00', 'ends_at' => '2036-11-10 04:00:00',
    ]);
    $this->actingAs($assistant)->get('/staff/queue')->assertInertia(fn (Assert $page) => $page
        ->where('sessions', fn ($sessions) => $sessions->pluck('id')->all() === [$this->session->id])->where('session.id', $this->session->id));

    // Dokter lain tanpa praktik apa pun: berizin tetapi tanpa scope -> halaman kosong, bukan 404 (pola D-121).
    $lonely = User::factory()->doctor()->withCurrentConsent()->create();
    $this->actingAs($lonely)->get('/staff/queue')->assertOk()->assertInertia(fn (Assert $page) => $page->where('sessions', [])->where('session', null));
});

it('D-148: Superadmin berizin melihat sesi semua dokter', function () {
    $admin = User::factory()->withCurrentConsent()->create();
    $admin->assignRole('superadmin');
    $foreign = AppointmentSession::factory()->create(['starts_at' => '2036-11-10 01:05:00', 'ends_at' => '2036-11-10 02:00:00']);
    $this->actingAs($admin)->get('/staff/queue')->assertInertia(fn (Assert $page) => $page
        ->has('sessions', 2)->where('session.id', $this->session->id));
    $this->get('/staff/queue?session_id='.$foreign->id)->assertOk();
});

it('QUEUE-01: membuka halaman tidak mengubah data (hanya baca)', function () {
    ($this->makeRow)(AppointmentStatus::Waiting, 1);
    $this->actingAs($this->staff)->get('/staff/queue')->assertOk();
    expect($this->session->refresh()->queue_version)->toBe(0);
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('QUEUE-02, D-153: props reorder hanya memuat ID eligible urut sort_order lalu id dan aktif bila minimal dua', function () {
    $this->actingAs($this->staff)->get('/staff/queue')->assertInertia(fn (Assert $page) => $page
        ->where('reorder', ['enabled' => false, 'appointment_ids' => []]));
    $first = ($this->makeRow)(AppointmentStatus::Registered, 1, 5);
    foreach ([2 => AppointmentStatus::InService, 5 => AppointmentStatus::Completed, 6 => AppointmentStatus::NoShow, 7 => AppointmentStatus::Cancelled] as $number => $status) {
        ($this->makeRow)($status, $number, 1);
    }
    $this->get('/staff/queue')->assertInertia(fn (Assert $page) => $page
        ->where('reorder', ['enabled' => false, 'appointment_ids' => [$first->id]]));
    $second = ($this->makeRow)(AppointmentStatus::Waiting, 3, 4);
    $third = ($this->makeRow)(AppointmentStatus::Late, 4, 4);
    $this->get('/staff/queue')->assertInertia(fn (Assert $page) => $page
        ->where('reorder', ['enabled' => true, 'appointment_ids' => [$second->id, $third->id, $first->id]]));
    $this->session->update(['starts_at' => '2036-11-12 01:00:00', 'ends_at' => '2036-11-12 02:00:00']);
    $this->get('/staff/queue')->assertInertia(fn (Assert $page) => $page
        ->where('session', null)->where('reorder', ['enabled' => false, 'appointment_ids' => []]));
});

/*
| Prop `delayForm` halaman antrean (domains/05-queue/backend.md §5; domains/03-schedule-sessions/spec.md §Jam praktik hari itu):
| batas menit sesi terpilih dan ada tidaknya sesi berikutnya dokter itu hari ini yang boleh dioperasikan pengguna; null tanpa sesi.
*/
it('domains/05-queue/backend.md §5: delayForm memuat batas menit dan sesi berikutnya hanya pada halaman, bukan polling', function () {
    ($this->makeRow)(AppointmentStatus::Registered, 1);

    $props = $this->actingAs($this->staff)->get('/staff/queue?session_id='.$this->session->id)->assertOk()->inertiaProps();
    expect($props['delayForm'])->toBe(['max_minutes' => 60, 'has_following_sessions' => false]);

    ($this->makeSession)('2036-11-10 05:00:00', '2036-11-10 06:00:00');
    $props = $this->get('/staff/queue?session_id='.$this->session->id)->assertOk()->inertiaProps();
    expect($props['delayForm'])->toBe(['max_minutes' => 60, 'has_following_sessions' => true]);
    $this->getJson('/polling/staff/sessions/'.$this->session->id.'/queue')->assertOk()->assertJsonMissingPath('delayForm');
});

it('D-711: has_following_sessions tidak menghitung sesi berikutnya di cabang yang tidak boleh dioperasikan pengguna', function () {
    ($this->makeRow)(AppointmentStatus::Registered, 1);
    $otherBranch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id]);
    ($this->makeSession)('2036-11-10 05:00:00', '2036-11-10 06:00:00', ['branch_id' => $otherBranch->id]);
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();

    expect($this->actingAs($assistant)->get('/staff/queue?session_id='.$this->session->id)->assertOk()->inertiaProps()['delayForm']['has_following_sessions'])->toBeFalse()
        ->and($this->actingAs($this->staff)->get('/staff/queue?session_id='.$this->session->id)->assertOk()->inertiaProps()['delayForm']['has_following_sessions'])->toBeTrue();
});

it('domains/05-queue/backend.md §5: tanpa sesi terpilih delayForm null', function () {
    $this->session->delete();

    $this->actingAs($this->staff)->get('/staff/queue')->assertOk()->assertInertia(fn (Assert $page) => $page->where('delayForm', null));
});
