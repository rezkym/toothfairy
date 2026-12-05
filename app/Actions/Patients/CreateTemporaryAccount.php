<?php

namespace App\Actions\Patients;

use App\Enums\FamilyRelationship;
use App\Models\AppointmentSession;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CreateTemporaryAccount
{
    public function __construct(
        private readonly CreateTemporaryAccountUser $createAccountUser,
        private readonly CreatePatient $createPatient,
    ) {}

    /** @param array<string, mixed> $attributes */
    public function handle(array $attributes, User $actor, AppointmentSession $session): User
    {
        return DB::transaction(function () use ($attributes, $actor, $session): User {
            $currentSession = AppointmentSession::query()->with(['doctor', 'branch'])->lockForUpdate()->findOrFail($session->id);
            Gate::forUser($actor)->authorize('createForStaff', [Patient::class, $currentSession]);
            $user = $this->createAccountUser->handle($attributes, $actor);
            $this->createPatient->handle([
                'name' => $user->name, 'phone' => $user->phone, 'account_user_id' => $user->id,
                'relationship_to_account' => FamilyRelationship::Self, 'created_by_user_id' => $actor->id,
            ]);

            return $user->refresh();
        });
    }
}
