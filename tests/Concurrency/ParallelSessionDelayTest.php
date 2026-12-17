<?php

use App\Actions\Queue\StartAppointmentService;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\SessionDelayHistory;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/**
 * domains/03-schedule-sessions/data.md §3: memasang jadwal mundur mengunci baris dokter bersama lebih dulu, lalu semua sesinya dalam satu
 * SELECT urut id, sehingga dua pemasangan pada sesi yang sama berurutan, pemasangan dengan sesi berikutnya tidak bertabrakan dengan Panggil
 * dokter yang sama, dan Selesai pasien terakhir tidak meninggalkan tanda yang hidup lagi. Urutan antarproses dibuat tetap dengan berkas
 * penanda di dalam transaksi. Evaluasi Terlambat (`MarkLateAppointments`) membaca jadwal mundur dari baris sesi yang terkunci, sehingga
 * pemasangan dan evaluasi yang serentak menghasilkan satu hasil yang pasti (domains/05-queue/spec.md §7, D-780).
 *
 * Rabu 16 Desember 2026 pukul 09.20 WIB. drg. Sari praktik 09.00–12.00 dan 16.00–19.00 di cabang Padang; Asisten Rina pasangannya.
 */
const DELAY_SESSION_LOCKED = '/^select \* from `appointment_sessions` .*for update$/';
const DELAY_DOCTOR_SHARED = '/from `doctors` .*lock in share mode$/';
const DELAY_DOCTOR_EXCLUSIVE = '/from `doctors` .*for update$/';
/** Pemilihan kandidat evaluasi Terlambat: selesai tanpa kunci sebelum evaluasi menunggu kunci sesi. */
const LATE_CANDIDATES_SELECTED = '/^select `id` from `appointment_sessions` where `state` = \\?/';
/** Batas tunggu pemegang kunci pada penanda lawan; lawan yang menunggu kunci tidak pernah menulis penandanya selama kunci dipegang. */
const DELAY_HOLD_LIMIT_MS = 1_000;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 09:20', 'Asia/Jakarta')->utc());
    expect(app()->environment())->toBe('testing')
        ->and(DB::connection()->getDriverName())->toBe('mysql')
        ->and(DB::connection()->getDatabaseName())->toBe('toothfairy_poli_gigi_testing');
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Akun Sari Uji']);
    $this->sari = $this->owner->doctor()->sole();
    $padang = Branch::factory()->withOpeningHours('07:00', '21:00')->create(['name' => 'Padang Uji', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->sari->id, 'branch_id' => $padang->id]);
    $this->rina = User::factory()->assistantOf($this->sari, $padang)->withCurrentConsent()->create(['name' => 'Rina Uji']);
    $makeSession = function (string $start, string $end) use ($padang): AppointmentSession {
        $schedule = PracticeSchedule::factory()->create([
            'doctor_id' => $this->sari->id, 'branch_id' => $padang->id, 'day_of_week' => 3,
            'start_time' => $start.':00', 'end_time' => $end.':00', 'session_duration_minutes' => 180,
        ]);

        return AppointmentSession::factory()->create([
            'doctor_id' => $this->sari->id, 'branch_id' => $padang->id, 'practice_schedule_id' => $schedule->id, 'queue_version' => 3,
            'starts_at' => CarbonImmutable::parse('2026-12-16 '.$start, 'Asia/Jakarta')->utc(), 'ends_at' => CarbonImmutable::parse('2026-12-16 '.$end, 'Asia/Jakarta')->utc(),
        ]);
    };
    $this->morning = $makeSession('09:00', '12:00');
    $this->evening = $makeSession('16:00', '19:00');
    $this->book = fn (AppointmentSession $session, AppointmentStatus $status, int $number = 1): Appointment => Appointment::factory()->registered()
        ->create(['appointment_session_id' => $session->id, 'status' => $status, 'queue_number' => $number, 'sort_order' => $number]);
    $this->markers = [];
    $this->marker = function (): string {
        return $this->markers[] = sys_get_temp_dir().'/session-delay-'.Str::uuid();
    };
    /**
     * Pemegang (`holder`) berhenti sesudah query yang cocok dengan `$holderAfter` sampai lawannya (`rival`) mencapai `$rivalAfter`, paling
     * lama batas tunggu; lawan baru mulai sesudah tanda pemegang tertulis.
     *
     * @param  array{0: string, 1: int, 2: array<string, mixed>}  $holder  [mode, id petugas, data]
     * @param  array{0: string, 1: int, 2: array<string, mixed>}  $rival
     * @return array{holder: array<string, mixed>, rival: array<string, mixed>}
     */
    $this->runPair = function (array $holder, string $holderAfter, array $rival, string $rivalAfter): array {
        [$holderReached, $rivalReached] = [($this->marker)(), ($this->marker)()];
        $commands = [
            'holder' => [$holder, ['after' => $holderAfter, 'signal' => $holderReached, 'hold_until' => $rivalReached, 'hold_ms' => DELAY_HOLD_LIMIT_MS]],
            'rival' => [$rival, ['wait_for' => $holderReached, 'after' => $rivalAfter, 'signal' => $rivalReached]],
        ];
        $results = Process::pool(function (Pool $pool) use ($commands): void {
            foreach ($commands as $name => [[$mode, $actorId, $data], $order]) {
                $pool->as($name)->path(base_path())->env([
                    'APP_ENV' => 'testing', 'APP_MAINTENANCE_DRIVER' => 'file', 'DB_CONNECTION' => 'mysql',
                    'DB_DATABASE' => 'toothfairy_poli_gigi_testing', 'DB_URL' => '', 'CACHE_STORE' => 'array',
                    'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array',
                ])->input(now()->toIso8601String())->command([
                    PHP_BINARY, base_path('tests/Support/attempt-session-delay.php'), $mode, (string) $actorId,
                    json_encode((object) $data, JSON_THROW_ON_ERROR), json_encode((object) $order, JSON_THROW_ON_ERROR),
                ]);
            }
        })->start()->wait();

        $outputs = [];
        foreach (array_keys($commands) as $name) {
            // Galat server (mis. deadlock 1213) membuat proses keluar dengan kode 1; pesannya dibawa ke asersi.
            expect($results[$name]->exitCode())->toBe(0, "{$name}: ".substr($results[$name]->errorOutput(), 0, 400));
            $outputs[$name] = json_decode($results[$name]->output(), true, flags: JSON_THROW_ON_ERROR);
            $detail = json_encode($outputs[$name], JSON_UNESCAPED_SLASHES);
            expect($outputs[$name]['database'])->toBe('toothfairy_poli_gigi_testing', "{$name}: {$detail}")
                ->and($outputs[$name]['signalled'])->toBeTrue("{$name} tidak pernah mencapai titik tunggu: {$detail}");
        }

        return $outputs;
    };
});

