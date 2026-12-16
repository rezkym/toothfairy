<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;

// PK-38, D-536, D-539, D-561, D-696, D-697: pasien Terdaftar, Terlambat, atau Menunggu yang tersisa setelah sesi lewat hanya punya
// Tandai Tidak Hadir dan Pindah jadwal di kalender asisten; Batalkan dan Atur urutan tidak ditawarkan.
// Kontrak: project_doc/domains/08-assistant-calendar/spec.md §4.7 butir 1 dan §4.14, backend.md §5 (JSON detail dan props kotak).
// Sesi lewat = Minggu 9 November 2036 08.00–09.00 WIB; sekarang Senin 10 November 2036 08.00 WIB (hari sesi sudah berakhir, D-635).
const NO_SHOW_NOTICE = 'Sesi ini sudah lewat, jadi pasien tidak dapat dipulihkan ke antrean setelah ditandai tidak hadir.';

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:00:00', 'UTC'));
    $this->doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->doctorUser->doctor()->sole();
    $this->branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $this->passed = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'capacity' => 10,
        'starts_at' => '2036-11-09 01:00:00', 'ends_at' => '2036-11-09 02:00:00',
    ]);
    $this->today = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'capacity' => 10,
        'starts_at' => '2036-11-10 02:00:00', 'ends_at' => '2036-11-10 03:00:00',
    ]);
    $this->queue = 0;
    $this->make = fn (AppointmentStatus $status, ?AppointmentSession $session = null): Appointment => Appointment::factory()->registered()
        ->for($session ?? $this->passed, 'session')->create(['status' => $status, 'queue_number' => ++$this->queue, 'sort_order' => $this->queue]);
    $this->detail = fn (Appointment $appointment, ?User $user = null) => $this->actingAs($user ?? $this->assistant)
        ->getJson('/staff/calendar/appointments/'.$appointment->id)->assertOk()->json();
    $this->calendar = fn (string $date) => $this->actingAs($this->assistant)->get('/staff/dashboard?date='.$date)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('staff/assistant-dashboard', false))->inertiaProps();
    $this->sessionOf = fn (array $props, int $id): array => collect($props['calendar']['columns'])->flatMap(fn (array $column): array => $column['sessions'])->firstWhere('id', $id);
});

it('PK-38, D-696, D-697: detail kalender pasien tersisa hanya menawarkan Tandai Tidak Hadir dan Pindah jadwal', function (AppointmentStatus $status) {
    $json = ($this->detail)(($this->make)($status));

    expect($json['actions'])->toMatchArray([
        'mark_no_show' => true, 'reschedule' => true, 'cancel' => false, 'reorder' => false, 'check_in' => false, 'call' => false, 'restore' => false, 'complete' => false,
    ])->and($json['no_show_notice'])->toBe(NO_SHOW_NOTICE);
})->with([AppointmentStatus::Registered, AppointmentStatus::Late, AppointmentStatus::Waiting]);

it('PK-38, D-697: Menunggu pada hari sesi tetap tanpa Pindah jadwal, dan kunci no_show_notice tidak ada', function () {
    $json = ($this->detail)(($this->make)(AppointmentStatus::Waiting, $this->today));

    expect($json['actions'])->toMatchArray(['reschedule' => false, 'cancel' => true, 'reorder' => true, 'mark_no_show' => true])
        ->and($json)->not->toHaveKey('no_show_notice');
});

it('PK-38, D-696: pendaftaran yang bukan pasien tersisa (menunggu persetujuan, sedang diperiksa, selesai) tanpa no_show_notice', function (AppointmentStatus $status) {
    expect(($this->detail)(($this->make)($status)))->not->toHaveKey('no_show_notice');
})->with([AppointmentStatus::PendingApproval, AppointmentStatus::InService, AppointmentStatus::Completed, AppointmentStatus::NoShow, AppointmentStatus::Cancelled]);

it('PK-38, D-696: pendaftaran menunggu persetujuan pada sesi lewat tetap dapat dibatalkan dari detail', function () {
    expect(($this->detail)(($this->make)(AppointmentStatus::PendingApproval))['actions']['cancel'])->toBeTrue();
});

