<?php

namespace App\Actions\Reports;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\SessionDelayHistory;
use App\Models\User;
use App\Models\Visit;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * D-208: laporan baca-saja, tanggal sesi dalam rentang tetap zona klinik; bukan rentang sesi berjalan dashboard.
 * D-527, D-763, D-764: `practice_time` = rata-rata lama pemeriksaan selesai dan jumlah pemeriksaan yang dimulai setelah jam selesai sesi.
 * D-527, D-769, D-770: `session_delays` = jumlah sesi dalam rentang yang pernah ditandai jadwal mundur dan rata-rata angka terbesar tiap sesi.
 * D-1031: `top_treatments` = kunjungan per nama terbaru tindakan bank dari pilihan yang masih berlaku; `free_text_treatment_visits` =
 * kunjungan tanpa pilihan berlaku yang tulisan tindakannya tidak kosong. Isi tulisan itu tidak pernah keluar dari Action ini.
 *
 * @phpstan-type ReportFilters array{date_from: string, date_to: string, period: 'day'|'week'|'month', branch_id: int|null, doctor_id: int|null, status: string|null, source: string|null}
 * @phpstan-type ReportCounts array{registered: int, completed: int, cancelled: int, ever_late: int, no_show: int, new_patients: int, returning_patients: int}
 * @phpstan-type ReportPracticeTime array{average_exam_minutes: int|null, after_hours_exams: int}
 * @phpstan-type ReportSessionDelays array{marked_sessions: int, average_minutes: int|null}
 * @phpstan-type ReportResult array{filters: ReportFilters, timezone: string, counts: ReportCounts, practice_time: ReportPracticeTime, session_delays: ReportSessionDelays, status_counts: array<string, array{label: string, count: int}>, visits_by_doctor: list<array{doctor_id: int, doctor_name: string, visit_count: int}>, visits_by_branch: list<array{branch_id: int, branch_name: string, visit_count: int}>, top_treatments: list<array{treatment: string, visit_count: int}>, free_text_treatment_visits: int, can_view_treatments: bool}
 */
class BuildOperationalReport
{
    private const TOP_TREATMENTS_LIMIT = 10;

    private const SECONDS_PER_MINUTE = 60;

    /**
     * @param  ReportFilters  $filters  Nilai tervalidasi dari pemanggil; period tidak mengubah rentang eksplisit.
     * @return ReportResult
     */
    public function handle(array $filters, User $actor): array
    {
        Gate::forUser($actor)->authorize('reports.view');
        $timezone = config()->string('clinic.timezone');
        $from = ClinicClock::toUtc(CarbonImmutable::parse($filters['date_from'], $timezone)->startOfDay());
        $until = ClinicClock::toUtc(CarbonImmutable::parse($filters['date_to'], $timezone)->startOfDay()->addDay());
        $appointments = $this->filteredAppointments($filters, $actor, $from, $until);
        $visits = $this->completedVisits($appointments);
        $canViewTreatments = $actor->mayViewClinicalRecords();

        return [
            'filters' => $filters,
            'timezone' => $timezone,
            'counts' => [...$this->appointmentCounts($appointments), ...$this->patientCounts($visits, $from)],
            'practice_time' => $this->practiceTime($appointments),
            'session_delays' => $this->sessionDelays($appointments),
            'status_counts' => $this->statusCounts($appointments),
            'visits_by_doctor' => $this->visitsByDoctor($visits),
            'visits_by_branch' => $this->visitsByBranch($visits),
            'top_treatments' => $canViewTreatments ? $this->topTreatments($visits, $actor) : [],
            'free_text_treatment_visits' => $canViewTreatments ? $this->freeTextTreatmentVisits($visits, $actor) : 0,
            'can_view_treatments' => $canViewTreatments,
        ];
    }

