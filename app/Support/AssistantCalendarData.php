<?php

namespace App\Support;

use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Http\Requests\Staff\AssistantCalendarRequest;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\ScheduleException;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;

/**
 * @phpstan-type Day array{date: string, start: CarbonImmutable, end: CarbonImmutable}
 * @phpstan-type SessionEntry array{session: AppointmentSession, start_minute: int, end_minute: int, continues_before: bool, continues_after: bool, appointments: Collection<int, Appointment>, pending_appointments: Collection<int, Appointment>}
 * @phpstan-type ExceptionEntry array{branch_name: string, reason: string|null, start_minute: int, end_minute: int}
 * @phpstan-type Column array{key: string, date: string, doctor: Doctor, patient_count: int, sessions: list<SessionEntry>, exceptions: list<ExceptionEntry>}
 *
 * Penyusun data kalender dashboard asisten (D-306..D-311, v2 D-313..D-317, domains/08-assistant-calendar/backend.md §5). Baca-saja dan jumlah query
 * tetap (praktik+dokter+cabang, sesi, pendaftaran+pending+pasien dengan penanda pengganti tertunda, pengecualian, pengingat BOOK-17, kartu "perlu ditangani" satu query bila pengguna memegang schedules.manage); tidak
 * membaca `visits` atau data klinis.
 * Hanya menyusun model dan angka; bentuk JSON milik `AssistantCalendarResource`.
 */
class AssistantCalendarData
{
    private const DEFAULT_AXIS = [8, 17];

    public function __construct(
        private readonly StaffDashboardData $dashboardData,
        private readonly NeedsAttentionSessions $needsAttention,
        private readonly RemainingPatientsAfterPassed $remainingPatients,
    ) {}

    /**
     * @return array{
     *     reminder_count: int,
     *     needs_attention: array{sessions: array{rows: list<AppointmentSession>, total: int}|null, appointments: array{rows: list<Appointment>, total: int, canReschedule: bool}|null},
     *     filters: array{date: string, view: string, doctor_id: int|null},
     *     practices: Collection<int, DoctorBranch>,
     *     timezone: string, today: string, axis: array{start_hour: int, end_hour: int}, appointment_count: int,
     *     columns: list<Column>
     * }
     */
    public function build(User $user, AssistantCalendarRequest $request): array
    {
        $practices = DoctorBranch::query()->operableBy($user, 'appointments.manage')->with(['doctor', 'branch'])
            ->orderBy('doctor_id')->orderBy('branch_id')->get();
        // Zona sumbu = zona cabang pertama (urut branch_id) dalam scope; tanpa praktik, zona klinik.
        $timezone = $practices->sortBy('branch_id')->first()?->branch->timezone ?? config('clinic.timezone');
        $today = ClinicClock::toBranchTimezone(now('UTC'), $timezone)->toDateString();
        $date = $request->calendarDate() ?? $today;
        $view = $request->calendarView();
        $doctors = $practices->pluck('doctor')->unique('id')->values();
        $doctorId = $request->calendarDoctorId() ?? ($view === 'week' ? $doctors->first()?->id : null);
        $shown = $doctorId === null ? $doctors : $doctors->where('id', $doctorId)->values();

        $days = $this->days($date, $view, $timezone);
        $sessions = $this->sessions($user, $shown, $practices, $days);
        $boxes = $this->appointments($sessions);
        $appointments = $boxes->map(fn (Collection $rows): Collection => $rows->where('status', '!=', AppointmentStatus::PendingApproval)->values());
        // D-317: pending menyusul menurut waktu daftar, lalu id (D-315).
        $pending = $boxes->map(fn (Collection $rows): Collection => $rows->where('status', AppointmentStatus::PendingApproval)
            ->sortBy([fn (Appointment $a, Appointment $b): int => $a->created_at <=> $b->created_at, fn (Appointment $a, Appointment $b): int => $a->id <=> $b->id])->values());
        $exceptions = $this->exceptions($shown, $practices, $days);

        $columns = [];
        foreach ($view === 'week' ? $days : [$days[0]] as $day) {
            foreach ($view === 'week' ? $shown->take(1) : $shown as $doctor) {
                $columns[] = $this->column($view, $day, $doctor, $sessions, $appointments, $pending, $exceptions);
            }
        }

        return [
            'reminder_count' => $this->dashboardData->reminderCount($user),
            'needs_attention' => $this->attentionCards($user),
            'filters' => ['date' => $date, 'view' => $view, 'doctor_id' => $doctorId],
            'practices' => $practices,
            'timezone' => $timezone, 'today' => $today,
            'axis' => $this->axis($columns),
            'appointment_count' => collect($columns)->flatMap(fn (array $column): array => $column['sessions'])
                ->flatMap(fn (array $entry): Collection => $entry['appointments'])->unique('id')->count(),
            'columns' => $columns,
        ];
    }

