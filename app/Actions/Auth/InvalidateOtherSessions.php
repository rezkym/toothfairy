<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class InvalidateOtherSessions
{
    /** `$currentSessionId = null` menghapus semua sesi akun (nonaktifkan akun, D-213). */
    public function handle(User $user, ?string $currentSessionId = null): void
    {
        DB::connection(config('session.connection'))
            ->table(config('session.table'))
            ->where('user_id', $user->id)
            ->when($currentSessionId !== null, fn ($query) => $query->where('id', '!=', $currentSessionId))
            ->delete();
    }
}
