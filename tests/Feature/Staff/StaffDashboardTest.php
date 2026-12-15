<?php

use App\Enums\AppointmentStatus;
use App\Enums\AssignmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Support\StaffDashboardData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:00:00', 'UTC'));
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->doctor->update(['display_name' => 'drg. Rina', 'late_after_minutes' => 1]);
    $this->branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    $this->practice = DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'starts_at' => now()->subMinutes(10), 'ends_at' => now()->addHour(), 'capacity' => 5,
    ]);
    $this->makeSession = fn (array $attributes): AppointmentSession => AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, ...$attributes,
    ]);
});

it('REPORT-01, D-161 USER: kartu menghitung setiap status dengan tanggal sesi bukan tanggal transaksi', function () {
    foreach (AppointmentStatus::cases() as $status) {
        $appointment = Appointment::factory()->registered()->for($this->session, 'session')->create([
            'status' => $status, 'created_at' => now()->subDays(2), 'approved_at' => now()->subDay(),
        ]);
        $props = $this->actingAs($this->staff)->get('/staff/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('dashboardCounts')->has('todaySessions')->has('handledDoctors')->has('nextQueueSessionId'))->inertiaProps();
        expect($props['dashboardCounts'])->toBe([
            'pending_approval' => $status === AppointmentStatus::PendingApproval ? 1 : 0,
            'registered_today' => in_array($status->value, ['registered', 'waiting', 'in_service', 'completed', 'late', 'no_show'], true) ? 1 : 0,
            'waiting' => $status === AppointmentStatus::Waiting ? 1 : 0,
            'completed_today' => $status === AppointmentStatus::Completed ? 1 : 0,
        ]);
        // Mengganti fixture, bukan alur produksi; satu status per pengamatan HTTP.
        $appointment->update(['appointment_session_id' => ($this->makeSession)([
            'starts_at' => now()->addDays(2)->addMinutes($appointment->id),
            'ends_at' => now()->addDays(2)->addMinutes($appointment->id + 30),
        ])->id, 'status' => AppointmentStatus::Cancelled]);
    }
    $future = ($this->makeSession)(['starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour()]);
    Appointment::factory()->for($future, 'session')->create();
    Appointment::factory()->registered()->for($future, 'session')->create();
    $props = $this->get('/staff/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('dashboardCounts')->has('todaySessions')->has('handledDoctors')->has('nextQueueSessionId'))->inertiaProps();
    expect($props['dashboardCounts'])->toBe(['pending_approval' => 1, 'registered_today' => 0, 'waiting' => 0, 'completed_today' => 0])
        ->and($props['pendingApprovalsCount'])->toBe(1)->and($props['pendingApprovalsReminderCount'])->toBe(0);
});

// D-639: terisi 8 menjadi 7 dan sisa -3 menjadi -2 (Tidak Hadir melepas kuota); kartu angka status tidak berubah (D-641).
it('REPORT-01, D-155/161, D-639: sesi memakai whitelist kuota dan pointer yang sama dengan summary tanpa membaca pasien', function () {
    $serving = Appointment::factory()->registered()->for($this->session, 'session')->create(['status' => AppointmentStatus::InService, 'queue_number' => 8]);
    $this->session->update(['current_appointment_id' => $serving->id]);
    foreach (AppointmentStatus::cases() as $status) {
        Appointment::factory()->for($this->session, 'session')->create(['status' => $status]);
    }
    $props = $this->actingAs($this->staff)->get('/staff/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('dashboardCounts')->has('todaySessions')->has('handledDoctors')->has('nextQueueSessionId'))->inertiaProps();
    expect($props['todaySessions'])->toBe([[
        'id' => $this->session->id, 'doctor_name' => 'drg. Rina', 'branch_name' => 'Cabang Utama', 'branch_timezone' => 'Asia/Jakarta',
        'starts_at' => '2036-11-10T00:50:00.000000Z', 'ends_at' => '2036-11-10T02:00:00.000000Z',
        'state' => 'open', 'state_label' => 'Dibuka', 'is_running' => true, 'capacity' => 5, 'filled_capacity' => 7,
        'remaining_capacity' => -2, 'current_queue_number' => 8, 'queue_url' => '/staff/queue?session_id='.$this->session->id,
    ]])->and($props['handledDoctors'])->toBe([[
        'id' => $this->doctor->id, 'display_name' => 'drg. Rina',
        'branches' => [['id' => $this->branch->id, 'name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']],
    ]])->and($props['nextQueueSessionId'])->toBe($this->session->id)
        ->and($props['pendingApprovalsReminderCount'])->toBe(1);
    // D-161: dashboard baca-saja; status registered yang melewati toleransi tidak dievaluasi.
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('visits', 0);
    foreach (['completed', 'waiting'] as $status) {
        $serving->update(['status' => $status]);
        expect($this->get('/staff/dashboard')->inertiaProps('todaySessions.0.current_queue_number'))->toBeNull();
    }
    $foreign = Appointment::factory()->registered()->create(['status' => AppointmentStatus::InService]);
    $this->session->update(['current_appointment_id' => $foreign->id]);
    expect($this->get('/staff/dashboard')->inertiaProps('todaySessions.0.current_queue_number'))->toBeNull();
});

it('REPORT-01, D-148/161: daftar dan sesi terdekat memakai berjalan lalu mendatang lalu terakhir selesai', function () {
    $earlier = ($this->makeSession)(['starts_at' => now()->subHours(3), 'ends_at' => now()->subHours(2), 'state' => 'closed']);
    $next = ($this->makeSession)(['starts_at' => now()->addHours(2), 'ends_at' => now()->addHours(3)]);
    ($this->makeSession)(['starts_at' => now()->addHours(4), 'ends_at' => now()->addHours(5), 'state' => 'cancelled']);
    $props = $this->actingAs($this->staff)->get('/staff/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('dashboardCounts')->has('todaySessions')->has('handledDoctors')->has('nextQueueSessionId'))->inertiaProps();
    expect(array_column($props['todaySessions'], 'id'))->toBe([$earlier->id, $this->session->id, $next->id])
        ->and($props['todaySessions'][0]['state_label'])->toBe('Ditutup')->and($props['nextQueueSessionId'])->toBe($this->session->id);
    $this->session->update(['ends_at' => now()]);
    expect($this->get('/staff/dashboard')->inertiaProps('nextQueueSessionId'))->toBe($next->id);
    $next->update(['starts_at' => now()->subMinutes(5), 'ends_at' => now()]);
    expect($this->get('/staff/dashboard')->inertiaProps('nextQueueSessionId'))->toBe($next->id);
});

it('REPORT-01, D-161: hari lokal dan lintas tengah malam memiliki batas inklusif awal eksklusif akhir', function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 16:30:00', 'UTC'));
    $this->session->update(['starts_at' => '2036-11-10 17:00:00', 'ends_at' => '2036-11-10 18:00:00']);
    $east = Branch::factory()->create(['timezone' => 'Asia/Jayapura']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $east->id]);
    $today = ($this->makeSession)(['branch_id' => $east->id, 'starts_at' => '2036-11-10 15:00:00', 'ends_at' => '2036-11-10 16:00:00']);
    $running = ($this->makeSession)(['branch_id' => $east->id, 'starts_at' => '2036-11-09 14:00:00', 'ends_at' => now()->addMinute()]);
    foreach ([$this->session, $today, $running] as $session) {
        Appointment::factory()->registered()->for($session, 'session')->create(['status' => AppointmentStatus::Completed]);
    }
    $props = $this->actingAs($this->staff)->get('/staff/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('dashboardCounts')->has('todaySessions')->has('handledDoctors')->has('nextQueueSessionId'))->inertiaProps();
    expect(array_column($props['todaySessions'], 'id'))->toBe([$running->id, $today->id])
        ->and($props['dashboardCounts']['registered_today'])->toBe(2)->and($props['dashboardCounts']['completed_today'])->toBe(2);
    $this->travel(1)->minutes();
    $props = $this->get('/staff/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('dashboardCounts')->has('todaySessions')->has('handledDoctors')->has('nextQueueSessionId'))->inertiaProps();
    expect(array_column($props['todaySessions'], 'id'))->toBe([$today->id])->and($props['dashboardCounts']['completed_today'])->toBe(1);
});

it('REPORT-01, D-90/161, D-307: dokter dan akun ganda hanya pasangan aktif, asisten murni lewat kalender, Superadmin juga pemulihan nonaktif', function () {
    Appointment::factory()->registered()->for($this->session, 'session')->create(['status' => AppointmentStatus::Waiting]);
    $other = DoctorBranch::factory()->create();
    $foreign = AppointmentSession::factory()->running()->create(['doctor_id' => $other->doctor_id, 'branch_id' => $other->branch_id]);
    Appointment::factory()->registered()->for($foreign, 'session')->create(['status' => AppointmentStatus::Waiting]);
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    // D-307: akun ganda (dokter + asisten) tetap dashboard lama dengan harapan lama; asisten murni ke kalender.
    $dual = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create()->assignRole('doctor');
    $calendarSessionIds = fn (array $props): array => collect($props['calendar']['columns'])->flatMap(fn (array $column): array => array_column($column['sessions'], 'id'))->all();
    $calendarProps = fn () => $this->actingAs($assistant)->get('/staff/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('staff/assistant-dashboard')->has('calendar')->has('calendarDoctors'))->inertiaProps();
    foreach ([$this->staff, $dual] as $user) {
        $props = $this->actingAs($user)->get('/staff/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('staff/dashboard')->has('dashboardCounts')->has('todaySessions')->has('handledDoctors')->has('nextQueueSessionId'))->inertiaProps();
        expect(array_column($props['todaySessions'], 'id'))->toBe([$this->session->id])
            ->and(array_column($props['handledDoctors'], 'id'))->toBe([$this->doctor->id])
            ->and($props['dashboardCounts']['waiting'])->toBe(1);
    }
    $props = $calendarProps();
    expect($calendarSessionIds($props))->toBe([$this->session->id])
        ->and(array_column($props['calendarDoctors'], 'id'))->toBe([$this->doctor->id])
        ->and($props['calendar']['appointment_count'])->toBe(1);
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    foreach ([$this->doctor, $this->branch, $this->practice] as $inactive) {
        $inactive->update(['is_active' => false]);
        foreach ([$this->staff, $dual] as $user) {
            $props = $this->actingAs($user)->get('/staff/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
                ->has('dashboardCounts')->has('todaySessions')->has('handledDoctors')->has('nextQueueSessionId'))->inertiaProps();
            expect($props['todaySessions'])->toBe([])->and($props['handledDoctors'])->toBe([])->and($props['dashboardCounts']['waiting'])->toBe(0);
        }
        $props = $calendarProps();
        expect($props['calendar']['columns'])->toBe([])->and($props['calendarDoctors'])->toBe([])->and($props['calendar']['appointment_count'])->toBe(0);
        $props = $this->actingAs($superadmin)->get('/staff/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('dashboardCounts')->has('todaySessions')->has('handledDoctors')->has('nextQueueSessionId'))->inertiaProps();
        expect($props['todaySessions'])->toHaveCount(2)->and($props['handledDoctors'])->toHaveCount(2)->and($props['dashboardCounts']['waiting'])->toBe(2);
        $inactive->update(['is_active' => true]);
    }
    DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $assistant->id, 'doctor_id' => $other->doctor_id, 'branch_id' => $other->branch_id,
        'status' => AssignmentStatus::Active, 'configured_at' => now()]);
    DoctorAssistantAssignment::query()->where('assistant_user_id', $assistant->id)->where('doctor_id', $this->doctor->id)->update(['status' => AssignmentStatus::Revoked]);
    $props = $calendarProps();
    expect($calendarSessionIds($props))->toBe([$foreign->id])->and(array_column($props['calendarDoctors'], 'id'))->toBe([$other->doctor_id]);
});

it('REPORT-01, D-161, D-307: cabang ditangani berurut unik tanpa pasangan silang assignment (asisten murni lewat kalender)', function () {
    $otherBranch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id]);
    $other = DoctorBranch::factory()->create();
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $assistant->id, 'doctor_id' => $other->doctor_id, 'branch_id' => $other->branch_id, 'status' => AssignmentStatus::Active]);
    $props = $this->actingAs($this->staff)->get('/staff/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('dashboardCounts')->has('todaySessions')->has('handledDoctors')->has('nextQueueSessionId'))->inertiaProps();
    expect(array_column($props['handledDoctors'][0]['branches'], 'id'))->toBe([$this->branch->id, $otherBranch->id]);
    $props = $this->actingAs($assistant)->get('/staff/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('staff/assistant-dashboard')->has('calendar')->has('calendarDoctors'))->inertiaProps();
    expect(array_column($props['calendarDoctors'], 'id'))->toBe([$this->doctor->id, $other->doctor_id])
        ->and(array_column($props['calendarDoctors'][0]['branches'], 'id'))->toBe([$this->branch->id]);
});

it('REPORT-01, D-161: tanpa scope kosong dan izin antrean tidak menggantikan gerbang dashboard', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $user->givePermissionTo('appointments.manage');
    $props = $this->actingAs($user)->get('/staff/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('dashboardCounts')->has('todaySessions')->has('handledDoctors')->has('nextQueueSessionId'))->inertiaProps();
    expect($props['dashboardCounts'])->toBe(['pending_approval' => 0, 'registered_today' => 0, 'waiting' => 0, 'completed_today' => 0])
        ->and($props['todaySessions'])->toBe([])->and($props['handledDoctors'])->toBe([])->and($props['nextQueueSessionId'])->toBeNull();
    $user->revokePermissionTo('appointments.manage')->givePermissionTo('queue.manage');
    $this->get('/staff/dashboard')->assertForbidden();
});

it('REPORT-01, D-161: tanpa queue.manage kartu dan praktik tetap ada tetapi sesi serta tujuan antrean kosong', function () {
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    Appointment::factory()->for($this->session, 'session')->create();
    foreach ([$this->staff, $superadmin] as $user) {
        $user->syncRoles([])->givePermissionTo('appointments.manage');
        if ($user->id === $superadmin->id) {
            $user->assignRole('superadmin');
            Role::findByName('superadmin')->revokePermissionTo('queue.manage');
        }
        $props = $this->actingAs($user)->get('/staff/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('dashboardCounts')->has('todaySessions')->has('handledDoctors')->has('nextQueueSessionId'))->inertiaProps();
        expect($props['todaySessions'])->toBe([])->and($props['nextQueueSessionId'])->toBeNull()
            ->and($props['handledDoctors'])->toHaveCount(1)->and($props['dashboardCounts']['pending_approval'])->toBe(1);
    }
});

it('REPORT-01, NFR-08, D-161: query agregasi terbatas tetap saat jumlah sesi praktik dan pendaftaran bertambah', function () {
    $user = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $serving = Appointment::factory()->registered()->for($this->session, 'session')->create(['status' => AppointmentStatus::InService]);
    $this->session->update(['current_appointment_id' => $serving->id]);
    $this->actingAs($user)->get('/staff/dashboard')->assertOk(); // Hangatkan izin/middleware.
    $measure = function (): array {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $props = $this->get('/staff/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('dashboardCounts')->has('todaySessions')->has('handledDoctors')->has('nextQueueSessionId'))->inertiaProps();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        return [$props, $queries];
    };
    [$small, $smallQueries] = $measure();
    foreach (range(1, 5) as $index) {
        $practice = DoctorBranch::factory()->create();
        $session = AppointmentSession::factory()->running()->create(['doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id]);
        $serving = Appointment::factory()->registered()->for($session, 'session')->create(['status' => AppointmentStatus::InService]);
        $session->update(['current_appointment_id' => $serving->id]);
        Appointment::factory()->count(3)->for($session, 'session')->create();
    }
    [$large, $largeQueries] = $measure();
    DB::enableQueryLog();
    DB::flushQueryLog();
    app(StaffDashboardData::class)->build($user);
    $dashboardQueries = DB::getQueryLog();
    DB::disableQueryLog();
    expect($small['todaySessions'])->toHaveCount(1)->and($large['todaySessions'])->toHaveCount(6)
        ->and(count($largeQueries))->toBe(count($smallQueries))
        ->and(count($dashboardQueries))->toBeLessThanOrEqual(12)
        ->and(collect($largeQueries)->contains(fn (array $query): bool => str_contains(strtolower($query['query']), 'group by')))->toBeTrue()
        ->and(collect($largeQueries)->filter(fn (array $query): bool => str_contains($query['query'], 'from `patients`')))->toBeEmpty();
});
