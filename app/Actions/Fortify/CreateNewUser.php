<?php

namespace App\Actions\Fortify;

use App\Actions\Patients\RegisterPatientAccount;
use App\Concerns\PasswordValidationRules;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    public function __construct(
        private readonly RegisterPatientAccount $registerPatientAccount,
    ) {}

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, mixed>  $input
     */
    public function create(array $input): User
    {
        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string'],
            'password' => $this->passwordRules(),
            'consent_accepted' => ['accepted'],
        ])->validate();

        $attributes = [
            ...$validated,
            'phone' => PhoneNumber::normalize($validated['phone']),
        ];

        Validator::make($attributes, [
            'phone' => ['unique:users,phone'],
        ])->validate();

        return $this->registerPatientAccount->handle($attributes, request()->ip());
    }
}
