<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\PracticeSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

/**
 * D-691, domains/04-booking/data.md §3: batal pendaftaran, pindah jadwal, dan setujui pengganti mengunci dokter lebih dulu seperti
 * simpan sesi dan Panggil. Tanpa itu, dua petugas yang bekerja bersamaan pada sesi yang sama membuat salah satu simpanan gagal dengan
 * galat server (deadlock 1213): pendaftaran memegang sesi lalu meminta kunci bersama dokter lewat catatan aktivitas, sedangkan lawannya
 * memegang dokter lalu meminta sesi. Urutan antarproses dibuat tetap dengan berkas penanda di dalam transaksi.
 *
 * Sekarang Senin 21 Desember 2026 pukul 07.30 WIB. Cabang Padang buka setiap hari 07.00-21.00; drg. Sari praktik Senin 08.00-11.00
 * dan drg. Dewi punya sesi sesudahnya.
 */
const LOCK_ORDER_SESSION_LOCKED = '/^select \* from `appointment_sessions` .*for update$/';
const LOCK_ORDER_DOCTOR_LOCKED = '/from `doctors` .*for update$/';
/** Batas tunggu pemegang sesi pada penanda lawan; sesudah perbaikan lawan menunggu kunci dokter dan tidak pernah menulis penandanya. */
const LOCK_ORDER_HOLD_LIMIT_MS = 1_000;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 00:30:00', 'UTC'));
    config(['clinic.booking_horizon_months' => 1]);
    expect(app()->environment())->toBe('testing')
        ->and(DB::connection()->getDriverName())->toBe('mysql')
        ->and(DB::connection()->getDatabaseName())->toBe('toothfairy_poli_gigi_testing');
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Akun Sari Uji']);
    $this->sari = $this->owner->doctor()->sole();
    $this->sari->update(['late_after_minutes' => 15]);
    $this->dewi = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Akun Dewi Uji'])->doctor()->sole();
    $this->padang = Branch::factory()->withOpeningHours('07:00', '21:00')->create(['name' => 'Padang Uji', 'timezone' => 'Asia/Jakarta']);
    $this->admin = User::factory()->adminOf($this->padang)->withCurrentConsent()->create(['name' => 'Admin Padang Uji']);
    foreach ([$this->sari, $this->dewi] as $doctor) {
        DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $this->padang->id]);
    }
    PracticeSchedule::factory()->create([
        'doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'day_of_week' => 1,
        'start_time' => '08:00:00', 'end_time' => '11:00:00', 'session_duration_minutes' => 60, 'default_capacity' => 5,
    ]);
    $this->sariSession = AppointmentSession::factory()->create([
        'doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'starts_at' => '2026-12-21 01:00:00', 'ends_at' => '2026-12-21 02:00:00',
    ]);
    $this->dewiSession = AppointmentSession::factory()->create([
        'doctor_id' => $this->dewi->id, 'branch_id' => $this->padang->id, 'starts_at' => '2026-12-21 03:00:00', 'ends_at' => '2026-12-21 04:00:00',
    ]);
    $this->book = fn (AppointmentSession $session, AppointmentStatus $status = AppointmentStatus::Registered, int $number = 1, string $patient = 'Budi Uji'): Appointment => Appointment::factory()->registered()
        ->for(Patient::factory()->create(['name' => $patient]))->create(['appointment_session_id' => $session->id, 'status' => $status, 'queue_number' => $number, 'sort_order' => $number]);
    $this->markers = [];
    $this->marker = function (): string {
        return $this->markers[] = sys_get_temp_dir().'/lock-order-'.Str::uuid();
    };
    /**
     * Pemegang sesi (`holder`) berhenti sesudah mengunci sesi sampai lawannya (`rival`, simpan sesi atau Panggil) memegang dokter,
     * paling lama batas tunggu; lawan baru mulai sesudah sesi terpegang.
     *
     * @param  array{0: string, 1: int, 2: array<string, mixed>}  $holder  [mode, id petugas, data]
     * @param  array{0: string, 1: int, 2: array<string, mixed>}  $rival
     * @return array{holder: array<string, mixed>, rival: array<string, mixed>}
     */
    $this->runPair = function (array $holder, array $rival): array {
        [$sessionHeld, $doctorHeld] = [($this->marker)(), ($this->marker)()];
        $commands = [
            'holder' => [$holder, ['after' => LOCK_ORDER_SESSION_LOCKED, 'signal' => $sessionHeld, 'hold_until' => $doctorHeld, 'hold_ms' => LOCK_ORDER_HOLD_LIMIT_MS]],
            'rival' => [$rival, ['wait_for' => $sessionHeld, 'after' => LOCK_ORDER_DOCTOR_LOCKED, 'signal' => $doctorHeld]],
        ];
        $results = Process::pool(function (Pool $pool) use ($commands): void {
            foreach ($commands as $name => [[$mode, $actorId, $data], $order]) {
                $pool->as($name)->path(base_path())->env([
                    'APP_ENV' => 'testing', 'APP_MAINTENANCE_DRIVER' => 'file', 'DB_CONNECTION' => 'mysql',
                    'DB_DATABASE' => 'toothfairy_poli_gigi_testing', 'DB_URL' => '', 'CACHE_STORE' => 'array',
                    'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array',
                ])->input(now()->toIso8601String())->command([
                    PHP_BINARY, base_path('tests/Support/attempt-appointment-lock-order.php'), $mode, (string) $actorId,
                    json_encode((object) $data, JSON_THROW_ON_ERROR), json_encode((object) $order, JSON_THROW_ON_ERROR),
                ]);
            }
        })->start()->wait();

        $outputs = [];
        foreach (array_keys($commands) as $name) {
            // Galat server (mis. 1213) membuat proses keluar dengan kode 1; pesannya dibawa ke asersi.
            expect($results[$name]->exitCode())->toBe(0, "{$name}: ".substr($results[$name]->errorOutput(), 0, 400));
            $outputs[$name] = json_decode($results[$name]->output(), true, flags: JSON_THROW_ON_ERROR);
            // Keluaran proses ikut pesan galat agar terbaca hanya bila gagal.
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

it('D-691: batal pendaftaran petugas dan geser jam sesi yang sama berurutan tanpa galat server', function () {
    $cancelled = ($this->book)($this->sariSession);
    ($this->book)($this->sariSession, AppointmentStatus::Waiting, 2, 'Citra Uji');

    $outputs = ($this->runPair)(
        ['cancel', $this->owner->id, ['appointment_id' => $cancelled->id]],
        ['shift', $this->owner->id, ['session_id' => $this->sariSession->id]],
    );

    expect($outputs['holder']['accepted'])->toBeTrue()->and($outputs['holder']['errors'])->toBe([])
        ->and($cancelled->refresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and(Activity::query()->where('description', 'cancel_appointment')->count())->toBe(1)
        ->and($this->sariSession->refresh()->starts_at->toDateTimeString())->toBe($outputs['rival']['accepted'] ? '2026-12-21 08:00:00' : '2026-12-21 01:00:00');
})->repeat(3);

it('D-691: batal pendaftaran petugas dan Panggil pasien lain di sesi itu berurutan tanpa galat server', function () {
    $cancelled = ($this->book)($this->sariSession);
    $called = ($this->book)($this->sariSession, AppointmentStatus::Waiting, 2, 'Citra Uji');

    $outputs = ($this->runPair)(
        ['cancel', $this->owner->id, ['appointment_id' => $cancelled->id]],
        ['call', $this->owner->id, ['appointment_id' => $called->id]],
    );

    expect($outputs['holder']['accepted'])->toBeTrue()->and($outputs['holder']['errors'])->toBe([])
        ->and($cancelled->refresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and(Activity::query()->where('description', 'cancel_appointment')->count())->toBe(1)
        ->and($called->refresh()->status)->toBe($outputs['rival']['accepted'] ? AppointmentStatus::InService : AppointmentStatus::Waiting);
})->repeat(3);

it('D-691: pindah jadwal petugas ke sesi dokter lain dan geser jam sesi asal berurutan tanpa galat server', function () {
    $original = ($this->book)($this->sariSession);

    $outputs = ($this->runPair)(
        ['reschedule', $this->admin->id, ['appointment_id' => $original->id, 'session_id' => $this->dewiSession->id]],
        ['shift', $this->owner->id, ['session_id' => $this->sariSession->id]],
    );

    expect($outputs['holder']['accepted'])->toBeTrue()->and($outputs['holder']['errors'])->toBe([])
        ->and($original->refresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and(Appointment::query()->where('rescheduled_from_appointment_id', $original->id)->where('appointment_session_id', $this->dewiSession->id)->count())->toBe(1)
        ->and(Activity::query()->where('description', 'reschedule_appointment')->count())->toBe(1)
        ->and($this->sariSession->refresh()->starts_at->toDateTimeString())->toBe($outputs['rival']['accepted'] ? '2026-12-21 08:00:00' : '2026-12-21 01:00:00');
})->repeat(3);

it('D-691: setujui pendaftaran pengganti dan geser jam sesi asal berurutan tanpa galat server', function () {
    $original = ($this->book)($this->sariSession);
    $replacement = Appointment::factory()->pendingApproval()->create([
        'patient_id' => $original->patient_id, 'appointment_session_id' => $this->dewiSession->id, 'rescheduled_from_appointment_id' => $original->id,
    ]);

    $outputs = ($this->runPair)(
        ['approve', $this->admin->id, ['appointment_id' => $replacement->id]],
        ['shift', $this->owner->id, ['session_id' => $this->sariSession->id]],
    );

    expect($outputs['holder']['accepted'])->toBeTrue()->and($outputs['holder']['errors'])->toBe([])
        ->and($replacement->refresh()->status)->toBe(AppointmentStatus::Registered)
        ->and($original->refresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and(Activity::query()->where('description', 'reschedule_appointment')->count())->toBe(1)
        ->and($this->sariSession->refresh()->starts_at->toDateTimeString())->toBe($outputs['rival']['accepted'] ? '2026-12-21 08:00:00' : '2026-12-21 01:00:00');
})->repeat(3);
