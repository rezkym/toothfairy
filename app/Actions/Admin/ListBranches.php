<?php

namespace App\Actions\Admin;

use App\Models\Branch;
use App\Models\User;
use App\Support\ListPagination;
use Illuminate\Pagination\LengthAwarePaginator;

class ListBranches
{
    /**
     * Daftar cabang urut ID [D-255]: Admin cabang hanya cabang miliknya; kata kunci dicocokkan ke nama dan alamat.
     *
     * @return LengthAwarePaginator<int, Branch>
     */
    public function handle(?string $keyword, User $viewer): LengthAwarePaginator
    {
        return Branch::query()
            ->when($viewer->isBranchScopedAdmin(), fn ($query) => $query->whereIn('id', $viewer->adminBranches()->select('branches.id')))
            ->when($keyword !== null, fn ($query) => $query->where(fn ($match) => $match
                ->where('name', 'like', LikeContains::pattern((string) $keyword))
                ->orWhere('address', 'like', LikeContains::pattern((string) $keyword))))
            ->orderBy('id')
            ->paginate(ListPagination::PER_PAGE)->withQueryString();
    }
}
