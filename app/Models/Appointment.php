<?php

namespace App\Models;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use Database\Factories\AppointmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['reference_number', 'patient_id', 'appointment_session_id', 'source', 'status', 'created_by_user_id', 'approved_by_user_id', 'approved_at', 'rejection_reason', 'queue_number', 'sort_order', 'checked_in_at', 'cancelled_at', 'cancelled_by_user_id', 'cancellation_reason', 'rescheduled_from_appointment_id'])]
class Appointment extends Model
{
    /** @use HasFactory<AppointmentFactory> */
    use HasFactory;

    /** @return array{source: AppointmentSource::class, status: AppointmentStatus::class, approved_at: 'datetime', checked_in_at: 'datetime', cancelled_at: 'datetime'} */
    protected function casts(): array
    {
        return [
            'source' => AppointmentSource::class,
            'status' => AppointmentStatus::class,
            'approved_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<AppointmentSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(AppointmentSession::class, 'appointment_session_id');
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return HasMany<AppointmentEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(AppointmentEvent::class);
    }

    /** @return BelongsTo<Appointment, $this> */
    public function rescheduledFromAppointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'rescheduled_from_appointment_id');
    }

    /** @return HasOne<Appointment, $this> */
    public function rescheduledAppointment(): HasOne
    {
        return $this->hasOne(Appointment::class, 'rescheduled_from_appointment_id');
    }

    /** @param Builder<Appointment> $query */
    public function scopeConsumingCapacity(Builder $query): void
    {
        $query->whereIn('status', AppointmentStatus::capacityConsumingValues());
    }

    /** @param Builder<Appointment> $query */
    public function scopeOperableBy(Builder $query, User $user): void
    {
        if (! $user->can('appointments.manage')) {
            $query->whereRaw('1 = 0');

            return;
        }
        if ($user->hasRole('superadmin')) {
            return;
        }

        $query->whereHas('session', fn (Builder $session) => $session->whereExists(
            DoctorBranch::query()->operableBy($user, 'appointments.manage')->selectRaw('1')
                ->whereColumn('doctor_branches.doctor_id', 'appointment_sessions.doctor_id')
                ->whereColumn('doctor_branches.branch_id', 'appointment_sessions.branch_id')
        ));
    }
}
