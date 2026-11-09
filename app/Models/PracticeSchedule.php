<?php

namespace App\Models;

use Database\Factories\PracticeScheduleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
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
