<?php

namespace App\Actions\Admin;

use App\Models\User;
use Illuminate\Contracts\Database\Query\Builder as BuilderContract;
use Illuminate\Pagination\LengthAwarePaginator;

class ListUsers
{
    public const PER_PAGE = 20;

    /** @return LengthAwarePaginator<int, User> */
    public function handle(?string $search, ?string $role): LengthAwarePaginator
    {
        return User::query()
            ->with(['roles' => fn ($query) => $query->orderBy('name'), 'permissions', 'adminBranches'])
            ->when($role !== null, fn ($query) => $query->role($role))
            ->when($search !== null, fn ($query) => $query->where(fn ($match) => $this->matchSearch($match, $search ?? '')))
            ->orderBy('id')
            ->paginate(self::PER_PAGE)->withQueryString();
    }

    /** Kata kunci berisi angka/pemisah nomor saja dicocokkan ke nomor HP ternormalisasi; selain itu ke nama. */
    private function matchSearch(BuilderContract $query, string $search): void
    {
        if (preg_match('/^[\d\s+\-()]+$/', $search) === 1) {
            $digits = preg_replace('/\D/', '', $search) ?? '';
            $normalized = str_starts_with($digits, '0') ? '62'.substr($digits, 1) : $digits;
            $query->where('phone', 'like', '%'.$this->escapeLike($normalized).'%');

            return;
        }

        $query->where('name', 'like', '%'.$this->escapeLike($search).'%');
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '\\%_');
    }
}
