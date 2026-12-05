<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Support\TemporaryPassword;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChangeTemporaryPassword
{
    public function __construct(
        private readonly InvalidateOtherSessions $invalidateOtherSessions,
    ) {}

    public function handle(User $user, string $password, string $currentSessionId): void
    {
        if (! $user->must_change_password) {
            throw new AuthorizationException;
        }

        if ($password === TemporaryPassword::VALUE) {
            throw ValidationException::withMessages([
                'password' => trans('auth.temporary_password_rejected'),
            ]);
        }

        DB::transaction(function () use ($user, $password, $currentSessionId): void {
            $user->update(['password' => $password, 'must_change_password' => false]);
            $this->invalidateOtherSessions->handle($user, $currentSessionId);

            activity('auth')->causedBy($user)->withProperties([
                'user_id' => $user->id,
                'result' => 'success',
                'method' => 'temporary_password',
            ])->log('change_password');
        });
    }
}
