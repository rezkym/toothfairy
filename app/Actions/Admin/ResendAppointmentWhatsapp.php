<?php

namespace App\Actions\Admin;

use App\Enums\WhatsappRecipientRole;
use App\Enums\WhatsappResendRejection;
use App\Jobs\SendAppointmentWhatsapp;
use App\Models\Appointment;
use App\Models\AppointmentWhatsappMessage;
use App\Models\User;
use App\Models\WhatsappDeliveryAttempt;
use App\Support\AppointmentWhatsappMessage as Composer;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ResendAppointmentWhatsapp
{
    public function __construct(private readonly Composer $composer, private readonly AuditWhatsappMessage $audit) {}

    public function handle(User $actor, AppointmentWhatsappMessage $message): ?WhatsappResendRejection
    {
        return DB::transaction(function () use ($actor, $message): ?WhatsappResendRejection {
            // Kunci pendaftaran sebelum memeriksa kaitan terbaru agar dua klik tidak sama-sama lolos.
            $appointment = Appointment::query()->lockForUpdate()->findOrFail($message->appointment_id);
            $message->setRelation('appointment', $appointment);
            $failed = WhatsappDeliveryAttempt::query()->failedFinalNotifications()->where('request_id', $message->request_id)->exists();
            $blocked = $failed ? $this->blockedReason($message, AppointmentWhatsappMessage::query()
                ->where('appointment_id', $appointment->id)->where('recipient_role', $message->recipient_role)
                ->where('id', '>', $message->id)->exists()) : WhatsappResendRejection::NotFailed;
            if ($blocked === null) {
                $this->enqueue($actor, $message);
            }
            $this->audit->handle($actor, 'resend_whatsapp_message', $message->sender, $blocked === null ? 'success' : 'rejected', $blocked?->value);

            return $blocked;
        });
    }

    public function blockedReason(AppointmentWhatsappMessage $message, bool $superseded): ?WhatsappResendRejection
    {
        if ($superseded) {
            return WhatsappResendRejection::Superseded;
        }
        $appointment = $message->appointment;
        if ($appointment->status !== $message->appointment_status || $appointment->appointment_session_id !== $message->appointment_session_id
            || ! $appointment->session->starts_at->equalTo($message->session_starts_at)
            || ! $appointment->session->ends_at->equalTo($message->session_ends_at)) {
            return WhatsappResendRejection::AppointmentChanged;
        }

        return $this->phone($message) === null ? WhatsappResendRejection::RecipientMissing : null;
    }

    private function phone(AppointmentWhatsappMessage $message): ?string
    {
        $patient = $message->appointment->patient;

        return PhoneNumber::normalizeOptional($message->recipient_role === WhatsappRecipientRole::Patient ? $patient->phone : $patient->accountUser?->phone);
    }

    private function enqueue(User $actor, AppointmentWhatsappMessage $message): void
    {
        $appointment = $message->appointment;
        $session = $appointment->session;
        $phone = $this->phone($message) ?? throw new \LogicException('Nomor penerima belum diperiksa.');
        $text = $this->composer->compose($message->type, $appointment, $message->reason);
        $link = AppointmentWhatsappMessage::query()->create([
            'request_id' => (string) Str::uuid(),
            'appointment_id' => $appointment->id,
            'type' => $message->type,
            'recipient_role' => $message->recipient_role,
            'destination_masked' => PhoneNumber::mask($phone),
            'reason' => $message->reason,
            'requested_by_user_id' => $actor->id,
            'appointment_status' => $appointment->status,
            'appointment_session_id' => $session->id,
            'session_starts_at' => $session->starts_at,
            'session_ends_at' => $session->ends_at,
        ]);
        DB::afterCommit(fn () => SendAppointmentWhatsapp::dispatch($link->id, $phone, $text));
    }
}