    /**
     * @param  ReportFilters  $filters
     * @return Builder<Appointment>
     */
    private function filteredAppointments(array $filters, User $actor, CarbonImmutable $from, CarbonImmutable $until): Builder
    {
        return Appointment::query()->operableBy($actor, 'reports.view')
            ->join('appointment_sessions', 'appointment_sessions.id', '=', 'appointments.appointment_session_id')
            ->where('appointment_sessions.starts_at', '>=', $from)->where('appointment_sessions.starts_at', '<', $until)
            ->when($filters['branch_id'] !== null, fn (Builder $query) => $query->where('appointment_sessions.branch_id', $filters['branch_id']))
            ->when($filters['doctor_id'] !== null, fn (Builder $query) => $query->where('appointment_sessions.doctor_id', $filters['doctor_id']))
            ->when($filters['status'] !== null, fn (Builder $query) => $query->where('appointments.status', $filters['status']))
            ->when($filters['source'] !== null, fn (Builder $query) => $query->where('appointments.source', $filters['source']));
    }

    /**
     * @param  Builder<Appointment>  $appointments
     * @return array{registered: int, completed: int, cancelled: int, ever_late: int, no_show: int}
     */
    private function appointmentCounts(Builder $appointments): array
    {
        // Definisi enam status disetujui sama dengan StaffDashboardData (D-161).
        $approvedStatuses = AppointmentStatus::approvedValues();
        $placeholders = implode(', ', array_fill(0, count($approvedStatuses), '?'));
        $counts = (clone $appointments)->toBase()
            ->selectRaw('COALESCE(SUM(CASE WHEN appointments.status IN ('.$placeholders.') THEN 1 ELSE 0 END), 0) AS registered', $approvedStatuses)
            ->selectRaw('COUNT(CASE WHEN appointments.status = ? THEN 1 END) AS completed', [AppointmentStatus::Completed->value])
            ->selectRaw('COUNT(CASE WHEN appointments.status = ? THEN 1 END) AS cancelled', [AppointmentStatus::Cancelled->value])
            ->selectRaw('COUNT(DISTINCT CASE WHEN EXISTS (SELECT 1 FROM appointment_events WHERE appointment_events.appointment_id = appointments.id AND appointment_events.to_status = ?) THEN appointments.id END) AS ever_late', [AppointmentStatus::Late->value])
            ->selectRaw('COUNT(CASE WHEN appointments.status = ? THEN 1 END) AS no_show', [AppointmentStatus::NoShow->value])->sole();

        return ['registered' => (int) $counts->registered, 'completed' => (int) $counts->completed,
            'cancelled' => (int) $counts->cancelled, 'ever_late' => (int) $counts->ever_late, 'no_show' => (int) $counts->no_show];
    }

    /**
     * Satu agregat atas pemeriksaan (kunjungan) milik pendaftaran terfilter [D-763, D-764]: rata-rata hanya dari kunjungan selesai
     * (status Selesai dan `finished_at` terisi), dibulatkan ke menit bulat setengah ke atas; pemeriksaan setelah jam praktik dihitung
     * per kunjungan dari status apa pun, termasuk yang masih berjalan, bila `started_at` lebih besar dari `ends_at` sesi (sama persis tidak dihitung).
     *
     * @param  Builder<Appointment>  $appointments
     * @return ReportPracticeTime
     */
    private function practiceTime(Builder $appointments): array
    {
        $practice = (clone $appointments)->toBase()->join('visits', 'visits.appointment_id', '=', 'appointments.id')
            ->selectRaw('AVG(CASE WHEN appointments.status = ? AND visits.finished_at IS NOT NULL THEN TIMESTAMPDIFF(SECOND, visits.started_at, visits.finished_at) END) AS average_exam_seconds', [AppointmentStatus::Completed->value])
            ->selectRaw('COUNT(CASE WHEN visits.started_at > appointment_sessions.ends_at THEN 1 END) AS after_hours_exams')->sole();

        return [
            'average_exam_minutes' => $this->roundHalfUp($practice->average_exam_seconds, self::SECONDS_PER_MINUTE),
            'after_hours_exams' => (int) $practice->after_hours_exams,
        ];
    }