afterEach(function () {
    foreach ($this->markers as $marker) {
        if (file_exists($marker)) {
            unlink($marker);
        }
    }
});

it('domains/03-schedule-sessions/data.md §3: dua pemasangan serentak pada sesi yang sama berurutan, riwayat set lalu changed, versi +2', function () {
    ($this->book)($this->morning, AppointmentStatus::Registered);

    $outputs = ($this->runPair)(
        ['delay', $this->rina->id, ['session_id' => $this->morning->id, 'minutes' => 20, 'apply_to_following' => false]], DELAY_SESSION_LOCKED,
        ['delay', $this->owner->id, ['session_id' => $this->morning->id, 'minutes' => 30, 'apply_to_following' => false]], DELAY_DOCTOR_SHARED,
    );

    expect($outputs['holder']['accepted'])->toBeTrue()->and($outputs['rival']['accepted'])->toBeTrue()
        ->and(SessionDelayHistory::query()->orderBy('id')->get()->map->only(['old_minutes', 'new_minutes', 'actor_user_id'])->all())->toBe([
            ['old_minutes' => null, 'new_minutes' => 20, 'actor_user_id' => $this->rina->id],
            ['old_minutes' => 20, 'new_minutes' => 30, 'actor_user_id' => $this->owner->id],
        ])
        ->and(SessionDelayHistory::query()->orderBy('id')->pluck('action')->map->value->all())->toBe(['set', 'changed'])
        ->and($this->morning->refresh()->delay_minutes)->toBe(30)->and($this->morning->queue_version)->toBe(5);
})->repeat(2);