    /**
     * Kartu "perlu ditangani" di kalender hanya bagi pemegang `schedules.manage` (domains/08-assistant-calendar/spec.md §4.14 butir 4, D-529);
     * di dalamnya jenis pasien tersisa tetap dibatasi hak antrean (`queue.manage`, PK-38, D-698). Tanpa `schedules.manage` kedua jenis
     * `null` dan query jenis kedua tidak dijalankan.
     *
     * @return array{sessions: array{rows: list<AppointmentSession>, total: int}|null, appointments: array{rows: list<Appointment>, total: int, canReschedule: bool}|null}
     */
    private function attentionCards(User $user): array
    {
        $sessions = $this->needsAttention->build($user);

        return ['sessions' => $sessions, 'appointments' => $sessions === null ? null : $this->remainingPatients->build($user)];
    }

    /**
     * Hari kolom: awal-hari lokal zona sumbu (`day`: satu hari; `week`: Senin–Minggu pekan yang memuat tanggal).
     *
     * @return non-empty-list<Day>
     */
    private function days(string $date, string $view, string $timezone): array
    {
        $first = CarbonImmutable::parse($date, $timezone)->startOfDay();
        $first = $view === 'week' ? $first->startOfWeek(CarbonInterface::MONDAY) : $first;

        return array_map(function (int $offset) use ($first): array {
            $local = $first->addDays($offset);

            return ['date' => $local->toDateString(), 'start' => ClinicClock::toUtc($local), 'end' => ClinicClock::toUtc($local->addDay())];
        }, range(0, $view === 'week' ? 6 : 0));
    }

    /**
     * Sesi tidak dibatalkan milik dokter yang tampil, dalam scope praktik, yang beririsan dengan rentang hari kolom.
     *
     * @param  SupportCollection<int, Doctor>  $shown
     * @param  Collection<int, DoctorBranch>  $practices
     * @param  non-empty-list<Day>  $days
     * @return Collection<int, AppointmentSession>
     */
    private function sessions(User $user, SupportCollection $shown, Collection $practices, array $days): Collection
    {
        if ($shown->isEmpty()) {
            return new Collection;
        }

        return AppointmentSession::query()->where('state', '!=', SessionState::Cancelled)
            ->whereIn('doctor_id', $shown->pluck('id')->all())
            ->where('starts_at', '<', $days[array_key_last($days)]['end'])->where('ends_at', '>', $days[0]['start'])
            ->whereExists(DoctorBranch::query()->operableBy($user, 'appointments.manage')->selectRaw('1')
                ->whereColumn('doctor_branches.doctor_id', 'appointment_sessions.doctor_id')
                ->whereColumn('doctor_branches.branch_id', 'appointment_sessions.branch_id'))
            ->withCount(['appointments as filled_capacity' => $this->filterConsumingCapacity(...)])
            ->orderBy('starts_at')->orderBy('id')->get()
            // Dokter dan cabang sudah ada di `$practices` (sesi hanya dari pasangan itu): tanpa eager load tambahan.
            ->each(function (AppointmentSession $session) use ($practices): void {
                $practice = $practices->first(fn (DoctorBranch $pair): bool => $pair->doctor_id === $session->doctor_id && $pair->branch_id === $session->branch_id);
                $session->setRelation('doctor', $practice->doctor)->setRelation('branch', $practice->branch);
            });
    }

    /**
     * Satu query untuk kotak berantrean dan pending (D-315): urut `sort_order` lalu `id`, sama layar Antrean (D-317 (i)).
     * `has_pending_replacement` = punya pengganti `pending_approval` (`Appointment::pendingReplacement`; tidak bisa dipindah, `RescheduleAppointment`;
     * D-316 (3)), dihitung di SQL yang sama (keputusan orchestrator: tanpa query tambahan agar batas halaman ≤ 14 tetap).
     *
     * @param  Collection<int, AppointmentSession>  $sessions
     * @return SupportCollection<int, Collection<int, Appointment>> pendaftaran baris antrean + pending_approval per id sesi
     */
    private function appointments(Collection $sessions): SupportCollection
    {
        if ($sessions->isEmpty()) {
            return collect();
        }

        return Appointment::query()->with('patient:id,name,medical_record_number')
            ->whereIn('appointment_session_id', $sessions->modelKeys())
            ->whereIn('status', [...StaffQueueData::ROW_STATUSES, AppointmentStatus::PendingApproval])
            ->withExists('pendingReplacement as has_pending_replacement')
            ->orderBy('sort_order')->orderBy('id')->get()->groupBy('appointment_session_id');
    }

