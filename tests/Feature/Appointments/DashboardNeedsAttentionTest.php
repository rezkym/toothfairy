<?php

use App\Enums\AppointmentStatus;
use App\Enums\SessionAttentionReason;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Support\NeedsAttentionSessions;
use App\Support\StaffDashboardData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

// PK-26 tampilan, jenis 1 (D-529, D-561, D-686): kartu "Perlu ditangani" di staff/dashboard; kontrak:
// project_doc/domains/04-booking/spec.md §4.13 butir 6 dan project_doc/domains/04-booking/ui.md §2.7.
// Harapan diambil dari dokumen, bukan dari kode. Contoh tetap: sesi Rabu, 12 November 2036 09.00 WIB.
beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:00:00', 'UTC')); // Senin 08.00 WIB
    $this->doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->doctorUser->doctor()->sole();
    $this->doctor->update(['display_name' => 'drg. Sari']);
    $this->branch = Branch::factory()->create(['name' => 'Padang', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->makeSession = fn (array $attributes = [], ?Doctor $doctor = null, ?Branch $branch = null): AppointmentSession => AppointmentSession::factory()
        ->needingAttention(SessionAttentionReason::PatternChanged)->create([
            'doctor_id' => ($doctor ?? $this->doctor)->id, 'branch_id' => ($branch ?? $this->branch)->id,
            'starts_at' => '2036-11-12 02:00:00', 'ends_at' => '2036-11-12 03:00:00', 'capacity' => 5, ...$attributes,
        ]);
    $this->withPatients = function (AppointmentSession $session, int $count = 1, AppointmentStatus $status = AppointmentStatus::Registered): void {
        $offset = $session->appointments()->count();
        Appointment::factory()->count($count)->registered()->sequence(fn ($sequence) => [
            'queue_number' => $offset + $sequence->index + 1, 'sort_order' => $offset + $sequence->index + 1,
        ])->for($session, 'session')->create(['status' => $status]);
    };
    $this->dashboard = fn (?User $user = null) => $this->actingAs($user ?? $this->doctorUser)->get('/staff/dashboard')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('staff/dashboard', false))->inertiaProps();
});

it('PK-26, D-529: baris tampil untuk dokter dalam lingkup dengan isi persis tanpa nama pasien', function () {
    $session = ($this->makeSession)();
    ($this->withPatients)($session, 2);

    $props = ($this->dashboard)();

    expect($props['needsAttention']['sessions']['total'])->toBe(1)
        ->and($props['needsAttention']['sessions']['rows'])->toBe([[
            'session_id' => $session->id, 'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
            'date' => '2036-11-12', 'date_label' => 'Rabu, 12 November 2036', 'time_label' => '09.00–10.00 WIB',
            'doctor_name' => 'drg. Sari', 'branch_name' => 'Padang', 'appointment_count' => 2,
            'reason' => 'pattern_changed', 'reason_label' => 'Jadwal rutin diubah',
        ]]);
    expect(json_encode($props['needsAttention']))->not->toContain('patient');
});

it('PK-26, D-529: alasan lain memakai label enum yang sama', function (SessionAttentionReason $reason) {
    $session = ($this->makeSession)();
    $session->forceFill(['attention_reason' => $reason])->save();
    ($this->withPatients)($session);

    $row = ($this->dashboard)()['needsAttention']['sessions']['rows'][0];

    expect($row['reason'])->toBe($reason->value)->and($row['reason_label'])->toBe($reason->label());
})->with(SessionAttentionReason::cases());

it('PK-26, D-529: jumlah pendaftaran hanya yang memakai kuota', function () {
    $session = ($this->makeSession)();
    ($this->withPatients)($session, 2);
    ($this->withPatients)($session, 1, AppointmentStatus::Waiting);
    ($this->withPatients)($session, 3, AppointmentStatus::NoShow);
    ($this->withPatients)($session, 1, AppointmentStatus::Cancelled);
    Appointment::factory()->pendingApproval()->for($session, 'session')->create();

    expect(($this->dashboard)()['needsAttention']['sessions']['rows'][0]['appointment_count'])->toBe(4);
});

it('PK-26, D-529: tanpa pemakai kuota, sesi Dibatalkan, tanpa penanda, atau hari sesi berakhir tidak tampil', function (string $case) {
    $session = ($this->makeSession)();
    match ($case) {
        'hanya tidak hadir' => ($this->withPatients)($session, 2, AppointmentStatus::NoShow),
        'hanya dibatalkan' => ($this->withPatients)($session, 1, AppointmentStatus::Cancelled),
        'tanpa pendaftaran' => null,
        'sesi dibatalkan' => tap(($this->withPatients)($session), fn () => $session->update(['state' => SessionState::Cancelled])),
        'tanpa penanda' => tap(($this->withPatients)($session), fn () => $session->forceFill(['attention_reason' => null])->save()),
        'hari sesi berakhir' => tap(($this->withPatients)($session), fn () => $session->update([
            'starts_at' => '2036-11-09 02:00:00', 'ends_at' => '2036-11-09 03:00:00', // Minggu 09.00 WIB, kemarin.
        ])),
    };

    $needsAttention = ($this->dashboard)()['needsAttention']['sessions'];

    expect($needsAttention['rows'])->toBe([])->and($needsAttention['total'])->toBe(0);
})->with(['hanya tidak hadir', 'hanya dibatalkan', 'tanpa pendaftaran', 'sesi dibatalkan', 'tanpa penanda', 'hari sesi berakhir']);

