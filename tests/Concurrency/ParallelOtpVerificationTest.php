<?php

use App\Enums\OtpStatus;
use App\Models\OtpChallenge;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Process;
use Spatie\Activitylog\Models\Activity;

/**
 * Dua verifikasi Kode OTP yang benar-benar serentak (PK-17a; domains/12-whatsapp-service/spec.md §4.11 butir 9 dan §8 butir 1,
 * domains/01-auth-account/tests.md): `VerifyPasswordResetOtp` mengunci baris tantangan dengan `lockForUpdate`, jadi hanya satu token
 * terbit dan `attempt_count` naik tepat sekali per percobaan, atau tantangan terkunci tepat di batas.
 *
 * Serentak dipastikan, bukan kebetulan urutan proses: test induk memegang kunci baris tantangan lewat koneksi kedua, kedua proses anak
 * menulis `ready` tepat sebelum memanggil Action, lalu induk menunggu keduanya tertahan di kunci itu (CHILDREN_BLOCK_MS) sebelum melepasnya.
 */
const OTP_CONCURRENCY_PHONE = '6281234567890';
const OTP_CONCURRENCY_CORRECT_CODE = '123456';
const OTP_CONCURRENCY_WRONG_CODE = '000000';
const OTP_CONCURRENCY_FROZEN_NOW = '2036-11-10 10:00:00';
/** Jeda sesudah kedua anak siap agar keduanya sudah menunggu di kunci baris sebelum induk melepasnya. */
const CHILDREN_BLOCK_MS = 1500;
const CHILDREN_READY_TIMEOUT_MS = 30000;
const CHILDREN_POLL_MS = 50;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(OTP_CONCURRENCY_FROZEN_NOW, 'UTC'));
    expect(app()->environment())->toBe('testing')
        ->and(DB::connection()->getDriverName())->toBe('mysql')
        ->and(DB::connection()->getDatabaseName())->toBe('toothfairy_poli_gigi_testing');

    $this->makeChallenge = function (int $attemptCount): OtpChallenge {
        $user = User::factory()->create(['phone' => OTP_CONCURRENCY_PHONE]);

        return OtpChallenge::factory()->create([
            'user_id' => $user->id,
            'otp_hash' => Hash::make(OTP_CONCURRENCY_CORRECT_CODE),
            'attempt_count' => $attemptCount,
        ]);
    };

    /**
     * Menjalankan satu proses anak per kode secara serentak dan mengembalikan keluaran JSON masing-masing.
     *
     * @param  list<string>  $codes
     * @return list<array{database: string, token: string|null, errors: array<string, list<string>>}>
     */
    $this->verifyConcurrently = function (OtpChallenge $challenge, array $codes): array {
        $holder = DB::connectUsing('otp-lock-holder', config('database.connections.'.config('database.default')), true);
        $holder->beginTransaction();
        $holder->table('otp_challenges')->where('id', $challenge->id)->lockForUpdate()->first();

        $children = array_map(fn (string $code): InvokedProcess => Process::path(base_path())->env([
            'APP_ENV' => 'testing', 'APP_MAINTENANCE_DRIVER' => 'file', 'DB_CONNECTION' => 'mysql',
            'DB_DATABASE' => 'toothfairy_poli_gigi_testing', 'DB_URL' => '', 'CACHE_STORE' => 'array',
            'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array',
        ])->timeout(120)->input($code)->start([
            PHP_BINARY, base_path('tests/Support/attempt-otp-verification.php'), OTP_CONCURRENCY_PHONE, now()->toIso8601String(),
        ]), $codes);

        try {
            $waited = 0;
            while (collect($children)->contains(fn (InvokedProcess $child): bool => ! str_contains($child->output(), 'ready'))) {
                expect($waited)->toBeLessThan(CHILDREN_READY_TIMEOUT_MS, 'Proses anak tidak siap tepat waktu.');
                usleep(CHILDREN_POLL_MS * 1000);
                $waited += CHILDREN_POLL_MS;
            }
            usleep(CHILDREN_BLOCK_MS * 1000);
        } finally {
            $holder->rollBack();
        }

        return array_map(function (InvokedProcess $child): array {
            $result = $child->wait();
            expect($result->exitCode())->toBe(0, $result->errorOutput());
            $lines = array_values(array_filter(explode(PHP_EOL, trim($result->output()))));
            $output = json_decode((string) end($lines), true, flags: JSON_THROW_ON_ERROR);
            expect($output['database'])->toBe('toothfairy_poli_gigi_testing');

            return $output;
        }, $children);
    };

    /** @return list<string> hasil audit verifikasi menurut urutan terjadinya */
    $this->auditResults = fn (): array => Activity::query()->where('description', 'verify_password_reset_otp')->orderBy('id')->get()
        ->map(fn (Activity $activity): string => $activity->properties['result'])->all();
});

