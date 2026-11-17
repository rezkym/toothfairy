<?php

namespace App\Http\Resources;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Baris antrean petugas (D-148, DL-32): hanya whitelist; tanpa HP, NIK, akun, referensi, atau data klinis; `visit_url` hanya tautan relatif (OQ-25). */
class QueueAppointmentResource extends JsonResource
{
    public function __construct(private readonly Appointment $appointment, private readonly bool $someoneInService, private readonly bool $canOpenVisits = false)
    {
        parent::__construct($appointment);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $status = $this->appointment->status;

        return [
            'id' => $this->appointment->id, 'queue_number' => $this->appointment->queue_number, 'sort_order' => $this->appointment->sort_order,
            'patient_name' => $this->appointment->patient->name, 'medical_record_number' => $this->appointment->patient->medical_record_number,
            'status' => $status->value, 'status_label' => $status->label(),
            'approved_at' => $this->appointment->approved_at?->toISOString(), 'checked_in_at' => $this->appointment->checked_in_at?->toISOString(),
            // OQ-25: tautan ke halaman kunjungan hanya bila kunjungan sudah ada dan VisitPolicy::view mengizinkan (diperiksa sekali per halaman).
            'visit_url' => $this->canOpenVisits && $this->appointment->visit !== null ? route('staff.visits.show', $this->appointment->visit, absolute: false) : null,
            'actions' => [
                'check_in' => in_array($status, [AppointmentStatus::Registered, AppointmentStatus::Late], true),
                'call' => $status === AppointmentStatus::Waiting && ! $this->someoneInService,
                'complete' => $status === AppointmentStatus::InService,
                // D-152: Tidak Hadir = transisi sah ke no_show (registered/late/waiting); Pulihkan = late/no_show.
                'mark_no_show' => in_array(AppointmentStatus::NoShow, $status->allowedTransitions(), true),
                'restore' => in_array($status, [AppointmentStatus::Late, AppointmentStatus::NoShow], true),
            ],
        ];
    }
}