it('domains/03-schedule-sessions/data.md §3: pemasangan dengan sesi berikutnya dan Panggil dokter yang sama berhasil keduanya dalam dua urutan mulai', function (string $first) {
    ($this->book)($this->evening, AppointmentStatus::Registered);
    $called = ($this->book)($this->morning, AppointmentStatus::Waiting);
    $delay = ['delay', $this->rina->id, ['session_id' => $this->morning->id, 'minutes' => 40, 'apply_to_following' => true]];
    $call = ['call', $this->owner->id, ['appointment_id' => $called->id]];

    $outputs = $first === 'pasang'
        ? ($this->runPair)($delay, DELAY_SESSION_LOCKED, $call, DELAY_DOCTOR_EXCLUSIVE)
        : ($this->runPair)($call, DELAY_SESSION_LOCKED, $delay, DELAY_DOCTOR_SHARED);

    expect($outputs['holder']['accepted'])->toBeTrue()->and($outputs['rival']['accepted'])->toBeTrue()
        ->and($called->refresh()->status)->toBe(AppointmentStatus::InService)
        ->and($this->morning->refresh()->delay_minutes)->toBe(40)->and($this->evening->refresh()->delay_minutes)->toBe(40)
        ->and($this->morning->queue_version)->toBe(5)->and($this->evening->queue_version)->toBe(4)
        ->and(SessionDelayHistory::query()->count())->toBe(2);
})->with(['pasang dulu' => 'pasang', 'Panggil dulu' => 'panggil']);

it('D-707: pemasangan lawan Selesai pasien terakhir tidak meninggalkan tanda yang hidup lagi, dalam dua urutan mulai', function (string $first) {
    $last = ($this->book)($this->morning, AppointmentStatus::Waiting);
    app(StartAppointmentService::class)->handle($last, $this->owner);
    $delay = ['delay', $this->rina->id, ['session_id' => $this->morning->id, 'minutes' => 40, 'apply_to_following' => false]];
    $complete = ['complete', $this->owner->id, ['appointment_id' => $last->id]];

    $outputs = $first === 'pasang'
        ? ($this->runPair)($delay, DELAY_SESSION_LOCKED, $complete, DELAY_SESSION_LOCKED)
        : ($this->runPair)($complete, DELAY_SESSION_LOCKED, $delay, DELAY_DOCTOR_SHARED);

    $delayOutput = $first === 'pasang' ? $outputs['holder'] : $outputs['rival'];
    expect($last->refresh()->status)->toBe(AppointmentStatus::Completed)
        ->and($this->morning->refresh()->delay_minutes)->toBeNull()->and($this->morning->delay_set_at)->toBeNull()
        ->and($delayOutput['accepted'] ? [] : $delayOutput['errors'])->toBe($delayOutput['accepted'] ? [] : ['status' => ['Belum ada pasien di sesi ini.']])
        ->and(SessionDelayHistory::query()->count())->toBe($delayOutput['accepted'] ? 1 : 0);
    ($this->book)($this->morning, AppointmentStatus::Registered, 2);
    expect($this->getJson('/polling/sessions/'.$this->morning->id.'/summary')->assertOk()->json('delay_minutes'))->toBeNull();
})->with(['pasang dulu' => 'pasang', 'Selesai dulu' => 'selesai']);

it('D-780: evaluasi Terlambat membaca jadwal mundur dari baris sesi terkunci dalam dua urutan mulai (toleransi 15, menit 40, pukul 09.20)', function (string $first) {
    $this->sari->update(['late_after_minutes' => 15]);
    $patient = ($this->book)($this->morning, AppointmentStatus::Registered);
    $patient->update(['approved_at' => CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta')->utc()]);
    $delay = ['delay', $this->rina->id, ['session_id' => $this->morning->id, 'minutes' => 40, 'apply_to_following' => false]];
    $late = ['late', $this->owner->id, ['session_id' => $this->morning->id]];

    $outputs = $first === 'pasang'
        ? ($this->runPair)($delay, DELAY_SESSION_LOCKED, $late, LATE_CANDIDATES_SELECTED)
        : ($this->runPair)($late, DELAY_SESSION_LOCKED, $delay, DELAY_DOCTOR_SHARED);

    expect($outputs['holder']['accepted'])->toBeTrue()->and($outputs['rival']['accepted'])->toBeTrue()
        ->and($this->morning->refresh()->delay_minutes)->toBe(40)
        ->and($patient->refresh()->status)->toBe($first === 'pasang' ? AppointmentStatus::Registered : AppointmentStatus::Late)
        ->and($this->morning->queue_version)->toBe($first === 'pasang' ? 4 : 5);
})->with(['pasang dulu' => 'pasang', 'evaluasi dulu' => 'evaluasi']);
