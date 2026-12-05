<?php

namespace App\Http\Requests\Patient;

use App\Http\Requests\Concerns\ResolvesRescheduleAppointment;
use App\Http\Requests\PublicScheduleRequest;

class BookingCreateRequest extends PublicScheduleRequest
{
    use ResolvesRescheduleAppointment;

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [...parent::rules(), 'reschedule_appointment_id' => ['nullable', 'integer']];
    }

    protected function prepareForValidation(): void
    {
        $this->resolveRescheduleAppointment('reschedule', selectsPatient: false);
    }
}
