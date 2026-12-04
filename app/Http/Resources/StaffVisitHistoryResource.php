<?php

namespace App\Http\Resources;

use App\Models\Visit;
use App\Support\ListSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Baris riwayat kunjungan untuk petugas [D-191 (e), DL-32]: `history` di `staff/visits/show` dan `visits` di `staff/patients/show`.
 * Hanya tanggal, dokter, dan cabang (tanpa isi klinis, ID dokter/pasien, atau No. RM); kunjungan dibuka lewat `staff.visits.show`.
 *
 * @mixin Visit
 */
class StaffVisitHistoryResource extends JsonResource
{
    /** Jumlah kunjungan di kartu "Kunjungan terakhir" Ringkasan pasien [D-341]. */
    public const RECENT_LIMIT = 3;

    /**
     * Kunjungan di `$visits` (sudah dibatasi scope pemanggil), terbaru dulu (`started_at`, lalu id), tanpa pagination; query tetap.
     *
     * @param  Builder<Visit>  $visits
     * @return list<array<string, mixed>>
     */
    public static function listFor(Builder $visits, Request $request): array
    {
        return array_values(self::ordered($visits)->get()->map(fn (Visit $visit): array => (new self($visit))->resolve($request))->all());
    }

    /**
     * Satu halaman kunjungan di `$visits` (sudah dibatasi scope pemanggil) untuk tab Kunjungan [D-255]; `$term` = kata cari
     * (null = tanpa cari) yang hanya mencocokkan kolom yang tampil: nama dokter dan nama cabang; `$perPage` = jumlah baris per halaman
     * (`ListPagination`).
     *
     * @param  Builder<Visit>  $visits
     */
    public static function paginatedFor(Builder $visits, Request $request, ?string $term, int $perPage): AnonymousResourceCollection
    {
        $page = self::ordered($visits)
            ->tap(fn (Builder $query) => ListSearch::apply($query, $term, ['doctor' => 'display_name', 'branch' => 'name']))
            ->paginate($perPage)->withQueryString();

        return self::collection($page);
    }

    /**
     * Kunjungan terbaru di `$visits` (sudah dibatasi scope baca klinis pemanggil) untuk kartu Ringkasan [D-341]: `RECENT_LIMIT`
     * baris, terbaru dulu (`started_at`, lalu id), satu query kunjungan + eager load dokter dan cabang.
     *
     * @param  Builder<Visit>  $visits
     * @return list<array<string, mixed>>
     */
    public static function recentFor(Builder $visits, Request $request): array
    {
        return array_values(self::ordered($visits)->limit(self::RECENT_LIMIT)->get()->map(fn (Visit $visit): array => (new self($visit))->resolve($request))->all());
    }

    /**
     * @param  Builder<Visit>  $visits
     * @return Builder<Visit>
     */
    private static function ordered(Builder $visits): Builder
    {
        return $visits->with(['doctor', 'branch'])->orderByDesc('started_at')->orderByDesc('id');
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'started_at' => $this->started_at->toISOString(), 'doctor_name' => $this->doctor->display_name,
            'branch_name' => $this->branch->name, 'branch_timezone' => $this->branch->timezone,
        ];
    }
}
