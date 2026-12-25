<?php

namespace Tests\Support;

use Illuminate\Process\Pool;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

final class PairedSaves
{
    /** Setiap perintah berisi mode, id pelaku, dan data Action. */
    public function run(array $holder, array $rival, string $holderQuery, string $rivalQuery): array
    {
        $first = sys_get_temp_dir().'/paired-save-'.Str::uuid();
        $second = $first.'-rival';
        try {
            return $this->execute([
                'holder' => [$holder, ['after' => $holderQuery, 'signal' => $first, 'hold_until' => $second]],
                'rival' => [$rival, ['wait_for' => $first, 'after' => $rivalQuery, 'signal' => $second]],
            ]);
        } finally {
            foreach ([$first, $second] as $marker) {
                if (file_exists($marker)) {
                    unlink($marker);
                }
            }
        }
    }

    private function execute(array $commands): array
    {
        $results = Process::pool(function (Pool $pool) use ($commands): void {
            foreach ($commands as $name => [[$mode, $actorId, $data], $order]) {
                $pool->as($name)->path(base_path())->env([
                    'APP_ENV' => 'testing', 'APP_MAINTENANCE_DRIVER' => 'file', 'DB_CONNECTION' => 'mysql',
                    'DB_DATABASE' => 'toothfairy_poli_gigi_testing', 'DB_URL' => '', 'CACHE_STORE' => 'array',
                    'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array',
                ])->input(now()->toIso8601String())->command([
                    PHP_BINARY, base_path('tests/Support/attempt-paired-save.php'), $mode, (string) $actorId,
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
    }
}
