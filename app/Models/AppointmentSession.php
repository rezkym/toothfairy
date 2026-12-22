<?php

namespace App\Models;

use App\Enums\AppointmentStatus;
use App\Enums\BranchTimezone;
use App\Enums\SessionAttentionReason;
use App\Enums\SessionDelayReason;
use App\Enums\SessionState;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Database\Factories\AppointmentSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Relation;

#[Fillable(['doctor_id', 'branch_id', 'practice_schedule_id', 'starts_at', 'ends_at', 'issued_starts_at', 'issued_ends_at', 'capacity', 'state', 'current_appointment_id', 'queue_version'])]
class AppointmentSession extends Model
{
    /** @use HasFactory<AppointmentSessionFactory> */
    use HasFactory;

    /**
     * Pendaftaran yang belum dilayani: selama sesi punya salah satunya, jadwal mundur dapat dipasang dan tetap aktif
     * (domains/03-schedule-sessions/spec.md §Jadwal mundur).
     */
    public const array UNSERVED_STATUSES = [AppointmentStatus::Registered, AppointmentStatus::Late, AppointmentStatus::Waiting, AppointmentStatus::InService];

    /** Penerima pemberitahuan jadwal mundur (09-notifications/spec §4.11 butir 4, D-932). */
    public const array DELAY_NOTICE_STATUSES = [AppointmentStatus::Registered, AppointmentStatus::Late, AppointmentStatus::Waiting];

    /** Kolom penanda jadwal mundur aktif (D-705); diisi dan dikosongkan bersama, di luar `#[Fillable]`. */
    public const array DELAY_COLUMNS = ['delay_minutes', 'delay_reason', 'delay_note', 'delay_set_by_user_id', 'delay_set_at'];

    /**
     * @return array{starts_at: 'datetime', ends_at: 'datetime', issued_starts_at: 'datetime', issued_ends_at: 'datetime', actual_started_at: 'datetime',
     *     state: SessionState::class, attention_reason: SessionAttentionReason::class, delay_minutes: 'integer', delay_reason: SessionDelayReason::class, delay_set_at: 'datetime'}
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'issued_starts_at' => 'datetime',
            'issued_ends_at' => 'datetime',
            'actual_started_at' => 'datetime',
            'state' => SessionState::class,
            'attention_reason' => SessionAttentionReason::class,
            'delay_minutes' => 'integer',
            'delay_reason' => SessionDelayReason::class,
            'delay_set_at' => 'datetime',
        ];
    }

    /**
     * Satu-satunya penentu jadwal mundur aktif, dipakai semua pembaca (D-705, D-707): menit terisi, sesi tidak Dibatalkan, masih ada pendaftaran
     * belum dilayani, `$now` di dalam hari sesi, dan dipasang tidak sebelum awal hari sesi sekarang (sesi yang digeser ke hari lain tidak
     * membawa tanda). Pemeriksaan tanpa query lebih dulu; zona cabang hanya dibaca bila tanda masih mungkin aktif.
     */
    public function activeDelayMinutes(CarbonInterface $now, bool $hasUnservedAppointments): ?int
    {
        if ($this->delay_minutes === null || $this->state === SessionState::Cancelled || ! $hasUnservedAppointments) {
            return null;
        }

        $isCurrent = $this->isOnSessionDay($now) && $this->delay_set_at !== null && $this->delay_set_at->greaterThanOrEqualTo($this->sessionDayStartsAt());

        return $isCurrent ? $this->delay_minutes : null;
    }

    /**
     * `activeDelayMinutes` bagi pembaca satu sesi tanpa baris pendaftaran yang sudah dimuat: hitungan belum dilayani diambil dari
     * `unserved_count` bila sudah dihitung bersama query pemanggil, selain itu satu query, dan hanya bila menit terisi.
     */
    public function currentDelayMinutes(CarbonInterface $now): ?int
    {
        if ($this->delay_minutes === null) {
            return null;
        }

        $unservedCount = $this->getAttribute('unserved_count');
        $hasUnserved = $unservedCount !== null
            ? (int) $unservedCount > 0
            : $this->appointments()->whereIn('status', self::UNSERVED_STATUSES)->exists();

        return $this->activeDelayMinutes($now, $hasUnserved);
    }

    /**
     * Hitungan pendaftaran belum dilayani sebagai `unserved_count`, untuk `withCount`/`loadCount` pada query yang sudah ada.
     *
     * @return array<string, Closure(Builder<Appointment>|Relation<*, *, *>): void>
     */
    public static function unservedCount(): array
    {
        return ['appointments as unserved_count' => function (Builder|Relation $query): void {
            $query->whereIn('status', self::UNSERVED_STATUSES);
        }];
    }

