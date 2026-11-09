<?php

namespace App\Models;

use App\Enums\SessionState;
use Database\Factories\AppointmentSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['doctor_id', 'branch_id', 'practice_schedule_id', 'starts_at', 'ends_at', 'capacity', 'state', 'current_appointment_id', 'queue_version'])]
class AppointmentSession extends Model
{
    /** @use HasFactory<AppointmentSessionFactory> */
    use HasFactory;

    /** @return array{starts_at: 'datetime', ends_at: 'datetime', state: class-string<SessionState>} */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'state' => SessionState::class,
        ];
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