    /**
     * Pengecualian (Cuti) pasangan dokter–cabang dalam scope; tanggalnya tanggal lokal cabang (R0 W3).
     *
     * @param  SupportCollection<int, Doctor>  $shown
     * @param  Collection<int, DoctorBranch>  $practices
     * @param  non-empty-list<Day>  $days
     * @return Collection<int, ScheduleException>
     */
    private function exceptions(SupportCollection $shown, Collection $practices, array $days): Collection
    {
        if ($shown->isEmpty()) {
            return new Collection;
        }
        $pairs = $practices->mapWithKeys(fn (DoctorBranch $practice): array => [$practice->doctor_id.'-'.$practice->branch_id => $practice]);
        $first = CarbonImmutable::parse($days[0]['date'])->subDay()->toDateString();
        $last = CarbonImmutable::parse($days[array_key_last($days)]['date'])->addDay()->toDateString();

        return ScheduleException::query()->whereIn('doctor_id', $shown->pluck('id')->all())->whereIn('branch_id', $practices->pluck('branch_id')->unique()->all())
            ->whereBetween('date', [$first, $last])->orderBy('date')->orderBy('branch_id')->get()
            ->filter(fn (ScheduleException $exception): bool => $pairs->has($exception->doctor_id.'-'.$exception->branch_id))
            ->each(fn (ScheduleException $exception) => $exception->setRelation('branch', $pairs[$exception->doctor_id.'-'.$exception->branch_id]->branch))
            ->values();
    }

    /**
     * @param  Day  $day
     * @param  Collection<int, AppointmentSession>  $sessions
     * @param  SupportCollection<int, Collection<int, Appointment>>  $appointments
     * @param  SupportCollection<int, Collection<int, Appointment>>  $pending
     * @param  Collection<int, ScheduleException>  $exceptions
     * @return Column
     */
    private function column(string $view, array $day, Doctor $doctor, Collection $sessions, SupportCollection $appointments, SupportCollection $pending, Collection $exceptions): array
    {
        $entries = array_values($sessions->filter(fn (AppointmentSession $session): bool => $session->doctor_id === $doctor->id
            && $session->starts_at < $day['end'] && $session->ends_at > $day['start'])
            ->map(fn (AppointmentSession $session): array => [
                'session' => $session,
                'start_minute' => max(0, intdiv($session->starts_at->getTimestamp() - $day['start']->getTimestamp(), 60)),
                'end_minute' => min(1440, (int) ceil(($session->ends_at->getTimestamp() - $day['start']->getTimestamp()) / 60)),
                'continues_before' => $session->starts_at < $day['start'],
                'continues_after' => $session->ends_at > $day['end'],
                'appointments' => $appointments->get($session->id, new Collection),
                'pending_appointments' => $pending->get($session->id, new Collection),
            ])->all());

        return [
            'key' => $view === 'week' ? 'day-'.$day['date'] : 'doctor-'.$doctor->id,
            'date' => $day['date'], 'doctor' => $doctor,
            'patient_count' => array_sum(array_map(fn (array $entry): int => $entry['appointments']->count(), $entries)),
            'sessions' => $entries,
            'exceptions' => $this->columnExceptions($exceptions, $doctor, $day),
        ];
    }

    /**
     * Irisan hari lokal cabang pengecualian dengan hari kolom (di zona sumbu), dalam menit sejak awal hari kolom.
     *
     * @param  Collection<int, ScheduleException>  $exceptions
     * @param  Day  $day
     * @return list<ExceptionEntry>
     */
    private function columnExceptions(Collection $exceptions, Doctor $doctor, array $day): array
    {
        $result = [];
        foreach ($exceptions->where('doctor_id', $doctor->id) as $exception) {
            $localDay = CarbonImmutable::parse($exception->date->toDateString(), $exception->branch->timezone)->startOfDay();
            $start = max(ClinicClock::toUtc($localDay)->getTimestamp(), $day['start']->getTimestamp());
            $end = min(ClinicClock::toUtc($localDay->addDay())->getTimestamp(), $day['end']->getTimestamp());
            if ($start >= $end) {
                continue;
            }
            $result[] = [
                'branch_name' => $exception->branch->name, 'reason' => $exception->reason,
                'start_minute' => intdiv($start - $day['start']->getTimestamp(), 60), 'end_minute' => (int) ceil(($end - $day['start']->getTimestamp()) / 60),
            ];
        }

        return $result;
    }

    /**
     * Jam penuh: floor awal sesi paling awal dan ceil akhir sesi paling akhir pada semua kolom; bawaan 8–17 bila tanpa sesi.
     *
     * @param  list<Column>  $columns
     * @return array{start_hour: int, end_hour: int}
     */
    private function axis(array $columns): array
    {
        $entries = collect($columns)->flatMap(fn (array $column): array => $column['sessions']);
        if ($entries->isEmpty()) {
            return ['start_hour' => self::DEFAULT_AXIS[0], 'end_hour' => self::DEFAULT_AXIS[1]];
        }
        $start = intdiv($entries->min('start_minute'), 60);

        return ['start_hour' => $start, 'end_hour' => max($start + 1, (int) ceil($entries->max('end_minute') / 60))];
    }

    /** @param Builder<Appointment> $query */
    private function filterConsumingCapacity(Builder $query): void
    {
        $query->consumingCapacity();
    }
}
