<?php

namespace App\Actions\Patients;

use App\Enums\AccountStatus;
use App\Enums\FamilyRelationship;
use App\Models\AppointmentSession;
use App\Models\Patient;
use App\Models\User;
use App\Support\PhoneNumber;
use App\Support\TemporaryPassword;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CreateTemporaryAccount
{
    public function __construct(
        private readonly CreatePatient $createPatient,
    ) {}

    /** @param array<string, mixed> $attributes */
    public function handle(array $attributes, User $actor, AppointmentSession $session): User
    {
        return DB::transaction(function () use ($attributes, $actor, $session): User {
            $currentSession = AppointmentSession::query()->with(['doctor', 'branch'])->lockForUpdate()->findOrFail($session->id);
            Gate::forUser($actor)->authorize('createForStaff', [Patient::class, $currentSession]);
            $validated = Validator::make($attributes, [
                'name' => ['required', 'string', 'max:150'], 'phone' => ['required', 'string'],
            ])->validate();
            $phone = PhoneNumber::normalize($validated['phone']);
            Validator::make(['phone' => $phone], ['phone' => [Rule::unique('users', 'phone')]])->validate();
            $user = $this->createUser($validated['name'], $phone);
            $user->assignRole('patient');
            $this->createPatient->handle([
                'name' => $user->name, 'phone' => $user->phone, 'account_user_id' => $user->id,
                'relationship_to_account' => FamilyRelationship::Self, 'created_by_user_id' => $actor->id,
            ]);
            $this->recordCreation($user, $actor);

            return $user->refresh();
        });
    }

    private function createUser(string $name, string $phone): User
    {
        try {
            return User::query()->create([
                'name' => $name, 'phone' => $phone, 'password' => TemporaryPassword::VALUE,
                'account_status' => AccountStatus::Active, 'must_change_password' => true,
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            if (! str_contains($exception->getMessage(), 'users_phone_unique')) {
                throw $exception;
            }
            throw ValidationException::withMessages(['phone' => __('validation.unique', ['attribute' => __('validation.attributes.phone')])]);
        }
    }

    private function recordCreation(User $user, User $actor): void
    {
        activity('auth')->causedBy($actor)->performedOn($user)->withProperties([
            'user_id' => $user->id, 'result' => 'success', 'method' => 'staff_patient',
        ])->log('create_temporary_account');
        activity('access')->causedBy($actor)->performedOn($user)->withProperties([
            'giver_user_id' => $actor->id, 'receiver_user_id' => $user->id,
            'scope' => ['account_user_id' => $user->id], 'before' => ['roles' => []], 'after' => ['roles' => ['patient']],
        ])->log('assign_role');
    }
}