    /**
     * Satu agregat atas riwayat jadwal mundur [D-527, D-769, D-770]: sesi dihitung sekali (`appointment_session_id` berbeda) bila pernah
     * ditandai, juga bila tandanya kemudian diubah, dihapus, atau sesinya dibatalkan. Nilai tiap sesi = angka terbesar yang pernah dipasang
     * (baris hapus tidak punya angka). Sesi dibatasi pada sesi milik pendaftaran terfilter, jadi rentang, filter, dan lingkup petugas sama
     * dengan angka lain; alasan, catatan, dan pelaku tanda tidak dibaca.
     *
     * @param  Builder<Appointment>  $appointments
     * @return ReportSessionDelays
     */
    private function sessionDelays(Builder $appointments): array
    {
        $largestPerSession = SessionDelayHistory::query()->select('appointment_session_id')->selectRaw('MAX(new_minutes) AS largest_minutes')
            ->whereNotNull('new_minutes')
            ->whereIn('appointment_session_id', (clone $appointments)->select('appointments.appointment_session_id'))
            ->groupBy('appointment_session_id');
        $delays = DB::query()->fromSub($largestPerSession, 'session_delay_peaks')
            ->selectRaw('COUNT(*) AS marked_sessions')->selectRaw('AVG(largest_minutes) AS average_minutes')->sole();

        return ['marked_sessions' => (int) $delays->marked_sessions, 'average_minutes' => $this->roundHalfUp($delays->average_minutes)];
    }

    /** Pembulatan bilangan bulat setengah ke atas yang dipakai semua rata-rata laporan; `null` tetap `null` (tanpa data). */
    private function roundHalfUp(mixed $average, int $divisor = 1): ?int
    {
        return $average === null ? null : (int) round((float) $average / $divisor, 0, PHP_ROUND_HALF_UP);
    }

    /**
     * @param  Builder<Appointment>  $appointments
     * @return array<string, array{label: string, count: int}>
     */
    private function statusCounts(Builder $appointments): array
    {
        $counts = (clone $appointments)->toBase()->select('appointments.status')->selectRaw('COUNT(*) AS status_count')
            ->groupBy('appointments.status')->get()->keyBy('status');
        $statuses = [];
        foreach (AppointmentStatus::cases() as $status) {
            // Hanya membentuk sembilan slot output; jumlah transaksi sudah dihitung SQL.
            $statuses[$status->value] = ['label' => $status->label(), 'count' => (int) ($counts->get($status->value)->status_count ?? 0)];
        }

        return $statuses;
    }

    /**
     * @param  Builder<Appointment>  $appointments
     * @return Builder<Visit>
     */
    private function completedVisits(Builder $appointments): Builder
    {
        return Visit::query()->whereIn('visits.appointment_id', (clone $appointments)
            ->where('appointments.status', AppointmentStatus::Completed)->select('appointments.id'));
    }

    /**
     * @param  Builder<Visit>  $visits
     * @return array{new_patients: int, returning_patients: int}
     */
    private function patientCounts(Builder $visits, CarbonImmutable $from): array
    {
        // Keputusan USER D-208: hanya klasifikasi angka memakai histori SELURUH klinik, tanpa scope/filter pemanggil.
        $history = DB::table('visits as history_visits')
            ->join('appointments as history_appointments', 'history_appointments.id', '=', 'history_visits.appointment_id')
            ->join('appointment_sessions as history_sessions', 'history_sessions.id', '=', 'history_appointments.appointment_session_id')
            ->where('history_appointments.status', AppointmentStatus::Completed->value)->select('history_visits.patient_id')
            ->selectRaw('MIN(history_sessions.starts_at) AS first_starts_at')->groupBy('history_visits.patient_id');
        $counts = (clone $visits)->toBase()->joinSub($history, 'history', 'history.patient_id', '=', 'visits.patient_id')
            ->selectRaw('COUNT(DISTINCT CASE WHEN history.first_starts_at >= ? THEN visits.patient_id END) AS new_patients', [$from])
            ->selectRaw('COUNT(DISTINCT CASE WHEN history.first_starts_at < ? THEN visits.patient_id END) AS returning_patients', [$from])->sole();

        return ['new_patients' => (int) $counts->new_patients, 'returning_patients' => (int) $counts->returning_patients];
    }

