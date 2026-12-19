<?php

use App\Enums\OtpStatus;
use App\Models\OtpChallenge;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

/**
 * Dua permintaan Kode OTP yang benar-benar serentak untuk nomor yang sama (PK-44.6; domains/12-whatsapp-service/spec.md §4.11 butir 8,
 * D-803, kasus batas 13 spec tukang 2 G5-otp): `RequestPasswordResetOtp` mengunci baris akun dengan `lockForUpdate`, jadi tepat satu
 * tantangan `pending` tersisa dan yang lain `expired`; setiap permintaan memasukkan pesannya sendiri ke antrean layanan.
 *
 * Serentak dipastikan seperti ParallelOtpVerificationTest: test induk memegang kunci baris akun lewat koneksi kedua, kedua proses anak
 * menulis `ready` tepat sebelum memanggil Action, lalu induk menunggu keduanya tertahan di kunci itu (OTP_REQUEST_BLOCK_MS) sebelum melepasnya.
 * Layanan WhatsApp dipalsukan di dalam tiap proses anak (tests/Support/request-password-reset-otp.php).
 */
const OTP_REQUEST_CONCURRENCY_PHONE = '6281234567890';
const OTP_REQUEST_CONCURRENCY_FROZEN_NOW = '2036-11-10 10:00:00';
/** Jeda sesudah kedua anak siap agar keduanya sudah menunggu di kunci baris sebelum induk melepasnya. */
const OTP_REQUEST_BLOCK_MS = 1500;
const OTP_REQUEST_READY_TIMEOUT_MS = 30000;
const OTP_REQUEST_POLL_MS = 50;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(OTP_REQUEST_CONCURRENCY_FROZEN_NOW, 'UTC'));
    expect(app()->environment())->toBe('testing')
        ->and(DB::connection()->getDriverName())->toBe('mysql')
        ->and(DB::connection()->getDatabaseName())->toBe('toothfairy_poli_gigi_testing');
});

it('PK-44.6, D-803, kasus 13: dua permintaan serentak untuk nomor yang sama menyisakan tepat satu tantangan pending dan masing-masing mengantrekan pesannya sendiri', function () {
    $user = User::factory()->create(['phone' => OTP_REQUEST_CONCURRENCY_PHONE]);

    $holder = DB::connectUsing('otp-request-lock-holder', config('database.connections.'.config('database.default')), true);
    $holder->beginTransaction();
    $holder->table('users')->where('id', $user->id)->lockForUpdate()->first();

    $children = array_map(fn (): InvokedProcess => Process::path(base_path())->env([
        'APP_ENV' => 'testing', 'APP_MAINTENANCE_DRIVER' => 'file', 'DB_CONNECTION' => 'mysql',
        'DB_DATABASE' => 'toothfairy_poli_gigi_testing', 'DB_URL' => '', 'CACHE_STORE' => 'array',
        'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array',
    ])->timeout(120)->start([
        PHP_BINARY, base_path('tests/Support/request-password-reset-otp.php'), OTP_REQUEST_CONCURRENCY_PHONE, now()->toIso8601String(),
    ]), [1, 2]);

    try {
        $waited = 0;
        while (collect($children)->contains(fn (InvokedProcess $child): bool => ! str_contains($child->output(), 'ready'))) {
            expect($waited)->toBeLessThan(OTP_REQUEST_READY_TIMEOUT_MS, 'Proses anak tidak siap tepat waktu.');
            usleep(OTP_REQUEST_POLL_MS * 1000);
            $waited += OTP_REQUEST_POLL_MS;
        }
        usleep(OTP_REQUEST_BLOCK_MS * 1000);
    } finally {
        $holder->rollBack();
    }

    $outputs = array_map(function (InvokedProcess $child): array {
        $result = $child->wait();
        expect($result->exitCode())->toBe(0, $result->errorOutput());
        $lines = array_values(array_filter(explode(PHP_EOL, trim($result->output()))));
        $output = json_decode((string) end($lines), true, flags: JSON_THROW_ON_ERROR);
        expect($output['database'])->toBe('toothfairy_poli_gigi_testing');

        return $output;
    }, $children);

    $statuses = OtpChallenge::query()->where('user_id', $user->id)->orderBy('id')->pluck('status')->all();
    $requestIds = array_merge(...array_column($outputs, 'enqueued'));

    expect($statuses)->toBe([OtpStatus::Expired, OtpStatus::Pending])
        ->and(array_column($outputs, 'delivery'))->toBe(['sending', 'sending'])
        ->and($requestIds)->toHaveCount(2)
        ->and(array_unique($requestIds))->toHaveCount(2);
});
