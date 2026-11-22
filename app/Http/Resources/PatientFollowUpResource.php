<?php

namespace App\Http\Resources;

use App\Enums\FollowUpStatus;
use App\Models\FollowUp;
use App\Models\User;
use App\Support\ListPagination;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Baris jadwal kontrol untuk pasien [D-189, DL-32; glossary §7: selalu terlihat, tanpa flag]. Whitelist: tanpa ID pasien/dokter/
 * kunjungan/akun/pembuat, tanpa catatan medis. `id` hanya kunci daftar. `note` = Saran kontrol (bukan `recommendation` catatan medis).
 *
 * @mixin FollowUp
 */
class PatientFollowUpResource extends JsonResource
{
    /**
     * Seluruh tindak lanjut pasien dalam akun `owner`: Terjadwal dulu (tanggal naik, tanpa tanggal terakhir, lalu id), lalu
     * Selesai/Dibatalkan (id turun). Query tetap (4), tanpa N+1.
     *
     * @return list<array<string, mixed>>
     */
    public static function listFor(User $owner, Request $request): array
    {
        return array_values(self::ordered(self::ownedBy($owner))->get()->map(fn (FollowUp $followUp): array => (new self($followUp))->resolve($request))->all());
    }

    /**
     * Satu halaman tindak lanjut akun `owner` untuk `patient/follow-ups/index` [D-255], urutan sama dengan `listFor`; `$pattern` =
     * pola `LIKE` (null = tanpa cari) yang hanya mencocokkan kolom yang tampil: nama anggota, dokter, dan cabang (Saran kontrol tidak dicari).
     */
    public static function paginatedFor(User $owner, Request $request, ?string $pattern): AnonymousResourceCollection
    {
        $page = self::ordered(self::ownedBy($owner))
            ->when($pattern !== null, fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->whereHas('patient', fn (Builder $patient) => $patient->where('name', 'like', $pattern))
                ->orWhereHas('doctor', fn (Builder $doctor) => $doctor->where('display_name', 'like', $pattern))
                ->orWhereHas('visit.branch', fn (Builder $branch) => $branch->where('name', 'like', $pattern))))
            ->paginate(ListPagination::PER_PAGE)->withQueryString();

        return self::collection($page);
    }

    /**
     * Kontrol berikutnya [D-189]: Terjadwal bertanggal, `due_on` tidak sebelum hari ini menurut zona cabang kunjungan [D-188],
     * terdekat dulu (tanggal, id); null bila tidak ada. Batas bawah SQL = hari ini paling awal di dunia (UTC−12), zona cabang disaring di PHP.
     *
     * @return array<string, mixed>|null
     */
    public static function nextFor(User $owner, Request $request): ?array
    {
        $next = self::ownedBy($owner)->where('status', FollowUpStatus::Scheduled)
            ->whereNotNull('due_on')->where('due_on', '>=', now('UTC')->subDay()->toDateString())
            ->reorder()->orderBy('due_on')->orderBy('id')->get()
            ->first(fn (FollowUp $followUp): bool => $followUp->due_on->toDateString() >= now($followUp->visit->branch->timezone)->toDateString());

        return $next === null ? null : (new self($next))->resolve($request);
    }

    /** @return Builder<FollowUp> */
    private static function ownedBy(User $owner): Builder
    {
        return FollowUp::query()->whereHas('patient', fn (Builder $patients) => $patients->where('account_user_id', $owner->id))
            ->with(['patient', 'doctor', 'visit.branch'])->orderByDesc('id');
    }

    /**
     * Urutan daftar [D-189] di SQL: Terjadwal bertanggal (tanggal naik, id), Terjadwal tanpa tanggal, lalu Selesai/Dibatalkan (id turun).
     *
     * @param  Builder<FollowUp>  $followUps
     * @return Builder<FollowUp>
     */
    private static function ordered(Builder $followUps): Builder
    {
        $scheduled = FollowUpStatus::Scheduled->value;

        return $followUps->reorder()
            ->orderByRaw('status <> ?', [$scheduled])
            ->orderByRaw('CASE WHEN status = ? AND due_on IS NULL THEN 1 ELSE 0 END', [$scheduled])
            ->orderByRaw('CASE WHEN status = ? THEN due_on END', [$scheduled])
            ->orderByRaw('CASE WHEN status = ? THEN id END', [$scheduled])
            ->orderByDesc('id');
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $branch = $this->visit->branch;

        return [
            'id' => $this->id, 'patient_name' => $this->patient->name, 'doctor_name' => $this->doctor->display_name,
            'branch_name' => $branch->name, 'branch_timezone' => $branch->timezone,
            'due_on' => $this->due_on?->toDateString(), 'note' => $this->note,
            'status' => $this->status->value, 'status_label' => $this->status->label(),
        ];
    }
}