it('PK-26, D-635: sesi hari ini yang jamnya sudah lewat tetap tampil sampai hari berganti di zona cabang', function () {
    $session = ($this->makeSession)(['starts_at' => '2036-11-10 00:00:00', 'ends_at' => '2036-11-10 00:30:00']); // 07.00–07.30 WIB, sudah lewat
    ($this->withPatients)($session);

    expect(($this->dashboard)()['needsAttention']['sessions']['total'])->toBe(1);

    $this->travelTo(CarbonImmutable::parse('2036-11-10 17:00:00', 'UTC')); // Selasa 00.00 WIB
    expect(($this->dashboard)()['needsAttention']['sessions']['total'])->toBe(0);
});

it('PK-26, D-635: sesi lintas tengah malam WIT tetap tampil sampai ends_at lalu keluar', function () {
    $branch = Branch::factory()->create(['name' => 'Jayapura', 'timezone' => 'Asia/Jayapura']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id]);
    // Mulai Senin 22.00 WIT (13.00 UTC), selesai Selasa 01.00 WIT (16.00 UTC Senin).
    $session = ($this->makeSession)(['starts_at' => '2036-11-10 13:00:00', 'ends_at' => '2036-11-10 16:00:00'], branch: $branch);
    ($this->withPatients)($session);

    $this->travelTo(CarbonImmutable::parse('2036-11-10 15:59:59', 'UTC')); // Selasa 00.59 WIT, sebelum ends_at
    expect(($this->dashboard)()['needsAttention']['sessions']['total'])->toBe(1);

    $this->travelTo(CarbonImmutable::parse('2036-11-10 16:00:00', 'UTC')); // tepat ends_at
    expect(($this->dashboard)()['needsAttention']['sessions']['total'])->toBe(0);
});

it('PK-26: lingkup hanya praktik pemegang izin; sesi dokter lain tidak tampil', function () {
    $other = User::factory()->doctor()->withCurrentConsent()->create()->doctor()->sole();
    DoctorBranch::factory()->create(['doctor_id' => $other->id, 'branch_id' => $this->branch->id]);
    ($this->withPatients)(($this->makeSession)(doctor: $other));
    $own = ($this->makeSession)();
    ($this->withPatients)($own);

    $rows = ($this->dashboard)()['needsAttention']['sessions']['rows'];

    expect(array_column($rows, 'session_id'))->toBe([$own->id]);

});

it('PK-26: Admin cabang melihat sesi cabangnya saja dan Superadmin melihat semua praktik', function () {
    $otherBranch = Branch::factory()->create(['name' => 'Bukittinggi']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id]);
    $inBranch = ($this->makeSession)();
    $elsewhere = ($this->makeSession)(['starts_at' => '2036-11-12 04:00:00', 'ends_at' => '2036-11-12 05:00:00'], branch: $otherBranch);
    ($this->withPatients)($inBranch);
    ($this->withPatients)($elsewhere);
    $admin = User::factory()->adminOf($this->branch)->withCurrentConsent()->create();
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');

    expect(array_column(($this->dashboard)($admin)['needsAttention']['sessions']['rows'], 'session_id'))->toBe([$inBranch->id])
        ->and(array_column(($this->dashboard)($superadmin)['needsAttention']['sessions']['rows'], 'session_id'))->toBe([$inBranch->id, $elsewhere->id]);
});

// PK-38 mengganti harapan lama (`needsAttention` tidak ada sama sekali) menurut project_doc/domains/04-booking/spec.md §4.13 butir 6:
// baris pasien tersisa (jenis kedua) tampil bagi pemegang hak antrean tanpa `schedules.manage`, jadi hanya kunci `sessions` yang tidak dikirim.
it('PK-26, PK-38: tanpa izin schedules.manage kunci needsAttention.sessions tidak dikirim', function () {
    ($this->withPatients)(($this->makeSession)());
    Role::findByName('doctor')->revokePermissionTo('schedules.manage');

    expect(($this->dashboard)()['needsAttention'])->not->toHaveKey('sessions')->toHaveKey('appointments');
});

it('PK-26, D-529: urut mulai sesi lalu id, paling banyak lima baris, total menghitung semua', function () {
    $late = ($this->makeSession)(['starts_at' => '2036-11-20 02:00:00', 'ends_at' => '2036-11-20 03:00:00']);
    $sessions = collect(range(0, 5))->map(fn (int $day) => ($this->makeSession)([
        'starts_at' => CarbonImmutable::parse('2036-11-11 02:00:00', 'UTC')->addDays($day),
        'ends_at' => CarbonImmutable::parse('2036-11-11 03:00:00', 'UTC')->addDays($day),
    ]));
    foreach ([$late, ...$sessions] as $session) {
        ($this->withPatients)($session);
    }

    $needsAttention = ($this->dashboard)()['needsAttention']['sessions'];

    expect(NeedsAttentionSessions::LIMIT)->toBe(5)
        ->and($needsAttention['total'])->toBe(7)
        ->and(array_column($needsAttention['rows'], 'session_id'))->toBe($sessions->take(5)->pluck('id')->all());
});

