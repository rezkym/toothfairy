<?php

namespace App\Actions\Numbering;

use App\Models\NumberSequence;
use Illuminate\Support\Facades\DB;
use LogicException;

class ReserveNextNumber
{
    public function handle(string $key): int
    {
        if ((new NumberSequence)->getConnection()->transactionLevel() === 0) {
            throw new LogicException('ReserveNextNumber must be called within a transaction.');
        }

        $timestamp = now();
        // D-57: upsert langsung mengambil kunci eksklusif tanpa peningkatan shared lock.
        NumberSequence::query()->upsert([
            'key' => $key,
            'last_number' => 1,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ], ['key'], ['last_number' => DB::raw('last_number + 1'), 'updated_at']);

        return NumberSequence::query()->findOrFail($key)->last_number;
    }
}
