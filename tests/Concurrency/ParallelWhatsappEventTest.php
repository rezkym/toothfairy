<?php

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

/**
 * Laporan `message.final` yang sama serentak (PK-44.5; domains/12-whatsapp-service/spec.md §4.14, data.md §2 dan §3): keunikan (request_id, nomor
 * percobaan) dijaga indeks unik dan penerima menjawab 204 untuk setiap laporan dengan satu catatan.
 *
 * Dua bentuk, keduanya dengan dua proses anak sungguhan. (1) Tertahan di kunci: test induk menyisipkan baris dengan kunci yang sama lewat koneksi
 * kedua dan menahannya (belum commit); kedua anak tertahan di indeks unik itu (EVT_CONC_BLOCK_MS), lalu induk commit sehingga keduanya melihat baris itu.
 * (2) Serentak tanpa baris lebih dulu: kedua anak menunggu berkas mulai yang dibuat induk setelah keduanya siap, lalu mengirim.
 */
const EVT_CONC_SECRET = 'f3a1c9d07b5e42a688d0e1f4a9c27b36510de8a47c93b2f6e0d18a5c4b7f9e21';
const EVT_CONC_REQUEST_ID = '0b7e3f52-6c1d-4a8e-9f21-3d5c8e7a1b40';
/** Jeda sesudah kedua anak siap agar keduanya sudah menunggu di indeks unik sebelum induk melepasnya. */
const EVT_CONC_BLOCK_MS = 1500;
const EVT_CONC_READY_TIMEOUT_MS = 30000;
const EVT_CONC_POLL_MS = 50;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 10:00:00', 'UTC'));
    expect(app()->environment())->toBe('testing')
        ->and(DB::connection()->getDriverName())->toBe('mysql')
        ->and(DB::connection()->getDatabaseName())->toBe('toothfairy_poli_gigi_testing');
});

/**
 * @param  list<string>  $bodies  satu isi laporan per proses anak
 * @param  bool  $holdRow  true = induk menahan baris dengan kunci yang sama sampai kedua anak tertahan, lalu commit
 * @param  array<string, mixed>  $holderRow  kolom tambahan atau pengganti untuk baris yang ditahan induk (bawaan: gagal tanpa kode galat)
 * @return list<int> status jawaban tiap anak
 */
function postEventsConcurrently(array $bodies, bool $holdRow, array $holderRow = []): array
{
    $holder = DB::connectUsing('wa-event-lock-holder', config('database.connections.'.config('database.default')), true);
    if ($holdRow) {
        $holder->beginTransaction();
        $holder->table('whatsapp_delivery_attempts')->insert([
            'request_id' => EVT_CONC_REQUEST_ID, 'attempt_number' => 2, 'delivery_state' => 'failed', 'created_at' => now(), 'updated_at' => now(),
            ...$holderRow,
        ]);
    }
    $startFile = $holdRow ? '' : tempnam(sys_get_temp_dir(), 'wa-event-start-');
    if ($startFile !== '') {
        unlink($startFile);
    }

    $children = array_map(fn (string $body): InvokedProcess => Process::path(base_path())->env([
        'APP_ENV' => 'testing', 'APP_MAINTENANCE_DRIVER' => 'file', 'DB_CONNECTION' => 'mysql',
        'DB_DATABASE' => 'toothfairy_poli_gigi_testing', 'DB_URL' => '', 'CACHE_STORE' => 'array',
        'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array', 'WHATSAPP_SERVICE_SECRET' => EVT_CONC_SECRET,
    ])->timeout(120)->start([PHP_BINARY, base_path('tests/Support/post-whatsapp-event.php'), $body, $startFile]), $bodies);

    try {
        $waited = 0;
        while (collect($children)->contains(fn (InvokedProcess $child): bool => ! str_contains($child->output(), 'ready'))) {
            expect($waited)->toBeLessThan(EVT_CONC_READY_TIMEOUT_MS, 'Proses anak tidak siap tepat waktu.');
            usleep(EVT_CONC_POLL_MS * 1000);
            $waited += EVT_CONC_POLL_MS;
        }
        if ($holdRow) {
            usleep(EVT_CONC_BLOCK_MS * 1000);
        } else {
            touch($startFile);
        }
    } finally {
        if ($holdRow) {
            $holder->commit();
        }
    }

    $statuses = array_map(function (InvokedProcess $child): int {
        $result = $child->wait();
        expect($result->exitCode())->toBe(0, $result->errorOutput());
        $lines = array_values(array_filter(explode(PHP_EOL, trim($result->output()))));
        $output = json_decode((string) end($lines), true, flags: JSON_THROW_ON_ERROR);
        expect($output['database'])->toBe('toothfairy_poli_gigi_testing');

        return $output['status'];
    }, $children);
    if ($startFile !== '') {
        @unlink($startFile);
    }

    return $statuses;
}

/** @return array<string, mixed> */
function concurrentEventBody(array $overrides = []): string
{
    return json_encode([
        'event' => 'message.final', 'request_id' => EVT_CONC_REQUEST_ID, 'kind' => 'notification', 'sender' => 'branch:3', 'phone' => '6281234567890',
        'state' => 'accepted_by_client', 'attempts' => 2, 'error_code' => null, 'final_at' => '2036-11-10T09:59:00.000Z', ...$overrides,
    ], JSON_THROW_ON_ERROR);
}

it('PK-44.5, spec §4.14: dua laporan tertahan di baris yang sama lalu melihatnya commit: satu catatan, baris pertama tidak berubah, keduanya 204', function () {
    $statuses = postEventsConcurrently([concurrentEventBody(), concurrentEventBody(['sender' => 'main'])], true);

    $row = DB::table('whatsapp_delivery_attempts')->sole();
    expect($statuses)->toBe([204, 204])->and($row->delivery_state)->toBe('failed')->and($row->sender)->toBe('main');
});

it('PK-44.5, spec §4.14: dua laporan yang sama mulai bersamaan tanpa baris lebih dulu: satu catatan dan keduanya 204', function () {
    $statuses = postEventsConcurrently([concurrentEventBody(), concurrentEventBody()], false);

    expect($statuses)->toBe([204, 204])
        ->and(DB::table('whatsapp_delivery_attempts')->count())->toBe(1)
        ->and(DB::table('whatsapp_delivery_attempts')->value('destination_masked'))->toBe('0812••••7890');
});

it('PK-44.5, spec §4.14: dua laporan mulai bersamaan dengan isi berbeda untuk kunci yang sama tetap satu catatan dan dua jawaban 204', function () {
    $statuses = postEventsConcurrently([concurrentEventBody(), concurrentEventBody(['state' => 'failed', 'error_code' => 'send_failed'])], false);

    expect($statuses)->toBe([204, 204])->and(DB::table('whatsapp_delivery_attempts')->count())->toBe(1);
});

it('D-948, data.md §2: induk menahan catatan job dengan jawaban tidak diketahui; dua laporan diterima serentak → satu catatan diterima, hasil benar dan keduanya 204', function () {
    $statuses = postEventsConcurrently([concurrentEventBody(), concurrentEventBody()], true, ['kind' => 'notification', 'sender' => 'main', 'error_code' => 'connection_failed']);

    $row = DB::table('whatsapp_delivery_attempts')->sole();
    expect($statuses)->toBe([204, 204])
        ->and($row->delivery_state)->toBe('accepted_by_client')
        ->and($row->error_code)->toBeNull()
        ->and($row->sender)->toBe('branch:3')
        ->and($row->kind)->toBe('notification')
        ->and($row->attempt_number)->toBe(2);
});