it('PK-26: dua sesi dengan jam mulai sama diurut menurut id', function () {
    $otherDoctor = User::factory()->doctor()->withCurrentConsent()->create()->doctor()->sole();
    DoctorBranch::factory()->create(['doctor_id' => $otherDoctor->id, 'branch_id' => $this->branch->id]);
    $first = ($this->makeSession)();
    $second = ($this->makeSession)(doctor: $otherDoctor);
    $admin = User::factory()->adminOf($this->branch)->withCurrentConsent()->create();
    ($this->withPatients)($first);
    ($this->withPatients)($second);

    expect(array_column(($this->dashboard)($admin)['needsAttention']['sessions']['rows'], 'session_id'))->toBe([$first->id, $second->id]);
});

it('PK-26, D-529: tautan Lihat sesi (tanggal, dokter, cabang dari baris) dapat dibuka asisten dan Admin cabang', function () {
    $session = ($this->makeSession)();
    ($this->withPatients)($session);
    $row = ($this->dashboard)()['needsAttention']['sessions']['rows'][0];
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $admin = User::factory()->adminOf($this->branch)->withCurrentConsent()->create();
    $url = route('staff.sessions.index', ['date' => $row['date'], 'doctor_id' => $row['doctor_id'], 'branch_id' => $row['branch_id']]);

    foreach ([$assistant, $admin, $this->doctorUser] as $user) {
        $this->actingAs($user)->get($url)->assertOk();
    }
});

it('PK-26, NFR-08: jumlah query tetap saat jumlah sesi bertambah (satu query: baris dan total sekaligus)', function () {
    $admin = User::factory()->adminOf($this->branch)->withCurrentConsent()->create();
    ($this->withPatients)(($this->makeSession)());
    $measure = function () use ($admin): array {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $props = ($this->dashboard)($admin);
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        return [$props['needsAttention']['sessions'], $log];
    };
    ($this->dashboard)($admin); // Hangatkan izin dan middleware.
    [$small, $smallQueries] = $measure();
    foreach (range(1, 9) as $index) {
        $doctor = User::factory()->doctor()->withCurrentConsent()->create()->doctor()->sole();
        DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $this->branch->id]);
        ($this->withPatients)(($this->makeSession)(doctor: $doctor), 2);
    }
    [$large, $largeQueries] = $measure();
    DB::enableQueryLog();
    DB::flushQueryLog();
    app(NeedsAttentionSessions::class)->build($admin);
    $built = DB::getQueryLog();
    DB::flushQueryLog();
    app(StaffDashboardData::class)->build($admin);
    $dashboardBuilt = DB::getQueryLog();
    DB::disableQueryLog();

    expect($small['total'])->toBe(1)->and($large['total'])->toBe(10)->and(count($large['rows']))->toBe(5)
        ->and(count($largeQueries))->toBe(count($smallQueries))
        ->and(count($built))->toBe(1)
        ->and(count($dashboardBuilt))->toBeLessThanOrEqual(12); // Anggaran StaffDashboardData::build (StaffDashboardTest), kini dengan 10 sesi bertanda.
});

it('PK-26, D-670: baris keluar dari kartu setelah petugas menggeser sesinya ke dalam jam buka; jumlah query dashboard tetap', function () {
    $branch = Branch::factory()->withOpeningHours('08:00', '16:00')->create(['name' => 'Bukittinggi', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id]);
    // Jam buka diperpendek ke 16.00; sesi 17.00 berpasien bertanda di luar jam buka (Rabu 12 November 2036).
    $session = ($this->makeSession)(['starts_at' => '2036-11-12 10:00:00', 'ends_at' => '2036-11-12 11:00:00'], branch: $branch);
    $session->forceFill(['attention_reason' => SessionAttentionReason::OutsideOpeningHours])->save();
    ($this->withPatients)($session);
    $measure = function (): array {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $props = ($this->dashboard)();
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        return [$props['needsAttention']['sessions']['total'], count($log)];
    };
    ($this->dashboard)(); // Hangatkan izin dan middleware.
    [$before, $queriesBefore] = $measure();

    $this->patchJson(route('staff.sessions.update', $session), ['start_time' => '15:00', 'end_time' => '16:00', 'whatsapp_send' => false])->assertRedirect()->assertSessionHasNoErrors();
    [$after, $queriesAfter] = $measure();

    DB::enableQueryLog();
    DB::flushQueryLog();
    app(StaffDashboardData::class)->build($this->doctorUser);
    $dashboardBuilt = DB::getQueryLog();
    DB::disableQueryLog();

    expect($before)->toBe(1)->and($after)->toBe(0)->and($queriesAfter)->toBe($queriesBefore)
        ->and(count($dashboardBuilt))->toBeLessThanOrEqual(12); // Anggaran StaffDashboardData::build (StaffDashboardTest).
});
