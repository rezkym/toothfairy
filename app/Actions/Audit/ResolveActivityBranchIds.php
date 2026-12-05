<?php

namespace App\Actions\Audit;

use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Support\Audit\BranchAuditScope;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/**
 * Penentu cabang satu catatan audit [D-244 butir 5]: SATU sumber aturan untuk penulisan (`LogActivityWithBranches`) dan backfill.
 * Aturan pertama yang menghasilkan himpunan tak kosong menang (himpunan boleh berisi beberapa cabang):
 * (1) `scope.branch_id`; (2) `scope.branch_ids`; (3) `properties.branch_id`; (4) `before/after.branch_ids` dan id pada
 * `before/after.branches`; (5) sesi (`appointment_session_id`, juga di before/after) → cabang sesi; (6) subject Cabang;
 * (7) jenis C — pengguna target pada saat tulis (cabang aktif dokter, assignment asisten Active, cabang Admin); dilewati bila
 * `$certainOnly` (backfill hanya jenis A/B yang cabangnya pasti). Khusus reset manual/akun sementara berobjek PASIEN murni, cabang = cabang
 * pelaku saat tulis [D-251 butir 6] (jenis C juga; catatan lama tidak diisi ulang). Penyaring jenis log ada di `BranchAuditScope`.
 */
class ResolveActivityBranchIds
{
    /**
     * @return list<int> id cabang unik, terurut naik; `$verify` memastikan cabangnya ada (FK).
     */
    public function handle(Activity $activity, bool $certainOnly = false, bool $verify = true): array
    {
        $properties = $activity->properties?->toArray() ?? [];
        /** @var list<int> $ids */
        $ids = $this->fromProperties($properties);
        if ($ids === []) {
            $ids = $this->fromSessions($properties);
        }
        if ($ids === []) {
            $ids = $this->fromSubjectBranch($activity);
        }
        if ($ids === [] && ! $certainOnly) {
            $ids = $this->fromPatientTarget($activity) ?? $this->fromTargetUser($activity, $properties);
        }

        return $verify ? $this->existing($ids) : $this->normalize($ids);
    }

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    public function existing(array $ids): array
    {
        $ids = $this->normalize($ids);

        return $ids === [] ? [] : $this->normalize(Branch::query()->whereIn('id', $ids)->pluck('id')->all());
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return list<int>
     */
    private function fromProperties(array $properties): array
    {
        foreach (['scope.branch_id', 'scope.branch_ids', 'branch_id'] as $path) {
            $ids = $this->normalize(Arr::wrap(Arr::get($properties, $path)));
            if ($ids !== []) {
                return $ids;
            }
        }

        $ids = [];
        foreach (['before', 'after'] as $side) {
            $ids = [...$ids, ...Arr::wrap(Arr::get($properties, "{$side}.branch_ids")), ...Arr::wrap(Arr::pluck(Arr::wrap(Arr::get($properties, "{$side}.branches")), 'id'))];
        }

        return $this->normalize($ids);
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return list<int>
     */
    private function fromSessions(array $properties): array
    {
        $sessionIds = $this->normalize([
            ...Arr::wrap(Arr::get($properties, 'appointment_session_id')),
            ...Arr::wrap(Arr::get($properties, 'before.appointment_session_id')),
            ...Arr::wrap(Arr::get($properties, 'after.appointment_session_id')),
        ]);

        return $sessionIds === [] ? [] : $this->normalize(AppointmentSession::query()->whereIn('id', $sessionIds)->pluck('branch_id')->all());
    }

    /** @return list<int> */
    private function fromSubjectBranch(Activity $activity): array
    {
        return $activity->subject_type === (new Branch)->getMorphClass() && $activity->subject_id !== null ? [(int) $activity->subject_id] : [];
    }

    /**
     * Reset password manual dan akun sementara yang targetnya PASIEN murni [D-251 butir 6, D-128]: akun pasien tidak terikat cabang,
     * jadi cabangnya = cabang PELAKU pada saat tulis (Superadmin menang atas peran lain = tanpa cabang; Admin: `admin_branches`;
     * dokter: pasangan aktif; asisten: assignment Active; akun ganda: gabungan; pemegang izin tanpa role: tanpa cabang). Pasien yang
     * juga staf bukan target pasien murni dan tetap memakai aturan target (`fromTargetUser`). `null` = bukan kasus ini.
     *
     * @return list<int>|null
     */
    private function fromPatientTarget(Activity $activity): ?array
    {
        if ($activity->log_name !== BranchAuditScope::AUTH_LOG_NAME || ! in_array($activity->description, BranchAuditScope::ADMIN_AUTH_ACTIONS, true)
            || $activity->subject_type !== (new User)->getMorphClass() || $activity->subject_id === null) {
            return null;
        }

        $target = User::query()->find($activity->subject_id);
        if ($target === null || ! $target->hasRole('patient') || $target->hasAnyRole(['admin', 'superadmin', 'doctor', 'assistant'])) {
            return null;
        }

        $actor = $activity->causer_type === (new User)->getMorphClass() && $activity->causer_id !== null ? User::query()->find($activity->causer_id) : null;
        if ($actor === null || $actor->hasRole('superadmin')) {
            return [];
        }

        $ids = [];
        if ($actor->hasRole('admin')) {
            $ids = [...$ids, ...DB::table('admin_branches')->where('admin_user_id', $actor->id)->pluck('branch_id')->all()];
        }
        if ($actor->hasRole('doctor')) {
            $ids = [...$ids, ...DoctorBranch::query()->where('is_active', true)->whereIn('doctor_id', Doctor::query()->where('user_id', $actor->id)->select('id'))->pluck('branch_id')->all()];
        }
        if ($actor->hasRole('assistant')) {
            $ids = [...$ids, ...DoctorAssistantAssignment::query()->where('assistant_user_id', $actor->id)->where('status', 'active')->pluck('branch_id')->all()];
        }

        return $this->normalize($ids);
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return list<int>
     */
    private function fromTargetUser(Activity $activity, array $properties): array
    {
        $doctorIds = $this->normalize(Arr::wrap(Arr::get($properties, 'scope.doctor_id', Arr::get($properties, 'doctor_id'))));
        $userId = null;
        if ($activity->subject_type === (new User)->getMorphClass()) {
            $userId = (int) $activity->subject_id;
        } elseif ($activity->subject_type === (new Doctor)->getMorphClass()) {
            $doctorIds = $this->normalize([...$doctorIds, (int) $activity->subject_id]);
        }

        $ids = DoctorBranch::query()->whereIn('doctor_id', $doctorIds)->where('is_active', true)->pluck('branch_id')->all();
        if ($userId !== null) {
            $ids = [
                ...$ids,
                ...DoctorBranch::query()->where('is_active', true)->whereIn('doctor_id', Doctor::query()->where('user_id', $userId)->select('id'))->pluck('branch_id')->all(),
                ...DoctorAssistantAssignment::query()->where('assistant_user_id', $userId)->where('status', 'active')->pluck('branch_id')->all(),
                ...DB::table('admin_branches')->where('admin_user_id', $userId)->pluck('branch_id')->all(),
            ];
        }

        return $this->normalize($ids);
    }

    /**
     * @param  array<array-key, mixed>  $ids
     * @return list<int>
     */
    private function normalize(array $ids): array
    {
        $clean = array_values(array_unique(array_map('intval', array_filter($ids, fn ($id): bool => is_int($id) || (is_string($id) && ctype_digit($id))))));
        sort($clean);

        return $clean;
    }
}