it('PK-17a, C1: dua kode benar serentak menghasilkan satu token saja dan satu audit success', function () {
    $challenge = ($this->makeChallenge)(0);

    $outputs = ($this->verifyConcurrently)($challenge, [OTP_CONCURRENCY_CORRECT_CODE, OTP_CONCURRENCY_CORRECT_CODE]);

    $tokens = array_values(array_filter(array_column($outputs, 'token')));
    $rejected = array_values(array_filter($outputs, fn (array $output): bool => $output['token'] === null));
    $challenge->refresh();
    expect($tokens)->toHaveCount(1)->and($rejected)->toHaveCount(1)
        ->and(array_keys($rejected[0]['errors']))->toBe(['code'])
        ->and($challenge->status)->toBe(OtpStatus::Verified)
        ->and($challenge->getRawOriginal('reset_token_hash'))->toBe(hash('sha256', $tokens[0]))
        ->and(($this->auditResults)())->toBe(['success']);
});

it('PK-17a, C2: dua kode salah serentak menaikkan attempt_count tepat dua kali dan tantangan tetap pending', function () {
    $challenge = ($this->makeChallenge)(0);

    $outputs = ($this->verifyConcurrently)($challenge, [OTP_CONCURRENCY_WRONG_CODE, OTP_CONCURRENCY_WRONG_CODE]);

    $challenge->refresh();
    expect(array_column($outputs, 'token'))->toBe([null, null])
        ->and($challenge->attempt_count)->toBe(2)
        ->and($challenge->status)->toBe(OtpStatus::Pending)
        ->and(($this->auditResults)())->toBe(['failed', 'failed']);
});

it('PK-17a, C3: dua kode salah serentak dari percobaan ke-3 mengunci tepat di batas 5', function () {
    $challenge = ($this->makeChallenge)(3);

    ($this->verifyConcurrently)($challenge, [OTP_CONCURRENCY_WRONG_CODE, OTP_CONCURRENCY_WRONG_CODE]);

    $challenge->refresh();
    expect(config('clinic.otp_max_attempts'))->toBe(5)
        ->and($challenge->attempt_count)->toBe(5)
        ->and($challenge->status)->toBe(OtpStatus::Locked)
        ->and(($this->auditResults)())->toBe(['failed', 'locked']);
});

it('PK-17a, C4: dua kode salah serentak dari percobaan ke-4: hanya satu yang mengunci, yang kedua tidak menaikkan lagi', function () {
    $challenge = ($this->makeChallenge)(4);

    ($this->verifyConcurrently)($challenge, [OTP_CONCURRENCY_WRONG_CODE, OTP_CONCURRENCY_WRONG_CODE]);

    $challenge->refresh();
    expect($challenge->attempt_count)->toBe(5)
        ->and($challenge->status)->toBe(OtpStatus::Locked)
        ->and(($this->auditResults)())->toBe(['locked']);
});

it('PK-17a, C5: satu kode benar dan satu salah serentak menghasilkan paling banyak satu token dan status akhir yang konsisten', function () {
    $challenge = ($this->makeChallenge)(0);

    $outputs = ($this->verifyConcurrently)($challenge, [OTP_CONCURRENCY_CORRECT_CODE, OTP_CONCURRENCY_WRONG_CODE]);

    $tokens = array_values(array_filter(array_column($outputs, 'token')));
    $challenge->refresh();
    $audits = ($this->auditResults)();
    // Kode salah yang lebih dulu menaikkan hitungan menjadi 1 sebelum yang benar; yang lebih akhir tidak menemukan tantangan pending.
    expect($tokens)->toHaveCount(1)
        ->and($challenge->status)->toBe(OtpStatus::Verified)
        ->and($challenge->getRawOriginal('reset_token_hash'))->toBe(hash('sha256', $tokens[0]))
        ->and($challenge->attempt_count)->toBeIn([0, 1])
        ->and(array_count_values($audits)['success'])->toBe(1)
        ->and(array_count_values($audits)['failed'] ?? 0)->toBe($challenge->attempt_count);
});
