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
