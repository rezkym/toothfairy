<?php

namespace App\Http\Resources;

use App\Models\Appointment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Appointment */
class AppointmentApprovalResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'reference_number' => $this->reference_number,
            'source' => $this->source->value, 'source_label' => $this->source->label(),
            'status' => $this->status->value, 'status_label' => $this->status->label(),
            'created_at' => $this->created_at->toISOString(), 'is_priority' => (bool) $this->resource->is_priority,
            'patient' => AppointmentApprovalPatientResource::make($this->patient)->resolve($request),
            'session' => AppointmentApprovalSessionResource::make($this->session)->resolve($request),
            'original_ended' => $this->originalEnded(),
            'events' => AppointmentApprovalEventResource::collection($this->events)->resolve($request),
        ];
    }

    /**
     * OQ-38, D-246: catatan bila permintaan ubah jadwal ini berasal dari pendaftaran yang sudah Dibatalkan/Tidak Hadir; selain
     * itu null. Hanya status dan teks (tanpa data pendaftaran asal); relasi dimuat controller (tanpa query per baris).
     *
     * @return array{status: string, label: string, note: string}|null
     */
    private function originalEnded(): ?array
    {
        $status = $this->rescheduledFromAppointment?->status;

        return $status?->suppressesPendingRescheduleNotice()
            ? ['status' => $status->value, 'label' => $status->label(), 'note' => trans("appointments.approval_origin_{$status->value}")]
            : null;
    }
}
