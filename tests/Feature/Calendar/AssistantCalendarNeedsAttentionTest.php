<?php

use App\Enums\AppointmentStatus;
use App\Enums\SessionAttentionReason;
use App\Http\Requests\Staff\AssistantCalendarRequest;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Support\AssistantCalendarData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

// PK-26 tampilan, jenis 1 (D-529, D-561): prop `needsAttention` di kalender asisten (staff/assistant-dashboard); kontrak:
// project_doc/domains/08-assistant-calendar/backend.md §5 dan ui.md §2.2, §2.11; isi sama dengan dashboard petugas
// (project_doc/domains/04-booking/ui.md §2.7). Harapan diambil dari dokumen, bukan dari kode.
beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:00:00', 'UTC')); // Senin 08.00 WIB
    $this->doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->doctorUser->doctor()->sole();
    $this->doctor->update(['display_name' => 'drg. Sari']);
    $this->branch = Branch::factory()->create(['name' => 'Padang', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->rina = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $this->makeSession = fn (array $attributes = [], ?Doctor $doctor = null): AppointmentSession => AppointmentSession::factory()
        ->needingAttention(SessionAttentionReason::PatternChanged)->create([
            'doctor_id' => ($doctor ?? $this->doctor)->id, 'branch_id' => $this->branch->id,
            'starts_at' => '2036-11-12 02:00:00', 'ends_at' => '2036-11-12 03:00:00', 'capacity' => 5, ...$attributes,
        ]);
    $this->withPatients = function (AppointmentSession $session, int $count = 1) {
        $offset = $session->appointments()->count();

        return Appointment::factory()->count($count)->registered()->sequence(fn ($sequence) => [
            'queue_number' => $offset + $sequence->index + 1, 'sort_order' => $offset + $sequence->index + 1,
        ])->for($session, 'session')->create();
    };
    $this->remaining = fn (): Appointment => Appointment::factory()->registered()->for(AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'capacity' => 5,
        'starts_at' => '2036-11-08 02:00:00', 'ends_at' => '2036-11-08 03:00:00',
    ]), 'session')->create(['status' => AppointmentStatus::Waiting, 'queue_number' => 1, 'sort_order' => 1]);
    $this->calendar = fn (User $user) => $this->actingAs($user)->get('/staff/dashboard')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('staff/assistant-dashboard', false))->inertiaProps();
});

it('PK-26, D-529: asisten murni dengan schedules.manage menerima needsAttention.sessions dengan isi yang sama dengan dashboard dokter', function () {
    $session = ($this->makeSession)();
    ($this->withPatients)($session, 2);

    $calendar = ($this->calendar)($this->rina)['needsAttention'];
    $dashboard = $this->actingAs($this->doctorUser)->get('/staff/dashboard')->assertOk()->inertiaProps()['needsAttention'];

    expect($calendar['sessions']['total'])->toBe(1)
        ->and($calendar['sessions']['rows'][0])->toMatchArray([
            'session_id' => $session->id, 'date' => '2036-11-12', 'date_label' => 'Rabu, 12 November 2036', 'time_label' => '09.00–10.00 WIB',
            'doctor_name' => 'drg. Sari', 'branch_name' => 'Padang', 'appointment_count' => 2, 'reason_label' => 'Jadwal rutin diubah',
        ])
        ->and($calendar)->toBe($dashboard);
});

it('PK-26, D-529: asisten tanpa penugasan ke dokter itu (Dewi) menerima daftar kosong, bukan sesi dokter lain', function () {
    ($this->withPatients)(($this->makeSession)());
    $dewi = User::factory()->assistantOf(User::factory()->doctor()->create()->doctor()->sole(), $this->branch)->withCurrentConsent()->create();

    $needsAttention = ($this->calendar)($dewi)['needsAttention']['sessions'];

    expect($needsAttention['rows'])->toBe([])->and($needsAttention['total'])->toBe(0);
});

it('PK-26: tanpa izin schedules.manage prop tidak dikirim', function () {
    ($this->withPatients)(($this->makeSession)());
    Role::findByName('assistant')->revokePermissionTo('schedules.manage');

    expect(($this->calendar)($this->rina))->not->toHaveKey('needsAttention');
});

// PK-38: kartu di kalender tetap hanya bagi pemegang `schedules.manage` (project_doc/domains/08-assistant-calendar/spec.md §4.14 butir 4, D-529);
// jenis pasien tersisa di dalamnya dibatasi lingkup antrean (project_doc/domains/04-booking/spec.md §4.13 butir 6).
it('PK-38, D-529, D-698: di kalender, tanpa schedules.manage walau punya queue.manage needsAttention tidak ada sama sekali', function () {
    ($this->remaining)();
    Role::findByName('assistant')->revokePermissionTo('schedules.manage');

    expect(($this->calendar)($this->rina))->not->toHaveKey('needsAttention');
});

