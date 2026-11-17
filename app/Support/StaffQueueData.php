<?php

namespace App\Support;

use App\Actions\Queue\MarkLateAppointments;
use App\Actions\Queue\ReorderQueue;
use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Http\Resources\QueueAppointmentResource;
use App\Http\Resources\QueueSessionResource;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/** D-156: opsi dan lima props dinamis yang sama untuk halaman serta polling antrean petugas. */
class StaffQueueData
{
    /** Status yang tampil sebagai baris antrean; pending_approval, rejected, dan cancelled bukan bagian antrean. */
    private const ROW_STATUSES = [
        AppointmentStatus::Registered, AppointmentStatus::Waiting, AppointmentStatus::InService,
        AppointmentStatus::Late, AppointmentStatus::Completed, AppointmentStatus::NoShow,
    ];

    public function __construct(private readonly MarkLateAppointments $markLateAppointments) {}

    /** @return array<string, mixed> */
    public function buildProps(Request $request, ?AppointmentSession $session): array
    {
        if ($session !== null) {
            // D-150 (PRD §7.5): evaluasi Terlambat sebelum baris dan props disusun; refresh agar queue_version mutakhir.
            $this->markLateAppointments->handle($session);
            $session->refresh();
        }

        $rows = $session === null ? new Collection : Appointment::query()->with(['patient', 'visit'])
            ->where('appointment_session_id', $session->id)->whereIn('status', self::ROW_STATUSES)
            ->orderBy('sort_order')->orderBy('id')->get();
        $serving = $rows->where('status', AppointmentStatus::InService)->sortBy('id')->first();
        $someoneInService = $serving !== null;
        $canOpenVisits = $this->canOpenVisits($request, $rows);
        $reorderIds = $rows->whereIn('status', ReorderQueue::REORDERABLE_STATUSES)->values()->modelKeys();

        return [
            'session' => $session === null ? null : (new QueueSessionResource($session, $serving?->queue_number))->resolve($request),
            'counts' => [
                'registered' => $rows->where('status', AppointmentStatus::Registered)->count(),
                'waiting' => $rows->where('status', AppointmentStatus::Waiting)->count(),
                'late' => $rows->where('status', AppointmentStatus::Late)->count(),
                'completed' => $rows->where('status', AppointmentStatus::Completed)->count(),
            ],
            'appointments' => $rows->map(fn (Appointment $row): array => (new QueueAppointmentResource($row, $someoneInService, $canOpenVisits))->resolve($request))->all(),
            'call_next' => $this->callNextState($session, $rows, $serving),
            'reorder' => ['enabled' => count($reorderIds) >= ReorderQueue::MIN_APPOINTMENTS, 'appointment_ids' => $reorderIds],
        ];
    }

    /**
     * OQ-25: satu pemeriksaan VisitPolicy::view untuk seluruh halaman. Semua baris satu sesi = satu dokter × cabang, dan
     * kunjungan menyalin doctor_id/branch_id dari sesi (D-147), jadi hasilnya sama untuk semua baris; cabang "dokter lain
     * yang pernah menangani" tidak berlaku karena antrean hanya terbuka bagi pengguna praktik itu (queue.manage). Tanpa kunjungan, policy tidak dipanggil.
     *
     * @param  Collection<int, Appointment>  $rows
     */
    private function canOpenVisits(Request $request, Collection $rows): bool
    {
        $visit = $rows->first(fn (Appointment $row): bool => $row->visit !== null)?->visit;

        return $visit !== null && $request->user()?->can('view', $visit) === true;
    }

    /**
     * Sesi dalam scope `queue.manage` pada tanggal lokal cabang hari ini atau sedang berjalan, tanpa cancelled (D-148).
     *
     * @return Builder<AppointmentSession>
     */
    public function optionSessions(User $user): Builder
    {
        $now = now('UTC');
        $timezones = Branch::query()->distinct()->pluck('timezone');
        $sessions = AppointmentSession::query()->with(['doctor', 'branch'])->where('state', '!=', SessionState::Cancelled)
            ->where(function (Builder $day) use ($now, $timezones): void {
                $day->where(fn (Builder $running) => $running->where('starts_at', '<=', $now)->where('ends_at', '>', $now));
                foreach ($timezones as $timezone) {
                    $midnight = ClinicClock::toBranchTimezone($now, $timezone)->startOfDay();
                    $day->orWhere(fn (Builder $local) => $local->whereHas('branch', fn (Builder $branch) => $branch->where('timezone', $timezone))
                        ->where('starts_at', '>=', ClinicClock::toUtc($midnight))->where('starts_at', '<', ClinicClock::toUtc($midnight->addDay())));
                }
            });
        if (! $user->hasRole('superadmin')) {
            $sessions->whereExists(DoctorBranch::query()->operableBy($user, 'queue.manage')->selectRaw('1')
                ->whereColumn('doctor_branches.doctor_id', 'appointment_sessions.doctor_id')
                ->whereColumn('doctor_branches.branch_id', 'appointment_sessions.branch_id'));
        }

        return $sessions->orderBy('starts_at')->orderBy('id');
    }

    /**
     * Berjalan (starts_at terkecil) → berikutnya (starts_at terkecil) → yang terakhir selesai (starts_at terbesar).
     *
     * @param  Collection<int, AppointmentSession>  $options
     */
    public function defaultSession(Collection $options): ?AppointmentSession
    {
        $now = CarbonImmutable::now('UTC');

        return $options->first(fn (AppointmentSession $session): bool => $session->starts_at <= $now && $session->ends_at > $now)
            ?? $options->first(fn (AppointmentSession $session): bool => $session->starts_at > $now)
            ?? $options->last();
    }

    /**
     * @param  Collection<int, Appointment>  $rows
     * @return array{enabled: bool, reason: string|null}
     */
    private function callNextState(?AppointmentSession $session, Collection $rows, ?Appointment $serving): array
    {
        if ($session === null) {
            return ['enabled' => false, 'reason' => null];
        }
        if ($serving !== null) {
            return ['enabled' => false, 'reason' => trans('queue.another_in_service', ['number' => $serving->queue_number])];
        }
        if ($rows->where('status', AppointmentStatus::Waiting)->isEmpty()) {
            return ['enabled' => false, 'reason' => trans('queue.no_waiting')];
        }

        return ['enabled' => true, 'reason' => null];
    }
}
