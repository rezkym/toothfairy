<?php

namespace App\Http\Requests\Patient;

use App\Models\AppointmentSession;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class RescheduleAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('reschedule', $this->route('appointment'))->allowed();
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['appointment_session_id' => ['bail', 'required', 'integer', 'exists:appointment_sessions,id']];
    }

    public function appointmentSession(): AppointmentSession
    {
        return AppointmentSession::query()->findOrFail($this->integer('appointment_session_id'));
    }
}