it('PK-38, D-529, D-698: di kalender, schedules.manage tanpa queue.manage hanya menerima needsAttention.sessions', function () {
    ($this->withPatients)(($this->makeSession)());
    ($this->remaining)();
    Role::findByName('assistant')->revokePermissionTo('queue.manage');

    $needsAttention = ($this->calendar)($this->rina)['needsAttention'];

    expect(array_keys($needsAttention))->toBe(['sessions'])->and($needsAttention['sessions']['total'])->toBe(1);
});

it('PK-38, D-529, D-698: di kalender, schedules.manage dan queue.manage menerima dua kunci', function () {
    ($this->withPatients)(($this->makeSession)());
    ($this->remaining)();

    $needsAttention = ($this->calendar)($this->rina)['needsAttention'];

    expect(array_keys($needsAttention))->toBe(['sessions', 'appointments'])
        ->and($needsAttention['sessions']['total'])->toBe(1)->and($needsAttention['appointments']['total'])->toBe(1);
});

it('PK-26: sesi tanpa pemakai kuota, Dibatalkan, atau berakhir tidak masuk total', function () {
    ($this->withPatients)(($this->makeSession)());
    Appointment::factory()->registered()->for(($this->makeSession)(['starts_at' => '2036-11-13 02:00:00', 'ends_at' => '2036-11-13 03:00:00']), 'session')
        ->create(['status' => AppointmentStatus::NoShow]);
    ($this->withPatients)(($this->makeSession)(['starts_at' => '2036-11-09 02:00:00', 'ends_at' => '2036-11-09 03:00:00']));

    expect(($this->calendar)($this->rina)['needsAttention']['sessions']['total'])->toBe(1);
});

it('PK-26, NFR-08, D-311: anggaran query kalender tetap (halaman paling banyak 14, AssistantCalendarData paling banyak 12) dengan sesi bertanda', function () {
    $user = $this->rina;
    ($this->withPatients)(($this->makeSession)(), 2);
    $this->actingAs($user)->get('/staff/dashboard')->assertOk(); // Hangatkan izin dan middleware.
    $measure = function () use ($user): array {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $props = $this->get('/staff/dashboard')->assertOk()->inertiaProps();
        $page = count(DB::getQueryLog());
        DB::flushQueryLog();
        $request = AssistantCalendarRequest::create('/staff/dashboard', 'GET');
        $request->setUserResolver(fn () => $user)->setContainer(app())->setRedirector(app('redirect'))->validateResolved();
        app(AssistantCalendarData::class)->build($user, $request);
        $data = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$props, $page, $data];
    };
    [$small, $smallPage, $smallData] = $measure();
    foreach (range(1, 8) as $index) {
        $doctor = User::factory()->doctor()->withCurrentConsent()->create()->doctor()->sole();
        DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $this->branch->id]);
        DoctorAssistantAssignment::factory()->create([
            'assistant_user_id' => $user->id, 'doctor_id' => $doctor->id, 'branch_id' => $this->branch->id, 'status' => 'active', 'configured_at' => now(),
        ]);
        ($this->withPatients)(($this->makeSession)(doctor: $doctor), 2);
    }
    [$large, $largePage, $largeData] = $measure();

    expect($small['needsAttention']['sessions']['total'])->toBe(1)->and($large['needsAttention']['sessions']['total'])->toBe(9)
        ->and($largePage)->toBe($smallPage)->and($largeData)->toBe($smallData)
        ->and($largeData)->toBeLessThanOrEqual(12)->and($largePage)->toBeLessThanOrEqual(14);
});

it('PK-26, D-670: baris keluar dari kartu kalender setelah sesinya digeser ke dalam jam buka; jumlah query halaman tetap (paling banyak 14)', function () {
    $branch = Branch::factory()->withOpeningHours('08:00', '16:00')->create(['name' => 'Bukittinggi', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id]);
    DoctorAssistantAssignment::factory()->create([
        'assistant_user_id' => $this->rina->id, 'doctor_id' => $this->doctor->id, 'branch_id' => $branch->id, 'status' => 'active', 'configured_at' => now(),
    ]);
    $session = AppointmentSession::factory()->needingAttention(SessionAttentionReason::OutsideOpeningHours)->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $branch->id, 'capacity' => 5,
        'starts_at' => '2036-11-12 10:00:00', 'ends_at' => '2036-11-12 11:00:00',
    ]);
    ($this->withPatients)($session);
    $measure = function (): array {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $props = ($this->calendar)($this->rina);
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        return [$props['needsAttention']['sessions']['total'], count($log)];
    };
    ($this->calendar)($this->rina); // Hangatkan izin dan middleware.
    [$before, $queriesBefore] = $measure();

    $this->patchJson(route('staff.sessions.update', $session), ['start_time' => '15:00', 'end_time' => '16:00', 'whatsapp_send' => false])->assertRedirect()->assertSessionHasNoErrors();
    [$after, $queriesAfter] = $measure();

    expect($before)->toBe(1)->and($after)->toBe(0)->and($queriesAfter)->toBe($queriesBefore)->and($queriesAfter)->toBeLessThanOrEqual(14);
});
