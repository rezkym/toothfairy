<?php

namespace Database\Factories;

use App\Actions\Appointments\GenerateAppointmentReference;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Patient;
use App\Models\User;
use Database\Factories\Concerns\ReservesNumberOnStore;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/** @extends Factory<Appointment> */
class AppointmentFactory extends Factory
{
    /** @use ReservesNumberOnStore<Appointment> */
    use ReservesNumberOnStore;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'created_by_user_id' => User::factory(),
            'patient_id' => fn (array $attributes): int => Patient::factory()->create(['account_user_id' => $attributes['created_by_user_id']])->id,
            'appointment_session_id' => AppointmentSession::factory(),
            // D-547: bernomor saat disimpan lewat GenerateAppointmentReference (ReservesNumberOnStore).
            'reference_number' => null,
            'source' => AppointmentSource::Online,
            'status' => AppointmentStatus::PendingApproval,
            'approved_by_user_id' => null,
            'approved_at' => null,
            'rejection_reason' => null,
            'queue_number' => null,
            'sort_order' => null,
            'checked_in_at' => null,
            'cancelled_at' => null,
            'cancelled_by_user_id' => null,
            'cancellation_reason' => null,
            'rescheduled_from_appointment_id' => null,
        ];
    }

    public function pendingApproval(): static
    {
        return $this->state([
            'source' => AppointmentSource::Online,
            'status' => AppointmentStatus::PendingApproval,
        ]);
    }

    public function registered(): static
    {
        return $this->state([
            'source' => AppointmentSource::Offline,
            'status' => AppointmentStatus::Registered,
            'approved_by_user_id' => fn (array $attributes): int => $attributes['created_by_user_id'],
            'approved_at' => now(),
            'queue_number' => 1,
            'sort_order' => 1,
        ]);
    }

    public function late(): static
    {
        return $this->registered()->state(['status' => AppointmentStatus::Late]);
    }

    /** @param  Appointment  $model */
    protected function reserveNumber(Model $model): void
    {
        $model->reference_number ??= app(GenerateAppointmentReference::class)
            ->handle(AppointmentSession::query()->findOrFail($model->appointment_session_id));
    }
}
