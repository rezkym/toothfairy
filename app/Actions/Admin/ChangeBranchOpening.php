<?php

namespace App\Actions\Admin;

use App\Actions\Schedules\ReconcileAffectedSessions;
use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\User;
use App\Support\AffectedSessionsRetry;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Bingkai keempat simpanan jam buka cabang: satu transaksi dengan urutan kunci dokter → cabang, lalu sesi yang kini di luar jam buka
 * dibatalkan atau ditandai (domains/03-schedule-sessions/data.md §3, domains/02-access-organization/data.md §3).
 */
class ChangeBranchOpening
{
    private const array OPENING_RELATIONS = ['openingHours', 'openingExceptions'];

    public function __construct(
        private readonly ReconcileAffectedSessions $reconcileAffectedSessions,
        private readonly AffectedSessionsRetry $affectedSessionsRetry,
    ) {}

    /**
     * @template TResult
     *
     * @param  string  $errorKey  isian layar tempat pesan "sedang dipakai petugas lain" tampil
     * @param  Closure(Branch): TResult  $change  menulis jam buka dan auditnya; menerima cabang yang terkunci
     * @return TResult
     */
    public function handle(Branch $branch, User $actor, string $errorKey, Closure $change): mixed
    {
        return $this->affectedSessionsRetry->handle($errorKey, function () use ($branch, $actor, $change): mixed {
            // Dibaca sebelum transaksi agar kunci dokter dapat diambil sebelum cabang tanpa membuka snapshot.
            $doctorIds = $this->doctorIdsWithUpcomingSessions($branch);

            return DB::transaction(function () use ($branch, $actor, $change, $doctorIds): mixed {
                if ($doctorIds !== []) {
                    Doctor::query()->whereKey($doctorIds)->orderBy('id')->sharedLock()->pluck('id');
                }
                $locked = Branch::query()->lockForUpdate()->findOrFail($branch->id);
                $before = $locked->withoutRelations()->load(self::OPENING_RELATIONS);
                $result = $change($locked);
                $after = $locked->withoutRelations()->load(self::OPENING_RELATIONS);
                $this->reconcileAffectedSessions->handleOpeningHours($before, $after, $doctorIds, $actor);

                return $result;
            });
        });
    }

    /** @return list<int> urut id */
    private function doctorIdsWithUpcomingSessions(Branch $branch): array
    {
        return array_values(AppointmentSession::query()->where('branch_id', $branch->id)->where('starts_at', '>', now('UTC'))
            ->where('state', '!=', SessionState::Cancelled)->distinct()->orderBy('doctor_id')->pluck('doctor_id')
            ->map(fn (mixed $id): int => (int) $id)->all());
    }
}
