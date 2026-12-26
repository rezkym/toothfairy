<?php

namespace Database\Seeders\NearNow;

use App\Actions\Admin\UpdateBranchOpeningHours;
use App\Actions\Schedules\UpdateDoctorLateTolerance;
use App\Enums\AccountStatus;
use App\Enums\SessionAttentionReason;
use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\User;
use App\Support\LateToleranceLimit;

class NearNowSettings
{
    private const OPEN_DAYS = [1, 2, 3, 4, 5, 6];

    private const HOURS = ['08:00', '20:00'];

    private const TOLERANCE_MINUTES = 15;

    public function __construct(
        private readonly UpdateBranchOpeningHours $updateHours,
        private readonly UpdateDoctorLateTolerance $updateTolerance,
        private readonly LateToleranceLimit $limit,
    ) {}

    public function fillHours(Branch $branch): ?string
    {
        if ($branch->openingHours()->exists()) {
            return null;
        }
        $actor = User::query()->role('superadmin')->where('account_status', AccountStatus::Active)
            ->orderByDesc('is_primary_superadmin')->orderBy('id')->first();
        if ($actor === null) {
            return null;
        }
        [$cancelled, $marked] = $this->affected($branch);
        $this->updateHours->handle($branch, array_fill_keys(self::OPEN_DAYS, self::HOURS), $actor);
        [$afterCancelled, $afterMarked] = $this->affected($branch);
        $range = str_replace(':', '.', implode('–', self::HOURS));

        return sprintf('%s: jam buka diisi Senin–Sabtu %s. %d sesi dibatalkan, %d sesi perlu ditangani.', $branch->name, $range,
            count(array_diff($afterCancelled, $cancelled)), count(array_diff($afterMarked, $marked)));
    }

    /** @return array{array<int,int>, array<int,int>} */
    private function affected(Branch $branch): array
    {
        $sessions = AppointmentSession::query()->where('branch_id', $branch->id);

        return [(clone $sessions)->where('state', SessionState::Cancelled)->pluck('id')->all(),
            $sessions->where('attention_reason', SessionAttentionReason::OutsideOpeningHours)->pluck('id')->all()];
    }

    public function fillTolerance(Doctor $doctor): ?string
    {
        if ($doctor->late_after_minutes !== null || ($limit = $this->limit->forDoctor($doctor->id)) === null) {
            return null;
        }
        $minutes = min(self::TOLERANCE_MINUTES, $limit);
        $this->updateTolerance->fillWhenEmpty($doctor, $minutes, $doctor->user()->firstOrFail());

        return "{$doctor->display_name}: toleransi keterlambatan diisi {$minutes} menit.";
    }
}
