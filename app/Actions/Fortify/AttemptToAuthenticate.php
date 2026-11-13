<?php

namespace App\Actions\Fortify;

use App\Enums\AccountStatus;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\AttemptToAuthenticate as FortifyAttemptToAuthenticate;
use Laravel\Fortify\Fortify;

class AttemptToAuthenticate extends FortifyAttemptToAuthenticate
{
    /**
     * Akun nonaktif tidak dapat masuk dan mendapat pesan netral yang sama dengan password salah [D-82, D-213].
     *
     * @param  Request  $request
     * @param  callable  $next
     */
    public function handle($request, $next)
    {
        $credentials = [
            ...$request->only(Fortify::username(), 'password'),
            'account_status' => AccountStatus::Active->value,
        ];

        if ($this->guard->attempt($credentials, $request->boolean('remember'))) {
            return $next($request);
        }

        $this->throwFailedAuthenticationException($request);
    }

    /** @param Request $request */
    protected function throwFailedAuthenticationException($request): never
    {
        $this->limiter->increment($request);

        throw ValidationException::withMessages([
            'credentials' => [trans('auth.failed')],
        ]);
    }
}
