<?php

namespace App\Actions\Admin;

/** Menyeragamkan isian pengecualian jam buka: jenis tutup selalu berjam null [D-622]. */
class BranchOpeningExceptionValues
{
    /**
     * @param  array<string, mixed>  $attributes
     * @return array{date: string, is_closed: bool, opens_at: string|null, closes_at: string|null, reason: string|null}
     */
    public function normalize(array $attributes): array
    {
        $closed = (bool) $attributes['is_closed'];

        return [
            'date' => $attributes['date'],
            'is_closed' => $closed,
            'opens_at' => $closed ? null : $attributes['opens_at'],
            'closes_at' => $closed ? null : $attributes['closes_at'],
            'reason' => $attributes['reason'] ?? null,
        ];
    }
}