    /**
     * Satu-satunya penentu tanda "Melewati jam praktik" (D-523, D-781; domains/05-queue/spec.md §Lewat jam praktik), dipakai antrean, pita kalender, dan panel
     * detail: angka pasien yang masih tersisa mulai tepat `ends_at` sampai hari sesi berakhir, selain itu null. Sesi Ditutup ikut, sesi Dibatalkan tidak.
     * Pemeriksaan waktu dan status lebih dulu tanpa query; `$countRemaining` (pasien Terdaftar, Terlambat, atau Menunggu) hanya dijalankan di dalam jendela.
     *
     * @param  Closure(): int  $countRemaining
     */
    public function pastHoursUnservedCount(CarbonInterface $now, Closure $countRemaining): ?int
    {
        if ($this->state === SessionState::Cancelled || $now->lessThan($this->ends_at) || ! $this->isOnSessionDay($now)) {
            return null;
        }

        return $countRemaining() ?: null;
    }

    /**
     * Satu-satunya bentuk sesi pada `before` dan `after` catatan aktivitas (domains/10-reports-audit/spec-audit-aksi.md §4.3).
     *
     * @return array<string, mixed>
     */
    public function auditValues(): array
    {
        return [
            'doctor_id' => $this->doctor_id, 'branch_id' => $this->branch_id, 'practice_schedule_id' => $this->practice_schedule_id,
            'starts_at' => $this->starts_at->toISOString(), 'ends_at' => $this->ends_at->toISOString(),
            'capacity' => (int) $this->capacity, 'state' => $this->state->value,
        ];
    }

    public function bookingHorizonEndsAt(): CarbonImmutable
    {
        $this->loadMissing('branch');

        // D-116/126: seluruh tanggal terakhir lokal cabang tetap dapat dipesan.
        return ClinicClock::toUtc(ClinicClock::toBranchTimezone(now('UTC'), $this->branch->timezone)
            ->startOfDay()->addMonthsNoOverflow((int) config('clinic.booking_horizon_months'))->addDay());
    }

    /**
     * D-230/232: pendaftaran baru hanya ke praktik aktif; sama dengan aturan sembunyi jadwal publik
     * (dokter aktif, pasangan dokter–cabang aktif, cabang aktif). Dibaca ulang tiap panggilan tanpa cache.
     */
    public function hasActivePractice(): bool
    {
        return DoctorBranch::query()->where('doctor_id', $this->doctor_id)->where('branch_id', $this->branch_id)
            ->where('is_active', true)
            ->whereHas('doctor', fn (Builder $doctor) => $doctor->where('is_active', true))
            ->whereHas('branch', fn (Builder $branch) => $branch->where('is_active', true))
            ->exists();
    }

    /** Syarat menyetujui pendaftaran ke sesi ini: sesi Dibuka dan belum lewat `ends_at` (`ApproveAppointment`, flag `can_approve`/`approve` kalender). */
    public function isOpenForApproval(): bool
    {
        return $this->state === SessionState::Open && ! ClinicClock::isSessionFinished($this->ends_at);
    }

    /**
     * D-635 (domains/05-queue/spec.md §Hari sesi dan sesi Dibatalkan): awal hari sesi = awal hari lokal cabang pada tanggal mulai sesi (UTC).
     * Satu-satunya tempat jendela hari sesi dihitung, bersama `sessionDayEndsAt`.
     */
    public function sessionDayStartsAt(): CarbonImmutable
    {
        return ClinicClock::toUtc($this->startOfStartDayInBranch());
    }

    /** D-635: akhir hari sesi (UTC) = yang lebih akhir antara tengah malam lokal berikutnya dan `ends_at`, sehingga sesi lintas tengah malam berlangsung sampai `ends_at`. */
    public function sessionDayEndsAt(): CarbonImmutable
    {
        $nextMidnight = ClinicClock::toUtc($this->startOfStartDayInBranch()->addDay());
        $endsAt = ClinicClock::toUtc($this->ends_at);

        return $endsAt->greaterThan($nextMidnight) ? $endsAt : $nextMidnight;
    }

    /** D-635: `$now` berada dalam [awal hari sesi, akhir hari sesi). */
    public function isOnSessionDay(CarbonInterface $now): bool
    {
        return $now->greaterThanOrEqualTo($this->sessionDayStartsAt()) && $now->lessThan($this->sessionDayEndsAt());
    }

    /** D-635: sesi lewat = `ends_at` dan hari sesi sudah berakhir. */
    public function hasPassed(CarbonInterface $now): bool
    {
        return $now->greaterThanOrEqualTo($this->sessionDayEndsAt());
    }

    /**
     * D-635 sebagai query: kebalikan `hasPassed`. Sesi belum lewat bila `ends_at` masih di depan, atau hari mulainya (zona cabang)
     * belum berganti; dua syarat itu digabung dalam satu closure agar tidak melonggarkan `where` lain pada query yang sama.
     *
     * @param  Builder<AppointmentSession>  $query
     */
    public function scopeNotPassed(Builder $query): void
    {
        $now = now('UTC')->toImmutable();

        $query->where(function (Builder $notPassed) use ($now): void {
            $notPassed->where('ends_at', '>', $now)->orWhere(fn (Builder $startedToday) => $startedToday->startingFromToday());
        });
    }

