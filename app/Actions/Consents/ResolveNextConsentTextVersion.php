<?php

namespace App\Actions\Consents;

use App\Enums\ConsentType;
use App\Models\ConsentText;

class ResolveNextConsentTextVersion
{
    /** Versi terbesar jenis itu ditambah satu, 1 bila belum ada. Dipanggil di dalam transaksi pemanggil yang menyimpan versinya. */
    public function handle(ConsentType $consentType): int
    {
        $latestVersion = ConsentText::query()->where('consent_type', $consentType)->lockForUpdate()->max('version');

        return $latestVersion === null ? 1 : (int) $latestVersion + 1;
    }
}
