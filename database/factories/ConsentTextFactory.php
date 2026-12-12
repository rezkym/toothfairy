<?php

namespace Database\Factories;

use App\Actions\Consents\ResolveNextConsentTextVersion;
use App\Enums\ConsentType;
use App\Models\ConsentText;
use Database\Factories\Concerns\ReservesNumberOnStore;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/** @extends Factory<ConsentText> */
class ConsentTextFactory extends Factory
{
    /** @use ReservesNumberOnStore<ConsentText> */
    use ReservesNumberOnStore;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'consent_type' => ConsentType::PrivacyNotice,
            // D-547: berversi saat disimpan lewat ResolveNextConsentTextVersion (ReservesNumberOnStore).
            'version' => null,
            'title' => fake('id_ID')->sentence(),
            'body' => fake('id_ID')->paragraphs(3, true),
            'is_active' => false,
            'published_by_user_id' => null,
            'published_at' => null,
        ];
    }

    /** @param  ConsentText  $model */
    protected function reserveNumber(Model $model): void
    {
        $model->version ??= app(ResolveNextConsentTextVersion::class)->handle($model->consent_type);
    }
}
