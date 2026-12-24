<?php

namespace Database\Seeders;

use App\Actions\Admin\SyncBuiltInTreatments;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use JsonException;
use RuntimeException;

/** Tindakan bawaan bank tindakan dari `data/treatments.json` (domains/06-clinical-records/spec-bank-tindakan.md §7). */
class TreatmentSeeder extends Seeder
{
    private const CODE_PATTERN = '/\A[a-z0-9_]{1,40}\z/';

    /** Panjang kolom `treatments.name` (data.md §6.1). */
    private const NAME_MAX_LENGTH = 100;

    public function run(?string $path = null): void
    {
        $clashes = app(SyncBuiltInTreatments::class)->handle($this->read($path ?? database_path('seeders/data/treatments.json')));

        foreach ($clashes as $clash) {
            $this->command?->warn(trans('treatments.built_in_added_inactive', [
                'name' => $clash['name'],
                'place' => $clash['branchNames'] ?? trans('treatments.all_branches'),
            ]));
        }
    }

    /**
     * Seluruh isi diperiksa sebelum ada yang ditulis.
     *
     * @return list<array{code: string, name: string}>
     */
    private function read(string $path): array
    {
        try {
            $items = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException("Berkas {$path} bukan JSON yang sah: {$exception->getMessage()}", previous: $exception);
        }
        if (! is_array($items) || ! array_is_list($items)) {
            throw new RuntimeException("Berkas {$path} harus berupa daftar.");
        }

        $list = [];
        $codes = [];
        $names = [];
        foreach ($items as $index => $item) {
            $code = is_array($item) ? ($item['code'] ?? null) : null;
            $name = is_array($item) ? ($item['name'] ?? null) : null;
            $key = is_string($name) ? mb_strtolower($name) : '';
            $problem = match (true) {
                ! is_string($code) || preg_match(self::CODE_PATTERN, $code) !== 1 => 'code harus berisi 1 sampai 40 huruf kecil, angka, atau _',
                ! is_string($name) || $name === '' || mb_strlen($name) > self::NAME_MAX_LENGTH => 'name harus berisi 1 sampai 100 karakter',
                // Bentuk rapi yang sama dengan simpanan dari halaman (Form Request tindakan).
                $name !== Str::squish($name) => 'name tidak boleh berspasi di awal, di akhir, atau beruntun',
                isset($codes[$code]) => 'code ganda',
                isset($names[$key]) => 'name ganda',
                default => null,
            };
            if ($problem !== null) {
                throw new RuntimeException("Berkas {$path} butir ".($index + 1).": {$problem}.");
            }

            $codes[$code] = true;
            $names[$key] = true;
            $list[] = ['code' => $code, 'name' => $name];
        }

        return $list;
    }
}
