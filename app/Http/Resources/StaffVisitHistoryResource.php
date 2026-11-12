<?php

namespace App\Http\Resources;

use App\Models\Visit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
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
        return array_values($visits->with(['doctor', 'branch'])->orderByDesc('started_at')->orderByDesc('id')->get()
            ->map(fn (Visit $visit): array => (new self($visit))->resolve($request))->all());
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
