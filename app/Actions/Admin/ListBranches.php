<?php

namespace App\Actions\Admin;

use App\Models\Branch;
use App\Models\User;
use App\Support\ListPagination;
use App\Support\ListSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class ListBranches
{
    /**
     * Daftar cabang urut ID [D-255]: Admin cabang hanya cabang miliknya; kata kunci dicocokkan ke nama dan alamat.
     *
     * @return LengthAwarePaginator<int, Branch>
     */
    public function handle(?string $keyword, User $viewer, int $perPage = ListPagination::PER_PAGE): LengthAwarePaginator
    {
        return Branch::query()
            ->when($viewer->isBranchScopedAdmin(), fn ($query) => $query->whereIn('id', $viewer->adminBranches()->select('branches.id')))
            ->tap(fn (Builder $query) => ListSearch::apply($query, $keyword, [], ['name', 'address']))
            ->orderBy('id')
            ->paginate($perPage)->withQueryString();
    }
}
