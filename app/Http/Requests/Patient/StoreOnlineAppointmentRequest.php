<?php

namespace App\Http\Requests\Patient;

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Patient;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreOnlineAppointmentRequest extends FormRequest
{
    private ?Patient $bookingPatient = null;

    public function authorize(): Response
    {
        return Gate::inspect('create', Appointment::class);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'patient_id' => ['bail', 'required', 'integer', 'exists:patients,id'],
            'appointment_session_id' => ['bail', 'required', 'integer', 'exists:appointment_sessions,id'],
        ];
    }

    protected function passedValidation(): void
    {
        Gate::authorize('create', [Appointment::class, $this->patient()]);
    }

    public function patient(): Patient
    {
        return $this->bookingPatient ??= Patient::query()->findOrFail($this->integer('patient_id'));
    }

    public function appointmentSession(): AppointmentSession
    {
        return AppointmentSession::query()->findOrFail($this->integer('appointment_session_id'));
    }
}
