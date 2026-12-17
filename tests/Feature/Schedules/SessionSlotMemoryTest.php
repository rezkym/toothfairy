<?php

use App\Actions\Schedules\GenerateSessions;
use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;

/**
 * PK-25, SCHED-05, D-492, D-504, D-644 (domains/03-schedule-sessions/spec.md §4 Slot terbit dan penerbitan ulang, data.md §2): slot yang
 * pernah terbit diingat walau sesinya digeser, dipindah, atau dibatalkan, dan generator hanya menerbitkan slot yang belum mulai.
 *
 * Sekarang Minggu 2026-12-20 07.00 WIB. Jadwal Senin 08.00-12.00 WIB satu sesi (01.00-05.00 UTC); masa terbit satu bulan memuat lima
 * Senin: 21 dan 28 Desember, 4, 11, dan 18 Januari.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 00:00:00', 'UTC'));
    config(['clinic.booking_horizon_months' => 1]);
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->doctor->update(['late_after_minutes' => 15]); // PK-24, D-648: toleransi terisi agar form Tambah jadwal dan Buat sesi manual tidak memintanya
    $this->branch = Branch::factory()->withOpeningHours()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->schedule = PracticeSchedule::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'day_of_week' => 1,
        'start_time' => '08:00:00', 'end_time' => '12:00:00', 'session_duration_minutes' => 240,
    ]);
    $this->issueFirst = function (): AppointmentSession {
        expect(app(GenerateSessions::class)->handle())->toBe(5);

        return AppointmentSession::query()->orderBy('starts_at')->firstOrFail();
    };
    $this->patchSession = fn (AppointmentSession $session, array $changes) => $this->actingAs($this->owner)
        ->patchJson(route('staff.sessions.update', $session), $changes);
    $this->storeSession = fn (string $start, string $end) => $this->actingAs($this->owner)->postJson(route('staff.sessions.store'), [
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'date' => '2026-12-21', 'start_time' => $start, 'end_time' => $end, 'capacity' => 5,
    ]);
    $this->memory = fn (AppointmentSession $session): array => [
        $session->refresh()->issued_starts_at?->toDateTimeString(), $session->issued_ends_at?->toDateTimeString(),
    ];
    $this->duplicateMessage = ['start_time' => ['Dokter sudah memiliki sesi pada jam mulai ini. Silakan pilih jam lain.']];
    Log::spy();
});

it('PK-25, D-492: slot asal tidak terbit lagi sesudah sesinya digeser, dipindah tanggal, atau dibatalkan, dan ingatannya tetap', function (array $changes, string $startsAt) {
    $session = ($this->issueFirst)();

    ($this->patchSession)($session, $changes)->assertRedirect()->assertSessionHasNoErrors();

    expect(app(GenerateSessions::class)->handle())->toBe(0)
        ->and(AppointmentSession::query()->count())->toBe(5)
        ->and($session->refresh()->starts_at->toDateTimeString())->toBe($startsAt)
        ->and(($this->memory)($session))->toBe(['2026-12-21 01:00:00', '2026-12-21 05:00:00']);
    Log::shouldNotHaveReceived('warning');
})->with([
    'geser, masih beririsan dengan slot asal' => [['start_time' => '09:00', 'end_time' => '13:00'], '2026-12-21 02:00:00'],
    'geser, tidak beririsan dengan slot asal' => [['start_time' => '13:00', 'end_time' => '17:00'], '2026-12-21 06:00:00'],
    'pindah ke Selasa' => [['date' => '2026-12-22'], '2026-12-22 01:00:00'],
    'dibatalkan' => [['state' => 'cancelled'], '2026-12-21 01:00:00'],
]);

it('PK-25, D-492: slot asal tetap diingat sesudah sesi yang dimajukan ke tanggal lebih awal selesai', function () {
    $session = ($this->issueFirst)();
    ($this->patchSession)($session, ['date' => '2026-12-20', 'start_time' => '13:00', 'end_time' => '17:00'])->assertRedirect()->assertSessionHasNoErrors();
    $this->travelTo(CarbonImmutable::parse('2026-12-20 18:00:00', 'UTC')); // Senin 01.00 WIB; sesi Minggu 17.00 WIB sudah selesai.

    expect(app(GenerateSessions::class)->handle())->toBe(0);
    // Pemeriksa bentrok memakai ingatan yang sama: slot 21 Desember tidak akan terbit, jadi jamnya bebas.
    ($this->storeSession)('08:30', '11:30')->assertRedirect()->assertSessionHasNoErrors();
});

it('PK-25, D-492: slot yang dibatalkan tidak terbit lagi walau pola jadwal diubah lalu dikembalikan', function () {
    $session = ($this->issueFirst)();
    ($this->patchSession)($session, ['state' => 'cancelled'])->assertSessionHasNoErrors();
    $this->schedule->update(['start_time' => '13:00:00', 'end_time' => '17:00:00']);
    expect(app(GenerateSessions::class)->handle())->toBe(5);

    $this->schedule->update(['start_time' => '08:00:00', 'end_time' => '12:00:00']);

    expect(app(GenerateSessions::class)->handle())->toBe(0)
        ->and(AppointmentSession::query()->where('starts_at', '2026-12-21 01:00:00')->sole()->state)->toBe(SessionState::Cancelled);
});

it('PK-25, D-492, D-644: lama sesi berubah membuat slot lain, jadi slot berjam mulai sama dengan jam selesai berbeda terbit', function () {
    $session = ($this->issueFirst)();
    ($this->patchSession)($session, ['state' => 'cancelled'])->assertSessionHasNoErrors();
    $this->schedule->update(['session_duration_minutes' => 120]);

    expect(app(GenerateSessions::class)->handle())->toBe(2)
        ->and(AppointmentSession::query()->where('state', SessionState::Open)->where('starts_at', '<', '2026-12-22')->orderBy('starts_at')->get()
            ->map(fn (AppointmentSession $created): string => $created->starts_at->toDateTimeString())->all())
        ->toBe(['2026-12-21 01:00:00', '2026-12-21 03:00:00']);
});

it('PK-25, D-504: sesi manual di jam sesi Dibatalkan diterima walau jadwalnya masih aktif, dan generator tidak menambah apa pun', function () {
    $cancelled = ($this->issueFirst)();
    ($this->patchSession)($cancelled, ['state' => 'cancelled'])->assertSessionHasNoErrors();

    ($this->storeSession)('08:00', '12:00')->assertRedirect()->assertSessionHasNoErrors();

    $manual = AppointmentSession::query()->whereNull('practice_schedule_id')->sole();
    expect($manual->starts_at->toDateTimeString())->toBe('2026-12-21 01:00:00')
        ->and(($this->memory)($manual))->toBe([null, null])
        ->and(app(GenerateSessions::class)->handle())->toBe(0)
        ->and(AppointmentSession::query()->count())->toBe(6);
    Log::shouldNotHaveReceived('warning');
});

it('PK-25, D-644: sesi manual Dibatalkan di jam mulai yang sama tidak menahan slot yang belum pernah terbit', function () {
    AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'state' => SessionState::Cancelled,
        'starts_at' => '2026-12-21 01:00:00', 'ends_at' => '2026-12-21 05:00:00',
    ]);

    expect(app(GenerateSessions::class)->handle())->toBe(5)
        ->and(AppointmentSession::query()->where('starts_at', '2026-12-21 01:00:00')->whereNotNull('practice_schedule_id')->sole()->state)->toBe(SessionState::Open);
    Log::shouldNotHaveReceived('warning');
});

it('PK-25, D-492: sesi hasil jadwal dapat digeser berkali-kali tanpa ditolak slot asalnya sendiri', function () {
    $session = ($this->issueFirst)();

    foreach ([['08:30', '12:30'], ['08:15', '12:15'], ['08:00', '12:00']] as [$start, $end]) {
        ($this->patchSession)($session, ['start_time' => $start, 'end_time' => $end])->assertRedirect()->assertSessionHasNoErrors();
    }

    expect(app(GenerateSessions::class)->handle())->toBe(0)->and(AppointmentSession::query()->count())->toBe(5);
});

it('PK-25, D-644: membuka kembali sesi Dibatalkan yang jamnya sudah dipakai ditolak dengan galat biasa', function () {
    $cancelled = ($this->issueFirst)();
    ($this->patchSession)($cancelled, ['state' => 'cancelled'])->assertSessionHasNoErrors();
    ($this->storeSession)('08:00', '12:00')->assertSessionHasNoErrors();

    ($this->patchSession)($cancelled, ['state' => 'open'])->assertUnprocessable()->assertJsonPath('errors', $this->duplicateMessage);

    expect($cancelled->refresh()->state)->toBe(SessionState::Cancelled);
});

it('PK-25, D-644: sesi lain yang masuk sesudah pemeriksaan tetap menjadi galat biasa lewat penjaga unik', function () {
    $session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'state' => SessionState::Cancelled,
        'starts_at' => '2026-12-22 01:00:00', 'ends_at' => '2026-12-22 05:00:00',
    ]);
    Event::listen('eloquent.updating: '.AppointmentSession::class, fn () => DB::table('appointment_sessions')->insert([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'starts_at' => '2026-12-22 01:00:00', 'ends_at' => '2026-12-22 02:00:00', 'capacity' => 1,
    ]));

    ($this->patchSession)($session, ['state' => 'open'])->assertUnprocessable()->assertJsonPath('errors', $this->duplicateMessage);

    expect($session->refresh()->state)->toBe(SessionState::Cancelled);
});

it('PK-25, D-644: sesi Dibatalkan boleh dipindah ke jam mulai sesi lain selama tetap Dibatalkan', function () {
    $session = ($this->issueFirst)();
    ($this->patchSession)($session, ['state' => 'cancelled'])->assertSessionHasNoErrors();

    ($this->patchSession)($session, ['date' => '2026-12-28'])->assertRedirect()->assertSessionHasNoErrors();
    ($this->patchSession)($session, ['state' => 'closed'])->assertUnprocessable()->assertJsonPath('errors', $this->duplicateMessage);
});

it('PK-25, D-492, D-644: geser, batal, buka kembali, dan input sisipan tidak mengubah ingatan slot; sesi manual tidak punya ingatan', function () {
    $session = ($this->issueFirst)();
    $injected = ['issued_starts_at' => '2030-01-01 00:00:00', 'issued_ends_at' => '2030-01-01 01:00:00'];

    foreach ([['start_time' => '09:00', 'end_time' => '13:00'], ['state' => 'cancelled'], ['state' => 'open'], ['capacity' => 3]] as $changes) {
        ($this->patchSession)($session, $changes + $injected)->assertRedirect()->assertSessionHasNoErrors();
        expect(($this->memory)($session))->toBe(['2026-12-21 01:00:00', '2026-12-21 05:00:00']);
    }

    $manual = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'starts_at' => '2026-12-23 01:00:00', 'ends_at' => '2026-12-23 02:00:00',
    ]);
    ($this->patchSession)($manual, ['start_time' => '10:00', 'end_time' => '11:00'] + $injected)->assertRedirect()->assertSessionHasNoErrors();
    expect(($this->memory)($manual))->toBe([null, null]);
});

it('PK-25, D-504: hanya slot yang mulai sesudah sekarang yang terbit; slot lewat, berjalan, dan tepat sekarang tidak, dalam zona cabang', function (string $timezone, string $localNow, array $expectedStarts) {
    config(['clinic.booking_horizon_months' => 0]);
    $this->branch->update(['timezone' => $timezone]);
    $this->schedule->update(['end_time' => '10:00:00', 'session_duration_minutes' => 30]);
    $this->travelTo(CarbonImmutable::parse('2026-12-21 '.$localNow, $timezone)->setTimezone('UTC'));

    expect(app(GenerateSessions::class)->handle())->toBe(count($expectedStarts))
        ->and(AppointmentSession::query()->orderBy('starts_at')->get()
            ->map(fn (AppointmentSession $session): string => $session->starts_at->setTimezone($timezone)->format('H:i'))->all())->toBe($expectedStarts);
    Log::shouldNotHaveReceived('warning');
})->with(['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura'])->with([
    'sebelum semua slot' => ['07:59:59', ['08:00', '08:30', '09:00', '09:30']],
    'tepat jam mulai slot ketiga' => ['09:00:00', ['09:30']],
    'slot ketiga berjalan' => ['09:10:00', ['09:30']],
    'satu detik sebelum slot terakhir' => ['09:29:59', ['09:30']],
    'sesudah semua slot' => ['10:00:00', []],
]);
