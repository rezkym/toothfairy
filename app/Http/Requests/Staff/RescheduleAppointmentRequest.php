<?php

namespace App\Http\Requests\Staff;

use App\Models\Appointment;
use App\Models\AppointmentSession;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class RescheduleAppointmentRequest extends FormRequest
{
    private ?AppointmentSession $targetSession = null;

    public function authorize(): bool
    {
        return Gate::authorize('rescheduleForStaff', $this->route('appointment'))->allowed();
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        // D-316 (a), OQ-72: alasan wajib di dialog kalender, opsional di server agar halaman ubah jadwal lama tetap berlaku.
        return ['appointment_session_id' => ['required', 'integer'], 'reason' => ['nullable', 'string', 'max:255']];
    }

    protected function passedValidation(): void
    {
        // D-128/131: sesi target hilang atau di luar scope sama-sama 404.
        Gate::authorize('createForStaff', [Appointment::class, $this->appointmentSession()]);
    }

    public function appointmentSession(): AppointmentSession
    {
        return $this->targetSession ??= AppointmentSession::query()->with(['doctor', 'branch'])->findOrFail($this->integer('appointment_session_id'));
    }
}
