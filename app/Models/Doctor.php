<?php

namespace App\Models;

use Database\Factories\DoctorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Spatie\Activitylog\Models\Activity;

#[Fillable(['user_id', 'display_name', 'speciality', 'late_after_minutes', 'is_active'])]
class Doctor extends Model
{
    /** @use HasFactory<DoctorFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<Branch, $this> */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'doctor_branches')
            ->withPivot(['id', 'is_active'])
            ->withTimestamps();
    }

    /**
     * Cabang dengan pasangan praktik AKTIF [D-244 P9; lingkup akun dokter Admin cabang, MT-T10.4-03].
     *
     * @return BelongsToMany<Branch, $this>
     */
    public function activeBranches(): BelongsToMany
    {
        return $this->branches()->wherePivot('is_active', true);
    }

    /** @return HasMany<PracticeSchedule, $this> */
    public function practiceSchedules(): HasMany
    {
        return $this->hasMany(PracticeSchedule::class);
    }

    /** @return HasMany<ScheduleException, $this> */
    public function scheduleExceptions(): HasMany
    {
        return $this->hasMany(ScheduleException::class);
    }

    /** @return HasMany<AppointmentSession, $this> */
    public function appointmentSessions(): HasMany
    {
        return $this->hasMany(AppointmentSession::class);
    }

    /** @return MorphOne<Activity, $this> */
    public function lateToleranceLastChange(): MorphOne
    {
        return $this->morphOne(Activity::class, 'subject')->ofMany(
            ['created_at' => 'max', 'id' => 'max'],
            function (Builder $query): void {
                $query->where('log_name', 'doctor-settings')->where('description', 'update_late_tolerance');
            },
        );
    }
}
