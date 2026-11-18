<?php

namespace App\Support\Audit;

use App\Enums\AssignmentStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/**
 * Lingkup riwayat perubahan yang boleh dilihat satu pemirsa [D-250, D-244 butir 6, P4, P7]. Ditentukan ROLE, bukan izin langsung:
 * Superadmin dan pemegang izin tanpa role Admin/dokter/asisten (P4) = `all`; Admin = catatan cabangnya (P7); dokter = praktik
 * sendiri + `medical-*` kunjungannya; asisten = operasional praktik dokter yang ia bantu (assignment Active saat dibaca, tidak
 * pernah `medical-*`); akun ganda = gabungan (`medical-*` hanya dari lingkup dokter).
 */
final class AuditLogViewerScope
{
    public const ALL = 'all';

    public const BRANCHES = 'branches';

    public const PRACTICE = 'practice';

    public const BRANCHES_PRACTICE = 'branches_practice';

    /** @param  list<int>  $adminBranchIds */
    private function __construct(
        private readonly User $viewer,
        private readonly string $kind,
        private readonly bool $isAdmin,
        private readonly bool $isDoctor,
        private readonly bool $isAssistant,
        private readonly array $adminBranchIds,
        private readonly ?int $doctorId = null,
    ) {}

    public static function for(User $viewer): self
    {
        if ($viewer->hasRole('superadmin') || ! $viewer->hasAnyRole(['admin', 'doctor', 'assistant'])) {
            return new self($viewer, self::ALL, false, false, false, []);
        }

        $isAdmin = $viewer->hasRole('admin');
        $isDoctor = $viewer->hasRole('doctor');
        $isAssistant = $viewer->hasRole('assistant');
        $practice = $isDoctor || $isAssistant;
        $kind = match (true) {
            $isAdmin && $practice => self::BRANCHES_PRACTICE,
            $isAdmin => self::BRANCHES,
            default => self::PRACTICE,
        };
        $adminBranchIds = $isAdmin ? array_values($viewer->adminBranches->pluck('id')->map(fn ($id): int => (int) $id)->all()) : [];

        // Role dokter tanpa profil dokter: tidak ada praktik, jadi tidak ada lingkup dokter dan tidak ada akses `medical-*` (gagal-tertutup).
        $doctorId = $isDoctor ? $viewer->doctor?->id : null;

        return new self($viewer, $kind, $isAdmin, $isDoctor, $isAssistant, $adminBranchIds, $doctorId);
    }

    public function kind(): string
    {
        return $this->kind;
    }

    public function isAll(): bool
    {
        return $this->kind === self::ALL;
    }

    /** @return list<string> subset ['doctor', 'assistant'] */
    public function practiceRoles(): array
    {
        return array_values(array_filter([$this->isDoctor ? 'doctor' : null, $this->isAssistant ? 'assistant' : null]));
    }

    public function canViewMedicalLogs(): bool
    {
        return $this->isAll() || $this->doctorId !== null;
    }

    /** Admin cabang (sendirian atau digabung peran praktik). */
    public function includesBranches(): bool
    {
        return $this->isAdmin;
    }

    /**
     * Jenis log yang boleh dipilih pada filter; null = semua.
     *
     * @return list<string>|null
     */
    public function allowedLogNames(): ?array
    {
        if ($this->isAll()) {
            return null;
        }

        $names = [
            ...($this->isAdmin ? BranchAuditScope::adminFilterLogNames() : []),
            ...($this->doctorId !== null ? PracticeAuditScope::doctorFilterLogNames() : []),
            ...($this->isDoctor && $this->doctorId === null ? PracticeAuditScope::operationalFilterLogNames() : []),
            ...($this->isAssistant ? PracticeAuditScope::operationalFilterLogNames() : []),
        ];

        return array_values(array_unique($names));
    }

    /**
     * Cabang yang boleh tampil di detail (irisan daftar cabang di before/after); null = tidak disaring.
     *
     * @return list<int>|null
     */
    public function detailBranchIds(): ?array
    {
        if ($this->isAll()) {
            return null;
        }

        $ids = $this->adminBranchIds;
        if ($this->doctorId !== null) {
            $ids = [...$ids, ...DB::table('doctor_branches')->where('doctor_id', $this->doctorId)->pluck('branch_id')->all()];
        }
        if ($this->isAssistant) {
            $ids = [...$ids, ...DB::table('doctor_assistant_assignments')->where('assistant_user_id', $this->viewer->id)
                ->where('status', AssignmentStatus::Active->value)->pluck('branch_id')->all()];
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * Batasi query ke catatan yang boleh dilihat; satu query dengan OR antar EXISTS (tanpa query per baris).
     *
     * @param  Builder<Activity>  $query
     * @return Builder<Activity>
     */
    public function constrain(Builder $query): Builder
    {
        if ($this->isAll()) {
            return $query;
        }

        $clauses = 0;
        $query->where(function (Builder $any) use (&$clauses): void {
            if ($this->isAdmin) {
                $clauses++;
                $any->orWhere(fn (Builder $admin) => BranchAuditScope::constrainToAdminTypes($admin)->whereExists(fn ($exists) => $exists->select(DB::raw(1))
                    ->from('activity_log_branches')->whereColumn('activity_log_branches.activity_log_id', 'activity_log.id')
                    ->whereIn('activity_log_branches.branch_id', $this->adminBranchIds)));
            }
            if ($this->doctorId !== null) {
                $clauses++;
                $doctorId = $this->doctorId;
                $any->orWhere(fn (Builder $doctor) => PracticeAuditScope::constrainToDoctorTypes($doctor)->whereExists(fn ($exists) => $exists->select(DB::raw(1))
                    ->from('activity_log_practices')->whereColumn('activity_log_practices.activity_log_id', 'activity_log.id')
                    ->where('activity_log_practices.doctor_id', $doctorId)));
            }
            if ($this->isAssistant) {
                $clauses++;
                $any->orWhere(fn (Builder $assistant) => PracticeAuditScope::constrainToOperational($assistant)->whereExists(fn ($exists) => $exists->select(DB::raw(1))
                    ->from('activity_log_practices')
                    ->join('doctor_assistant_assignments as dsa', 'dsa.doctor_id', '=', 'activity_log_practices.doctor_id')
                    ->whereColumn('activity_log_practices.activity_log_id', 'activity_log.id')
                    ->where('dsa.assistant_user_id', $this->viewer->id)->where('dsa.status', AssignmentStatus::Active->value)
                    ->where(fn ($branch) => $branch->whereNull('activity_log_practices.branch_id')->orWhereColumn('dsa.branch_id', 'activity_log_practices.branch_id'))));
            }
        });

        // Closure `where` tanpa klausul diabaikan Laravel (query tidak dibatasi): tanpa lingkup apa pun, tidak mengembalikan apa-apa.
        return $clauses === 0 ? $query->whereRaw('1 = 0') : $query;
    }
}
