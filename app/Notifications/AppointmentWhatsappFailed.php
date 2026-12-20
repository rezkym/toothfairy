<?php

namespace App\Notifications;

use App\Models\Appointment;
use Illuminate\Notifications\Notification;

/**
 * Lonceng petugas: pesan WhatsApp ke pasien gagal terkirim (domains/09-notifications/backend.md §6.4, D-843). Tanpa nomor, isi pesan,
 * atau data klinis; data dibekukan saat dibuat.
 */
class AppointmentWhatsappFailed extends Notification
{
    /** @var array<string, mixed> */
    private readonly array $data;

    public function __construct(Appointment $appointment)
    {
        $this->data = [
            'appointment_id' => $appointment->id,
            'patient_name' => $appointment->patient->name,
            'message' => trans('appointments.whatsapp_failed_notification', ['nama' => $appointment->patient->name]),
        ];
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return $this->data;
    }
}
