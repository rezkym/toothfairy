<?php

namespace App\Actions\Admin;

use App\Models\User;
use App\Support\Audit\BranchAuditScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

class ListAuditLogs
{
    public const PER_PAGE = 20;

    /**
     * Daftar audit terbaru dulu [D-218]. Pelaku diisi ke relasi `causer` (hanya id dan nama akun) dengan satu query, subjek tidak dimuat.
     *
     * Admin cabang [D-242 3d, D-244 butir 5, P7]: hanya catatan yang berkaitan dengan cabangnya (`activity_log_branches`) dan hanya
     * jenis operasional P7, tidak pernah `medical-*`. Superadmin dan pemegang izin non-Admin (P4) tidak berubah.
     *
     * @param  array{log_name: ?string, causer: ?string, date_from: ?string, date_to: ?string}  $filters
     * @return LengthAwarePaginator<int, Activity>
     */
    public function handle(array $filters, ?User $viewer = null): LengthAwarePaginator
    {
        $logs = Activity::query()
            ->when($viewer?->isBranchScopedAdmin() === true, fn (Builder $query) => $this->restrictToBranchAdmin($query, $viewer))
            ->when($filters['log_name'] !== null, fn ($query) => $query->where('log_name', $filters['log_name']))
            ->when($filters['causer'] !== null, fn ($query) => $query->where('causer_type', (new User)->getMorphClass())
                ->whereIn('causer_id', User::query()->where('name', 'like', '%'.addcslashes((string) $filters['causer'], '\\%_').'%')->select('id')))
            ->when($filters['date_from'] !== null && $filters['date_to'] !== null, fn ($query) => $query
                ->where('created_at', '>=', $this->startOfClinicDay((string) $filters['date_from']))
                ->where('created_at', '<', $this->startOfClinicDay((string) $filters['date_to'])->addDay()))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(self::PER_PAGE)->withQueryString();

        $this->attachCausers($logs);

        return $logs;
    }

    /**
     * @param  Builder<Activity>  $query
     * @return Builder<Activity>
     */
    private function restrictToBranchAdmin(Builder $query, ?User $viewer): Builder
    {
        $branchIds = $viewer?->adminBranches->pluck('id')->all() ?? [];

        return BranchAuditScope::constrainToAdminTypes($query)->whereExists(fn ($exists) => $exists->select(DB::raw(1))
            ->from('activity_log_branches')
            ->whereColumn('activity_log_branches.activity_log_id', 'activity_log.id')
            ->whereIn('activity_log_branches.branch_id', $branchIds));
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
