<?php

namespace App\Http\Requests\Staff;

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Support\WhatsappSendChoice;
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
        // D-434: alasan wajib di semua jalur petugas; kosong atau spasi saja menjadi null oleh middleware trim dan ditolak `required`.
        return ['appointment_session_id' => ['required', 'integer'], 'reason' => ['required', 'string', 'max:255'], ...WhatsappSendChoice::singleRules()];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return WhatsappSendChoice::messages();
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
