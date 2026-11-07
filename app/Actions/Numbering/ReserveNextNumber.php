<?php

namespace App\Actions\Numbering;

use App\Models\NumberSequence;
use LogicException;

class ReserveNextNumber
{
    public function handle(string $key): int
    {
        if ((new NumberSequence)->getConnection()->transactionLevel() === 0) {
            throw new LogicException('ReserveNextNumber must be called within a transaction.');
        }

        $timestamp = now();
        NumberSequence::query()->insertOrIgnore([
            'key' => $key,
            'last_number' => 0,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        $sequence = NumberSequence::query()->lockForUpdate()->findOrFail($key);
        $sequence->increment('last_number');

        return $sequence->last_number;
    }
}
