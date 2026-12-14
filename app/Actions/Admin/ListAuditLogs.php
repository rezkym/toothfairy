<?php

namespace App\Actions\Admin;

use App\Models\User;
use App\Support\Audit\AuditLogViewerScope;
use App\Support\ListPagination;
use App\Support\ListSearch;
use App\Support\ListSort;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Spatie\Activitylog\Models\Activity;

class ListAuditLogs
{
    /**
     * Daftar audit terbaru dulu [D-218]. Pelaku diisi ke relasi `causer` (hanya id dan nama akun) dengan satu query, subjek tidak dimuat.
     *
     * Lingkup pemirsa [D-250, D-244 butir 5, P4, P7] ada di `AuditLogViewerScope`: Admin cabang (jenis P7 di cabangnya), dokter
     * (praktik sendiri + `medical-*` kunjungannya), asisten (operasional praktik dokter yang ia bantu), gabungan untuk akun ganda;
     * Superadmin melihat semua; akun tanpa role petugas mendapat 403 dan lingkup kosong [D-581, D-244 P4].
     *
     * @param  array{log_name: ?string, causer: ?string, date_from: ?string, date_to: ?string}  $filters
     * @param  array<string, mixed>  $validated  hasil `IndexAuditLogRequest::validated()` (kunci `sort`, `direction`, dan `per_page`)
     * @return LengthAwarePaginator<int, Activity>
     */
    public function handle(array $filters, ListSort $sort, array $validated, ?User $viewer = null): LengthAwarePaginator
    {
        $query = Activity::query()
            ->when($viewer !== null, fn (Builder $query) => AuditLogViewerScope::for($viewer)->constrain($query))
            ->when($filters['log_name'] !== null, fn ($query) => $query->where('log_name', $filters['log_name']))
            ->when($filters['causer'] !== null, fn ($query) => $query->where('causer_type', (new User)->getMorphClass())
                ->whereIn('causer_id', User::query()->where('name', 'like', ListSearch::pattern((string) $filters['causer']))->select('id')))
            ->when($filters['date_from'] !== null && $filters['date_to'] !== null, fn ($query) => $query
                ->where('created_at', '>=', $this->startOfClinicDay((string) $filters['date_from']))
                ->where('created_at', '<', $this->startOfClinicDay((string) $filters['date_to'])->addDay()));
        $sort->apply($query, $validated);
        $logs = $query->paginate(ListPagination::perPage($validated))->withQueryString();

        $this->attachCausers($logs);

        return $logs;
    }

    /** Awal hari kalender zona klinik, dalam UTC. */
    private function startOfClinicDay(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date, config()->string('clinic.timezone'))->utc();
    }

    /** @param  LengthAwarePaginator<int, Activity>  $logs */
    private function attachCausers(LengthAwarePaginator $logs): void
    {
        $userType = (new User)->getMorphClass();
        $ids = $logs->getCollection()->where('causer_type', $userType)->pluck('causer_id')->unique()->all();
        $users = User::query()->whereIn('id', $ids)->select(['id', 'name'])->get()->keyBy('id');

        foreach ($logs->getCollection() as $log) {
            $log->setRelation('causer', $log->causer_type === $userType ? $users->get($log->causer_id) : null);
        }
    }
}