    /**
     * D-635 sebagai query: sama dengan `hasPassed`, kebalikan tepat `scopeNotPassed`. `ends_at` sudah terlewati dan hari mulainya
     * (zona cabang) sudah berganti.
     *
     * @param  Builder<AppointmentSession>  $query
     */
    public function scopePassed(Builder $query): void
    {
        $now = now('UTC')->toImmutable();

        $query->where('ends_at', '<=', $now)->whereNot(fn (Builder $startedToday) => $startedToday->startingFromToday());
    }

    private function startOfStartDayInBranch(): CarbonImmutable
    {
        $this->loadMissing('branch');

        return ClinicClock::toBranchTimezone($this->starts_at, $this->branch->timezone)->startOfDay();
    }

    public function nextQueueNumber(): int
    {
        // Pemanggil telah mengunci sesi; nomor yang dibatalkan tidak dipakai ulang.
        return (int) $this->appointments()->max('queue_number') + 1;
    }

    /**
     * @param  Builder<AppointmentSession>  $query
     * @param  Collection<int, Doctor>  $doctors
     * @param  array{min_date: string, max_date: string, branch_timezone: string}  $window
     */
    public function scopeForBookingWindow(Builder $query, Branch $branch, Collection $doctors, array $window): void
    {
        $firstDay = CarbonImmutable::parse($window['min_date'], $window['branch_timezone']);
        $afterLastDay = CarbonImmutable::parse($window['max_date'], $window['branch_timezone'])->addDay();

        $query->select(['id', 'doctor_id', 'branch_id', 'starts_at', 'ends_at', 'capacity', 'state', 'queue_version', 'delay_minutes', 'delay_set_at'])
            ->where('branch_id', $branch->id)->whereIn('doctor_id', $doctors->modelKeys())
            ->where('starts_at', '>=', ClinicClock::toUtc($firstDay))->where('starts_at', '<', ClinicClock::toUtc($afterLastDay))
            ->withCount(['appointments as filled_capacity' => $this->filterConsumingCapacity(...), ...self::unservedCount()])
            ->orderBy('starts_at')->orderBy('id');
    }

    /**
     * D-341 (Q10): sesi yang mulai hari ini atau sesudahnya, "hari ini" menurut zona cabang sesi itu (bukan zona klinik atau UTC).
     * Sesi hari ini yang jamnya sudah lewat tetap ikut sampai hari berganti di zona cabangnya.
     *
     * @param  Builder<AppointmentSession>  $query
     */
    public function scopeStartingFromToday(Builder $query): void
    {
        $this->whereStartsInBranchToday($query, untilDays: null);
    }

    /**
     * D-384: pasangan `scopeStartingFromToday` dengan batas atas: sesi yang mulai hari ini saja ("hari ini" menurut zona cabang sesi
     * itu), yaitu sebelum awal hari berikutnya.
     *
     * @param  Builder<AppointmentSession>  $query
     */
    public function scopeStartingToday(Builder $query): void
    {
        $this->whereStartsInBranchToday($query, untilDays: 1);
    }

    /**
     * D-384: satu-satunya tempat aturan "awal hari ini per zona cabang sesi" (tiap zona cabang punya awal hari sendiri; zona dari
     * `BranchTimezone` [D-497], bukan dari tabel cabang, agar tidak ada query zona di tiap pemanggilan). `$untilDays`
     * null = tanpa batas atas; angka = sebelum awal hari ke-`$untilDays` sesudah hari ini.
     *
     * @param  Builder<AppointmentSession>  $query
     */
    private function whereStartsInBranchToday(Builder $query, ?int $untilDays): void
    {
        $now = now('UTC')->toImmutable();

        $query->where(function (Builder $sessions) use ($now, $untilDays): void {
            foreach (BranchTimezone::values() as $timezone) {
                $startOfToday = ClinicClock::toBranchTimezone($now, $timezone)->startOfDay();
                $sessions->orWhere(function (Builder $local) use ($timezone, $startOfToday, $untilDays): void {
                    $local->whereHas('branch', fn (Builder $branch) => $branch->where('timezone', $timezone))
                        ->where('starts_at', '>=', ClinicClock::toUtc($startOfToday));
                    if ($untilDays !== null) {
                        $local->where('starts_at', '<', ClinicClock::toUtc($startOfToday->addDays($untilDays)));
                    }
                });
            }
        });
    }

    /** @param Builder<Appointment> $query */
    private function filterConsumingCapacity(Builder $query): void
    {
        $query->consumingCapacity();
    }

    /** @return BelongsTo<Doctor, $this> */
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<PracticeSchedule, $this> */
    public function practiceSchedule(): BelongsTo
    {
        return $this->belongsTo(PracticeSchedule::class);
    }

    /** @return HasMany<Appointment, $this> */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function delaySetBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delay_set_by_user_id');
    }

    /** @return HasMany<SessionDelayHistory, $this> */
    public function delayHistories(): HasMany
    {
        return $this->hasMany(SessionDelayHistory::class);
    }

    /** @return BelongsTo<Appointment, $this> */
    public function currentAppointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'current_appointment_id');
    }
}
