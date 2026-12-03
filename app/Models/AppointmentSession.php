<?php

namespace App\Models;

use App\Enums\SessionState;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Database\Factories\AppointmentSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['doctor_id', 'branch_id', 'practice_schedule_id', 'starts_at', 'ends_at', 'capacity', 'state', 'current_appointment_id', 'queue_version'])]
class AppointmentSession extends Model
{
    /** @use HasFactory<AppointmentSessionFactory> */
    use HasFactory;

    /** @return array{starts_at: 'datetime', ends_at: 'datetime', state: SessionState::class} */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'state' => SessionState::class,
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

        $query->select(['id', 'doctor_id', 'branch_id', 'starts_at', 'ends_at', 'capacity', 'state', 'queue_version'])
            ->where('branch_id', $branch->id)->whereIn('doctor_id', $doctors->modelKeys())
            ->where('starts_at', '>=', ClinicClock::toUtc($firstDay))->where('starts_at', '<', ClinicClock::toUtc($afterLastDay))
            ->withCount(['appointments as filled_capacity' => $this->filterConsumingCapacity(...)])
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
     * D-384: satu-satunya tempat aturan "awal hari ini per zona cabang sesi" (tiap zona cabang punya awal hari sendiri). `$untilDays`
     * null = tanpa batas atas; angka = sebelum awal hari ke-`$untilDays` sesudah hari ini.
     *
     * @param  Builder<AppointmentSession>  $query
     */
    private function whereStartsInBranchToday(Builder $query, ?int $untilDays): void
    {
        $now = now('UTC')->toImmutable();

        $query->where(function (Builder $sessions) use ($now, $untilDays): void {
            foreach (Branch::query()->distinct()->pluck('timezone') as $timezone) {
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

    /** @return BelongsTo<Appointment, $this> */
    public function currentAppointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'current_appointment_id');
    }
}
