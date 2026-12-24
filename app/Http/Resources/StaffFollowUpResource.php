<?php

namespace App\Http\Resources;

use App\Enums\FollowUpStatus;
use App\Models\FollowUp;
use App\Models\User;
use App\Models\Visit;
use App\Support\ListSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Baris tab Kontrol petugas [D-189, D-188]; whitelist: tanpa ID pasien/dokter/pembuat. `can_update` = hak ubah halaman
 * (`$mayEdit`) dan masih Terjadwal (selesai/dibatalkan final). Pola `StaffMedicalFileResource` (D-186).
 *
 * @mixin FollowUp
 */
class StaffFollowUpResource extends JsonResource
{
    public function __construct(FollowUp $resource, protected bool $canUpdate, protected bool $withVisit = false)
    {
        parent::__construct($resource);
    }

    /**
     * Tindak lanjut kunjungan di `$visits` (sudah dibatasi scope pemanggil), id turun, tanpa pagination; query tetap.
     * `$mayEdit` kunjungan itu: bila `$ownerUser` diberikan, hak ubah = dokter pemilik kunjungan tindak lanjut itu
     * (padanan `VisitPolicy::updateFollowUp` tanpa Gate per baris); bila null, nilainya `$mayEdit` untuk semua baris.
     *
     * @param  Builder<Visit>  $visits
     * @return list<array<string, mixed>>
     */
    public static function listFor(Builder $visits, Request $request, bool $mayEdit, bool $withVisit = false, ?User $ownerUser = null): array
    {
        $followUps = self::forVisits($visits)->when($withVisit, fn (Builder $query) => $query->with('visit', 'doctor'))->get();
        $ownDoctorId = $ownerUser?->doctor()->value('id');

        return array_values($followUps->map(fn (FollowUp $followUp): array => (new self(
            $followUp, self::editable($followUp, $mayEdit, $ownerUser, $ownDoctorId), $withVisit,
        ))->resolve($request))->all());
    }

    /**
     * Satu halaman tindak lanjut tab Kontrol `staff/patients/show` [D-255], id turun, dengan info kunjungan; `$term` = kata
     * cari (null = tanpa cari) yang hanya mencocokkan kolom yang tampil: nama dokter (Saran kontrol tidak dicari).
     * Hak ubah per baris seperti `listFor` dengan `$ownerUser`; `$perPage` = jumlah baris per halaman (`ListPagination`).
     *
     * @param  Builder<Visit>  $visits
     */
    public static function paginatedFor(Builder $visits, Request $request, bool $mayEdit, User $ownerUser, ?string $term, int $perPage): AnonymousResourceCollection
    {
        $ownDoctorId = $ownerUser->doctor()->value('id');
        $page = self::forVisits($visits)->with('visit', 'doctor')
            ->tap(fn (Builder $query) => ListSearch::apply($query, $term, ['doctor' => 'display_name']))
            ->paginate($perPage)->withQueryString();
        $page->through(fn (FollowUp $followUp): self => new self($followUp, self::editable($followUp, $mayEdit, $ownerUser, $ownDoctorId), true));

        return self::collection($page);
    }

    /**
     * @param  Builder<Visit>  $visits
     * @return Builder<FollowUp>
     */
    private static function forVisits(Builder $visits): Builder
    {
        return FollowUp::query()->whereIn('visit_id', $visits->select('visits.id'))->orderByDesc('id');
    }

    private static function editable(FollowUp $followUp, bool $mayEdit, ?User $ownerUser, ?int $ownDoctorId): bool
    {
        return $mayEdit && $followUp->status === FollowUpStatus::Scheduled && ($ownerUser === null || $followUp->doctor_id === $ownDoctorId);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'due_on' => $this->due_on?->toDateString(), 'note' => $this->note,
            'status' => $this->status->value, 'status_label' => $this->status->label(), 'can_update' => $this->canUpdate,
            'version' => $this->version,
            ...($this->withVisit ? [
                'visit_id' => $this->visit_id, 'visit_started_at' => $this->visit->started_at->toISOString(), 'doctor_name' => $this->doctor->display_name,
            ] : []),
        ];
    }
}
