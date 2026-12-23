<?php

use App\Actions\Queue\SaveSessionDelay;
use App\Enums\AppointmentStatus;
use App\Enums\SessionDelayReason;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\AppointmentWhatsappMessage;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\PracticeSchedule;
use App\Models\SessionDelayHistory;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

// 03-schedule-sessions/data §3, 09-notifications/spec §4.11
const NOTICE_SESSION_LOCKED = '/^select \* from `appointment_sessions` .*for update$/';
const NOTICE_HOLD_LIMIT_MS = 1_000;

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
            'holder' => [$holder, ['after' => $holderAfter, 'signal' => $holderReached, 'hold_until' => $rivalReached, 'hold_ms' => NOTICE_HOLD_LIMIT_MS]],
            'rival' => [$rival, ['wait_for' => $holderReached, 'after' => $rivalAfter, 'signal' => $rivalReached]],
        ];
        $results = Process::pool(function (Pool $pool) use ($commands): void {
            foreach ($commands as $name => [[$mode, $actorId, $data], $order]) {
                $pool->as($name)->path(base_path())->env([
                    'APP_ENV' => 'testing', 'APP_MAINTENANCE_DRIVER' => 'file', 'DB_CONNECTION' => 'mysql',
                    'DB_DATABASE' => 'toothfairy_poli_gigi_testing', 'DB_URL' => '', 'CACHE_STORE' => 'array',
                    'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array',
                ])->input(now()->toIso8601String())->command([
                    PHP_BINARY, base_path('tests/Support/attempt-session-delay-whatsapp.php'), $mode, (string) $actorId,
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
it('menserialkan Kirim dengan aksi antrean lain', function (string $action, bool $sendFirst) {
    $session = $this->morning;
    $patient = Patient::factory()->create(['account_user_id' => null, 'phone' => '6281211112222']);
    $appointment = Appointment::factory()->registered()->create(['appointment_session_id' => $session->id, 'patient_id' => $patient->id, 'status' => AppointmentStatus::Waiting, 'queue_number' => 1, 'sort_order' => 1]);
    app(SaveSessionDelay::class)->handle($session, ['minutes' => 40, 'reason' => SessionDelayReason::DoctorLate, 'note' => null, 'apply_to_following' => false], $this->rina);
    $history = SessionDelayHistory::sole();
    $data = ['session_id' => $session->id, 'history_id' => $history->id, 'minutes' => 60, 'apply_to_following' => false, 'appointment_id' => $appointment->id];
    $send = ['send', $this->rina->id, $data];
    $other = [$action, $this->owner->id, $data];
    $result = ($this->runPair)($sendFirst ? $send : $other, NOTICE_SESSION_LOCKED, $sendFirst ? $other : $send, NOTICE_SESSION_LOCKED);
    expect($result['holder']['accepted'])->toBeTrue();
    if ($action === 'send') {
        expect($result['rival']['errors'])->toBe(['status' => ['Pemberitahuan untuk jadwal mundur ini sudah dikirim.']]);
    } elseif (! $sendFirst && $action !== 'call') {
        expect($result['rival']['errors'])->toBe(['status' => ['Jadwal mundur sudah diubah atau tidak aktif lagi, jadi pemberitahuan ini tidak dikirim.']]);
    } else {
        expect($result['rival']['accepted'])->toBeTrue();
    }
    $links = AppointmentWhatsappMessage::all();
    expect($links)->toHaveCount($sendFirst ? 1 : 0);
    if ($sendFirst) {
        expect($links->sole()->session_delay_history_id)->toBe($history->id)->and($links->sole()->delay_minutes)->toBe($history->new_minutes)->toBe(40);
    }
    if ($action === 'call') {
        expect($appointment->refresh()->status)->toBe(AppointmentStatus::InService);
    }
})->with([['send', true], ['delay', true], ['delay', false], ['remove', true], ['remove', false], ['call', true], ['call', false]]);
