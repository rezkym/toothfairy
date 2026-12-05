<?php

namespace App\Actions\Admin;

use App\Models\ConsentText;
use App\Support\ListPagination;
use App\Support\ListSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class ListConsentTexts
{
    /**
     * Daftar versi teks persetujuan, jenis lalu versi terbesar dulu [D-216, D-255], tanpa `body`. Kata kunci dicocokkan ke judul;
     * kata kunci berisi angka saja juga ke nomor versi persis.
     *
     * @return LengthAwarePaginator<int, ConsentText>
     */
    public function handle(?string $keyword, int $perPage = ListPagination::PER_PAGE): LengthAwarePaginator
    {
        return ConsentText::query()
            ->select(['id', 'consent_type', 'version', 'title', 'is_active', 'published_at', 'created_at'])
            ->when($keyword !== null, fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('title', 'like', ListSearch::pattern((string) $keyword))
                ->when(ctype_digit((string) $keyword), fn (Builder $byVersion) => $byVersion->orWhere('version', (int) $keyword))))
            ->orderBy('consent_type')->orderByDesc('version')->orderByDesc('id')
            ->paginate($perPage)->withQueryString();
    }

    /** Tujuan "Buat versi baru" [D-216 a]: versi aktif; bila tidak ada, versi pertama menurut urutan daftar; daftar kosong = null. */
    public function newVersionTargetId(): ?int
    {
        return ConsentText::query()->orderByDesc('is_active')->orderBy('consent_type')->orderByDesc('version')->orderByDesc('id')->value('id');
    }
}
