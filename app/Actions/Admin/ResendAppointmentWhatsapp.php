<?php

namespace App\Actions\Admin;

use App\Enums\WhatsappResendRejection;
use App\Jobs\SendAppointmentWhatsapp;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\AppointmentWhatsappMessage;
use App\Models\User;
use App\Models\WhatsappDeliveryAttempt;
use App\Support\AppointmentWhatsappMessage as Composer;
use App\Support\AppointmentWhatsappValidity;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ResendAppointmentWhatsapp
{
    public function __construct(private readonly Composer $composer, private readonly AuditWhatsappMessage $audit, private readonly AppointmentWhatsappValidity $validity) {}

    public function handle(User $actor, AppointmentWhatsappMessage $message): ?WhatsappResendRejection
    {
        $sessionId = (int) Appointment::query()->whereKey($message->appointment_id)->value('appointment_session_id');

        return DB::transaction(function () use ($actor, $message, $sessionId): ?WhatsappResendRejection {
            // Urutan yang sama dengan aksi antrean. Jangan membuka snapshot sebelum kedua kunci didapat.
            $session = AppointmentSession::query()->lockForUpdate()->findOrFail($sessionId);
            $appointment = Appointment::query()->lockForUpdate()->findOrFail($message->appointment_id);
            $appointment->setRelation('session', $session);
            $message->setRelation('appointment', $appointment);
            $failed = WhatsappDeliveryAttempt::query()->failedFinalNotifications()->where('request_id', $message->request_id)->exists();
            $blocked = $failed ? $this->blockedReason($message, $session) : WhatsappResendRejection::NotFailed;
            if ($blocked === null) {
                $this->enqueue($actor, $message);
            }
            $this->audit->handle($actor, 'resend_whatsapp_message', $message->sender, $blocked === null ? 'success' : 'rejected', $blocked?->value);

            return $blocked;
        });
    }

    /** Aturan "masih berlaku" yang sama dengan pemeriksaan sebelum kirim, tetapi teks disusun ulang dari jadwal sekarang (D-965). */
    private function blockedReason(AppointmentWhatsappMessage $message, AppointmentSession $session): ?WhatsappResendRejection
    {
        $now = now('UTC');
        $reason = $this->validity->reason(
            $message,
            $this->validity->isSuperseded($message),
            $this->validity->isDelayCurrent($message, $session, $now),
            $now,
            outcomeFollowsSchedule: true,
            queuedPhone: null,
        );

        return $reason === null ? null : WhatsappResendRejection::fromReason($reason);
    }

    private function enqueue(User $actor, AppointmentWhatsappMessage $message): void
    {
        $appointment = $message->appointment;
        $session = $appointment->session;
        $phone = $this->validity->currentPhone($message) ?? throw new \LogicException('Nomor penerima belum diperiksa.');
        $text = $this->composer->compose($message->type, $appointment, $message->reason, $message->delay_minutes);
        $link = AppointmentWhatsappMessage::query()->create([
            'request_id' => (string) Str::uuid(),
            'appointment_id' => $appointment->id,
            'type' => $message->type,
            'recipient_role' => $message->recipient_role,
            'destination_masked' => PhoneNumber::mask($phone),
            'reason' => $message->reason,
            'delay_minutes' => $message->delay_minutes,
            'session_delay_history_id' => $message->getAttribute('session_delay_history_id'),
            'requested_by_user_id' => $actor->id,
            'appointment_status' => $appointment->status,
            'appointment_session_id' => $session->id,
            'session_starts_at' => $session->starts_at,
            'session_ends_at' => $session->ends_at,
        ]);
        DB::afterCommit(fn () => SendAppointmentWhatsapp::dispatch($link->id, $phone, $text));
    }
}