    /**
     * @param  Builder<Visit>  $visits
     * @return list<array{doctor_id: int, doctor_name: string, visit_count: int}>
     */
    private function visitsByDoctor(Builder $visits): array
    {
        return array_values((clone $visits)->toBase()->join('doctors', 'doctors.id', '=', 'visits.doctor_id')
            ->select('visits.doctor_id', 'doctors.display_name')->selectRaw('COUNT(*) AS visit_count')
            ->groupBy('visits.doctor_id', 'doctors.display_name')->orderByDesc('visit_count')->orderBy('visits.doctor_id')
            ->get()->map(fn (object $row): array => ['doctor_id' => (int) $row->doctor_id, 'doctor_name' => (string) $row->display_name,
                'visit_count' => (int) $row->visit_count])->all());
    }

    /**
     * @param  Builder<Visit>  $visits
     * @return list<array{branch_id: int, branch_name: string, visit_count: int}>
     */
    private function visitsByBranch(Builder $visits): array
    {
        return array_values((clone $visits)->toBase()->join('branches', 'branches.id', '=', 'visits.branch_id')
            ->select('visits.branch_id', 'branches.name')->selectRaw('COUNT(*) AS visit_count')
            ->groupBy('visits.branch_id', 'branches.name')->orderByDesc('visit_count')->orderBy('visits.branch_id')
            ->get()->map(fn (object $row): array => ['branch_id' => (int) $row->branch_id, 'branch_name' => (string) $row->name,
                'visit_count' => (int) $row->visit_count])->all());
    }

    /**
     * Satu query: kunjungan unik dikelompokkan per nama bank (huruf besar-kecil mengikuti collation kolom), lalu nama yang
     * ditampilkan diambil dari tindakan berid terkecil di kelompok itu agar tidak berubah-ubah [D-1031].
     *
     * @param  Builder<Visit>  $visits
     * @return list<array{treatment: string, visit_count: int}>
     */
    private function topTreatments(Builder $visits, User $actor): array
    {
        $choices = $this->clinicalRecords($visits, $actor)
            ->join('medical_record_treatments', fn (JoinClause $join) => $join
                ->on('medical_record_treatments.medical_record_id', '=', 'medical_records.id')
                ->whereNull('medical_record_treatments.superseded_at'))
            ->join('treatments', 'treatments.id', '=', 'medical_record_treatments.treatment_id')
            ->select('visits.id as visit_id', 'treatments.id as treatment_id', 'treatments.name');
        $byName = DB::query()->fromSub($choices, 'choices')
            ->selectRaw('MIN(treatment_id) AS treatment_id, COUNT(DISTINCT visit_id) AS visit_count')->groupBy('name');

        return array_values(DB::query()->fromSub($byName, 'by_name')
            ->join('treatments', 'treatments.id', '=', 'by_name.treatment_id')
            ->select('treatments.name as treatment', 'by_name.visit_count')
            ->orderByDesc('by_name.visit_count')->orderBy('treatments.name')->limit(self::TOP_TREATMENTS_LIMIT)
            ->get()->map(fn (object $row): array => ['treatment' => (string) $row->treatment, 'visit_count' => (int) $row->visit_count])->all());
    }

    /**
     * Kunjungan tanpa pilihan bank yang berlaku dan tulisan tindakannya masih berisi sesudah whitespace tepi dibuang [D-1031].
     *
     * @param  Builder<Visit>  $visits
     */
    private function freeTextTreatmentVisits(Builder $visits, User $actor): int
    {
        return $this->clinicalRecords($visits, $actor)
            ->whereNotExists(fn (QueryBuilder $query) => $query->from('medical_record_treatments')
                ->whereColumn('medical_record_treatments.medical_record_id', 'medical_records.id')
                ->whereNull('medical_record_treatments.superseded_at'))
            ->whereRaw('CHAR_LENGTH(REGEXP_REPLACE(medical_records.treatment, ?, ?)) > 0', ['^[[:space:]]+|[[:space:]]+$', ''])
            ->count();
    }

    /**
     * Rekam medis kunjungan selesai yang boleh dibaca klinis oleh `$actor`; satu kunjungan paling banyak satu rekam medis.
     *
     * @param  Builder<Visit>  $visits
     */
    private function clinicalRecords(Builder $visits, User $actor): QueryBuilder
    {
        return (clone $visits)->clinicallyViewableBy($actor)->toBase()
            ->join('medical_records', 'medical_records.visit_id', '=', 'visits.id');
    }
}
