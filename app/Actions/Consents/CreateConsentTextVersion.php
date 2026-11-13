<?php

namespace App\Actions\Consents;

use App\Enums\ConsentType;
use App\Models\ConsentText;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateConsentTextVersion
{
    /**
     * Menyimpan teks sebagai versi baru (versi terbesar + 1 per jenis) dan tidak mengaktifkannya [D-216].
     * Isi disimpan apa adanya; versi yang sudah ada tidak pernah diubah. Versi dan audit satu transaksi.
     */
    public function handle(ConsentType $consentType, string $title, string $body, User $actor): ConsentText
    {
        return DB::transaction(function () use ($consentType, $title, $body, $actor): ConsentText {
            $latestVersion = ConsentText::query()->where('consent_type', $consentType)->lockForUpdate()->max('version');
            $consentText = ConsentText::query()->create([
                'consent_type' => $consentType,
                'version' => $latestVersion === null ? 1 : (int) $latestVersion + 1,
                'title' => $title,
                'body' => $body,
                'is_active' => false,
            ])->refresh();

            activity('consents')->causedBy($actor)->performedOn($consentText)->withProperties([
                'consent_type' => $consentType->value, 'version' => $consentText->version,
            ])->log('create_consent_text');

            return $consentText;
        });
    }
}
