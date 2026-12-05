<?php

namespace App\Actions\Consents;

use App\Models\ConsentText;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PublishConsentText
{
    /**
     * Mengaktifkan satu versi dan menonaktifkan versi aktif lain pada jenis yang sama [D-216, PRD OPS-09].
     * Versi lama boleh diaktifkan kembali (keputusan user). Versi yang sudah menjadi satu-satunya aktif = tanpa
     * write dan tanpa audit. Perubahan dan audit satu transaksi; semua versi jenis itu dikunci urut id.
     */
    public function handle(ConsentText $consentText, User $actor): ConsentText
    {
        return DB::transaction(function () use ($consentText, $actor): ConsentText {
            $versions = ConsentText::query()->where('consent_type', $consentText->consent_type)
                ->orderBy('id')->lockForUpdate()->get();
            $target = $versions->sole(fn (ConsentText $version): bool => $version->id === $consentText->id);
            $otherActive = $versions->filter(fn (ConsentText $version): bool => $version->is_active && $version->id !== $target->id);

            if ($target->is_active && $otherActive->isEmpty()) {
                return $target;
            }

            $previousVersion = $otherActive->max('version');
            $otherActive->each(fn (ConsentText $version) => $version->update(['is_active' => false]));
            $target->update(['is_active' => true, 'published_by_user_id' => $actor->id, 'published_at' => now()]);

            activity('consents')->causedBy($actor)->performedOn($target)->withProperties([
                'consent_type' => $target->consent_type->value, 'version' => $target->version,
                'previous_version' => $previousVersion,
            ])->log('publish_consent_text');

            return $target;
        });
    }
}
