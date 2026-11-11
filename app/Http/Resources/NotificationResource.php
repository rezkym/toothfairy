<?php

namespace App\Http\Resources;

use App\Notifications\AppointmentApproved;
use App\Notifications\AppointmentCancelledByStaff;
use App\Notifications\AppointmentCancelledBySystem;
use App\Notifications\AppointmentRejected;
use App\Notifications\AppointmentRescheduled;
use App\Notifications\SessionChanged;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;

/** @mixin DatabaseNotification */
class NotificationResource extends JsonResource
{
    /** @return array{id: string, patient_name: string|null, message: string, created_at: string, read_at: string|null, url: string|null} */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'patient_name' => $this->data['patient_name'] ?? null,
            'message' => $this->data['message'],
            'created_at' => $this->created_at->toISOString(),
            'read_at' => $this->read_at?->toISOString(),
            'url' => $this->destinationUrl($request),
        ];
    }

    private function destinationUrl(Request $request): ?string
    {
        $appointmentId = $this->data['appointment_id'] ?? null;
        if (! in_array($this->type, [AppointmentApproved::class, AppointmentRejected::class,
            AppointmentCancelledBySystem::class, AppointmentCancelledByStaff::class,
            AppointmentRescheduled::class, SessionChanged::class], true)
            || ! is_int($appointmentId) || $appointmentId <= 0) {
            return null;
        }

        $user = $request->user();
        if ($user?->hasRole('patient') && $user->can('appointments.book-own')) {
            return route('patient.appointments.show', $appointmentId, absolute: false);
        }

        return $user?->can('appointments.manage')
            ? route('staff.appointments.show', $appointmentId, absolute: false) : null;
    }
}
