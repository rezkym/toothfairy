<?php

namespace App\Support;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\DoctorBranch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/** D-161: rekap SQL baca-saja; opsi/default sesi tetap milik StaffQueueData. */
class StaffDashboardData
{
    public function __construct(
        private readonly StaffQueueData $queueData,
        private readonly NeedsAttentionSessions $needsAttention,
        private readonly RemainingPatientsAfterPassed $remainingPatients,
    ) {}

    /** @return array{counts: stdClass, sessions: Collection<int, AppointmentSession>, practices: Collection<int, DoctorBranch>, next_session_id: int|null, needs_attention: array{sessions: array{rows: list<AppointmentSession>, total: int}|null, appointments: array{rows: list<Appointment>, total: int, canReschedule: bool}|null}} */
    public function build(User $user): array
    {
        $sessions = $user->can('queue.manage')
            ? $this->queueData->optionSessions($user)->with('currentAppointment')
                ->withCount(['appointments as filled_capacity' => $this->filterConsumingCapacity(...)])->get()
            : new Collection;

        return [
            'counts' => $this->counts($user),
            'sessions' => $sessions,
            'practices' => DoctorBranch::query()->operableBy($user, 'appointments.manage')->with(['doctor', 'branch'])
                ->orderBy('doctor_id')->orderBy('branch_id')->get(),
            'next_session_id' => $this->queueData->defaultSession($sessions)?->id,
            'needs_attention' => ['sessions' => $this->needsAttention->build($user), 'appointments' => $this->remainingPatients->build($user)],
        ];
    }

    private function counts(User $user): stdClass
    {
        $priority = Appointment::query()->prioritySessions()->select('appointments.id');
        $byStatus = Appointment::query()->operableBy($user)
            ->leftJoinSub($priority, 'priority', 'priority.id', '=', 'appointments.id')
            ->select('appointments.status')->selectRaw('COUNT(*) AS total_count, COUNT(priority.id) AS today_count')
            ->groupBy('appointments.status');
        // D-161 USER, D-641: enam status disetujui (Tidak Hadir ikut walau tidak lagi memakai kuota).
        $approvedStatuses = AppointmentStatus::approvedValues();
        $placeholders = implode(', ', array_fill(0, count($approvedStatuses), '?'));

        $counts = DB::query()->fromSub($byStatus, 'status_counts')
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN total_count ELSE 0 END), 0) AS pending_approval', [AppointmentStatus::PendingApproval->value])
            ->selectRaw('COALESCE(SUM(CASE WHEN status IN ('.$placeholders.') THEN today_count ELSE 0 END), 0) AS registered_today', $approvedStatuses)
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN today_count ELSE 0 END), 0) AS waiting', [AppointmentStatus::Waiting->value])
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN today_count ELSE 0 END), 0) AS completed_today', [AppointmentStatus::Completed->value])
            ->sole();
        // Pengingat BOOK-17 (D-123) satu sumber: `reminderCount` juga dipakai kalender asisten.
        $counts->reminder_count = $this->reminderCount($user);

        return $counts;
    }

    /**
     * Pengingat BOOK-17 (D-123): pendaftaran menunggu persetujuan pada sesi hari ini atau berjalan (`prioritySessions`) dalam
     * scope praktik `user`. Satu definisi untuk dashboard lama dan kalender asisten.
     */
    public function reminderCount(User $user): int
    {
        return Appointment::query()->operableBy($user)->prioritySessions()->where('status', AppointmentStatus::PendingApproval)->count();
    }

    /** @param Builder<Appointment> $query */
    private function filterConsumingCapacity(Builder $query): void
    {
        $query->consumingCapacity();
    }
}
