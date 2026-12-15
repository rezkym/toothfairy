<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class RestoreAppointmentToQueueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('restore', $this->route('appointment'))->allowed();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['after_appointment_id' => ['nullable', 'integer'], 'confirm_full_session' => ['nullable', 'boolean']];
    }

    public function afterAppointmentId(): ?int
    {
        $id = $this->validated('after_appointment_id');

        return $id === null ? null : (int) $id;
    }

    /** D-640: konfirmasi petugas untuk memulihkan pasien Tidak Hadir ke sesi yang sudah penuh. */
    public function confirmFullSession(): bool
    {
        return $this->boolean('confirm_full_session');
    }
}
