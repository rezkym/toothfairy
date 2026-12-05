<?php

namespace App\Actions\Patients;

use App\Actions\Consents\AcceptConsent;
use App\Enums\AccountStatus;
use App\Enums\ConsentType;
use App\Enums\FamilyRelationship;
use App\Models\ConsentText;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RegisterPatientAccount
{
    public function __construct(
        private readonly CreatePatient $createPatient,
        private readonly AcceptConsent $acceptConsent,
    ) {}

    /** @param array<string, mixed> $attributes */
    public function handle(array $attributes, ?string $ipAddress): User
    {
        return DB::transaction(function () use ($attributes, $ipAddress): User {
            $consentText = ConsentText::query()
                ->where('consent_type', ConsentType::PrivacyNotice)
                ->where('is_active', true)
                ->firstOrFail();

            $user = User::query()->create([
                'name' => $attributes['name'],
                'phone' => $attributes['phone'],
                'password' => $attributes['password'],
                'account_status' => AccountStatus::Active,
                'must_change_password' => false,
            ]);
            $user->assignRole('patient');

            $this->createPatient->handle([
                'account_user_id' => $user->id,
                'name' => $user->name,
                'phone' => $user->phone,
                'relationship_to_account' => FamilyRelationship::Self,
                'created_by_user_id' => null,
            ]);
            $this->acceptConsent->handle($user, $consentText, $ipAddress);

            return $user;
        });
    }
}