it('PK-38, D-696: dokter murni melihat Tandai Tidak Hadir tetapi tidak Pindah jadwal pada pasien tersisa', function () {
    $json = ($this->detail)(($this->make)(AppointmentStatus::Waiting), $this->doctorUser);

    expect($json['actions'])->toMatchArray(['mark_no_show' => true, 'reschedule' => false, 'cancel' => false]);
});

it('PK-38, D-696: tanpa queue.manage Tandai Tidak Hadir tidak ditawarkan, Pindah jadwal mengikuti hak pindah', function () {
    $this->assistant->roles->each(fn ($role) => $role->revokePermissionTo('queue.manage'));
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->assistant = $this->assistant->fresh();

    expect(($this->detail)(($this->make)(AppointmentStatus::Registered))['actions'])->toMatchArray(['mark_no_show' => false, 'reschedule' => true, 'cancel' => false]);
});

it('PK-38, D-316, D-536, D-697: kotak kalender pasien tersisa tidak bisa diurutkan; Pindah jadwal termasuk Menunggu; sesi tidak "Atur urutan"', function () {
    ($this->make)(AppointmentStatus::Registered);
    ($this->make)(AppointmentStatus::Waiting);
    ($this->make)(AppointmentStatus::Late);

    $session = ($this->sessionOf)(($this->calendar)('2036-11-09'), $this->passed->id);

    expect($session['can_reorder'])->toBeFalse()
        ->and(array_map(fn (array $box): array => [$box['status'], $box['can_reorder'], $box['can_reschedule'], $box['can_drag']], $session['appointments']))
        ->toBe([['registered', false, true, true], ['waiting', false, true, true], ['late', false, true, true]]);
});

it('PK-38, D-697: pada sesi hari ini kotak Menunggu tetap bisa diurutkan dan tidak bisa dipindah', function () {
    ($this->make)(AppointmentStatus::Waiting, $this->today);

    $session = ($this->sessionOf)(($this->calendar)('2036-11-10'), $this->today->id);

    expect($session['can_reorder'])->toBeTrue()
        ->and([$session['appointments'][0]['can_reorder'], $session['appointments'][0]['can_reschedule']])->toBe([true, false]);
});

it('PK-38, D-697: pengganti menunggu persetujuan menghalangi Pindah jadwal pasien Menunggu pada sesi lewat', function () {
    $waiting = ($this->make)(AppointmentStatus::Waiting);
    Appointment::factory()->pendingApproval()->for($this->today, 'session')->create(['patient_id' => $waiting->patient_id, 'rescheduled_from_appointment_id' => $waiting->id]);

    $free = ($this->make)(AppointmentStatus::Waiting);

    $boxes = collect(($this->sessionOf)(($this->calendar)('2036-11-09'), $this->passed->id)['appointments'])->keyBy('id');

    expect($boxes[$free->id]['can_reschedule'])->toBeTrue()->and($boxes[$waiting->id]['can_reschedule'])->toBeFalse()
        ->and(($this->detail)($free)['actions']['reschedule'])->toBeTrue()->and(($this->detail)($waiting)['actions']['reschedule'])->toBeFalse();
});

it('PK-38, NFR-08, D-311: detail kalender pasien Menunggu tersisa hanya menambah satu query (pemeriksaan pengganti menunggu persetujuan, sama seperti pasien Terdaftar) dan tetap dalam anggaran JSON detail 40', function () {
    $onDay = ($this->make)(AppointmentStatus::Waiting, $this->today);
    $remaining = ($this->make)(AppointmentStatus::Waiting);
    ($this->detail)($onDay); // hangatkan izin dan middleware
    $measure = function (Appointment $appointment): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        ($this->detail)($appointment);
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    $onDayCount = $measure($onDay);
    $remainingCount = $measure($remaining);

    expect($remainingCount)->toBe($onDayCount + 1)->and($remainingCount)->toBeLessThanOrEqual(40);
});
