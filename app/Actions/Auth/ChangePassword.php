<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Support\TemporaryPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChangePassword
{
    public function __construct(
        private readonly InvalidateOtherSessions $invalidateOtherSessions,
    ) {}

    public function handle(User $user, string $password, string $currentSessionId): void
    {
        if ($password === TemporaryPassword::VALUE) {
            throw ValidationException::withMessages([
                'password' => trans('auth.temporary_password_rejected'),
            ]);
        }

        DB::transaction(function () use ($user, $password, $currentSessionId): void {
            $user->update(['password' => $password]);
            $this->invalidateOtherSessions->handle($user, $currentSessionId);

            activity('auth')->causedBy($user)->withProperties([
                'user_id' => $user->id,
                'result' => 'success',
                'method' => 'settings_password',
            ])->log('change_password');
        });
    }
}
