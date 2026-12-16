<?php

namespace App\Models;

use Database\Factories\PracticeScheduleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['doctor_id', 'branch_id', 'day_of_week', 'start_time', 'end_time', 'session_duration_minutes', 'default_capacity', 'is_active'])]
class PracticeSchedule extends Model
{
    /** @use HasFactory<PracticeScheduleFactory> */
    use HasFactory;

    /** @return array{is_active: 'boolean'} */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * Syarat jadwal diterbitkan generator: jadwal, dokter, cabang, dan pasangan praktiknya aktif (domains/03-schedule-sessions/spec.md §4).
     *
     * @param  Builder<PracticeSchedule>  $query
     */
    public function scopeIssuable(Builder $query): void
    {
        $query->where('is_active', true)
            ->whereHas('doctor', fn (Builder $doctor) => $doctor->where('is_active', true))
            ->whereHas('branch', fn (Builder $branch) => $branch->where('is_active', true))
            ->whereExists(DoctorBranch::query()->selectRaw('1')
                ->whereColumn('doctor_branches.doctor_id', 'practice_schedules.doctor_id')
                ->whereColumn('doctor_branches.branch_id', 'practice_schedules.branch_id')
                ->where('is_active', true));
    }

    /**
     * Relasi yang dibaca `PracticeScheduleSlots`: pengecualian jadwal dokter dan jam buka cabang (mingguan dan pengecualian), dimuat sekali.
     *
     * @param  Builder<PracticeSchedule>  $query
     */
    public function scopeWithSlotData(Builder $query): void
    {
        $query->with(['branch.scheduleExceptions', 'branch.openingHours', 'branch.openingExceptions']);
    }

    /** Simpanan terakhir model ini membuat slot baru: jadwal aktif yang baru dibuat, berubah hari, jam, atau lama sesinya, atau diaktifkan kembali. */
    public function hasNewSlots(): bool
    {
        return $this->is_active && ($this->wasRecentlyCreated
            || $this->wasChanged(['day_of_week', 'start_time', 'end_time', 'session_duration_minutes', 'is_active']));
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

    /** @return HasMany<AppointmentSession, $this> */
    public function appointmentSessions(): HasMany
    {
        return $this->hasMany(AppointmentSession::class);
    }
}
