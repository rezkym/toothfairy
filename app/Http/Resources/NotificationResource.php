<?php

namespace App\Http\Resources;

use App\Models\MedicalChangeRequest;
use App\Models\MedicalEditDelegation;
use App\Notifications\AppointmentApproved;
use App\Notifications\AppointmentCancelledByStaff;
use App\Notifications\AppointmentCancelledBySystem;
use App\Notifications\AppointmentCancelledWithSession;
use App\Notifications\AppointmentRejected;
use App\Notifications\AppointmentRescheduled;
use App\Notifications\AppointmentWhatsappFailed;
use App\Notifications\DelegationRequestReviewed;
use App\Notifications\DelegationRequestSubmitted;
use App\Notifications\FollowUpScheduled;
use App\Notifications\MedicalChangeRequestReviewed;
use App\Notifications\MedicalChangeRequestSubmitted;
use App\Notifications\SessionChanged;
use App\Notifications\WhatsappConnectionProblem;
use App\Notifications\WhatsappConnectionRestored;
use App\Notifications\WhatsappServiceProblem;
use App\Notifications\WhatsappServiceRestored;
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
        if (in_array($this->type, [
            WhatsappConnectionProblem::class, WhatsappConnectionRestored::class,
            WhatsappServiceProblem::class, WhatsappServiceRestored::class,
        ], true)) {
            return $request->user()?->can('view-whatsapp') ? route('admin.whatsapp.show', absolute: false) : null;
        }

        if (in_array($this->type, [DelegationRequestSubmitted::class, DelegationRequestReviewed::class], true)) {
            return $this->delegationDestinationUrl($request);
        }

        if (in_array($this->type, [MedicalChangeRequestSubmitted::class, MedicalChangeRequestReviewed::class], true)) {
            return $this->medicalChangeRequestDestinationUrl($request);
        }

        if ($this->type === FollowUpScheduled::class) {
            $user = $request->user();

            // D-189: penerimanya pemilik akun pasien; selain pasien tanpa tujuan.
            return $user?->hasRole('patient') && $user->can('appointments.book-own')
                ? route('patient.follow-ups.index', absolute: false) : null;
        }

        $appointmentId = $this->data['appointment_id'] ?? null;
        if (! in_array($this->type, [AppointmentApproved::class, AppointmentRejected::class,
            AppointmentCancelledBySystem::class, AppointmentCancelledByStaff::class,
            AppointmentCancelledWithSession::class, AppointmentRescheduled::class, SessionChanged::class, AppointmentWhatsappFailed::class], true)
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

    private function medicalChangeRequestDestinationUrl(Request $request): ?string
    {
        $user = $request->user();
        $key = self::class.':medicalChangeRequestViewAny:'.$user?->id;
        $canView = $request->attributes->get($key);
        if (! is_bool($canView)) {
            $canView = $user?->can('viewAny', MedicalChangeRequest::class) ?? false;
            $request->attributes->set($key, $canView);
        }

        return $canView ? route('staff.change-requests.index', absolute: false) : null;
    }

    private function delegationDestinationUrl(Request $request): ?string
    {
        $user = $request->user();
        $key = self::class.':delegationViewAny:'.$user?->id;
        $canView = $request->attributes->get($key);
        if (! is_bool($canView)) {
            // Satu panel berisi banyak notifikasi; pemeriksaan profil dokter cukup sekali per request dan user.
            $canView = $user?->can('viewAny', MedicalEditDelegation::class) ?? false;
            $request->attributes->set($key, $canView);
        }

        return $canView ? route('staff.delegations.index', ['tab' => 'permintaan'], absolute: false) : null;
    }
}
