<?php

namespace App\Actions\Admin;

use App\Enums\AppointmentWhatsappType;
use App\Enums\WhatsappRecipientRole;
use App\Enums\WhatsappResendRejection;
use App\Jobs\SendAppointmentWhatsapp;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\AppointmentWhatsappMessage;
use App\Models\SessionDelayHistory;
use App\Models\User;
use App\Models\WhatsappDeliveryAttempt;
use App\Support\AppointmentWhatsappMessage as Composer;
use App\Support\PhoneNumber;
use App\Support\SessionDelayNotice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ResendAppointmentWhatsapp
{
    public function __construct(private readonly Composer $composer, private readonly AuditWhatsappMessage $audit) {}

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
            $blocked = $failed ? $this->blockedReason($message, AppointmentWhatsappMessage::query()
                ->where('appointment_id', $appointment->id)->where('recipient_role', $message->recipient_role)
                ->whereIn('type', $message->type->replacementGroup())
                ->where('id', '>', $message->id)->exists(), $this->delayCurrent($message, $session)) : WhatsappResendRejection::NotFailed;
            if ($blocked === null) {
                $this->enqueue($actor, $message);
            }
            $this->audit->handle($actor, 'resend_whatsapp_message', $message->sender, $blocked === null ? 'success' : 'rejected', $blocked?->value);

            return $blocked;
        });
    }

    private function delayCurrent(AppointmentWhatsappMessage $message, AppointmentSession $session): bool
    {
        if ($message->type !== AppointmentWhatsappType::SessionDelayed) {
            return false;
        }

        $session->load('branch')->loadCount(AppointmentSession::unservedCount());
        $histories = SessionDelayHistory::query()->whereKey($message->getAttribute('session_delay_history_id'))->get();

        return in_array($message->getAttribute('session_delay_history_id'), SessionDelayNotice::currentHistoryIds($histories, collect([$session]), now('UTC')), true);
    }

    public function blockedReason(AppointmentWhatsappMessage $message, bool $superseded, bool $delayCurrent): ?WhatsappResendRejection
    {
        if ($superseded) {
            return WhatsappResendRejection::Superseded;
        }
        $appointment = $message->appointment;
        $delayed = $message->type === AppointmentWhatsappType::SessionDelayed;
        $statusAllowed = $delayed
            ? in_array($appointment->status, AppointmentSession::DELAY_NOTICE_STATUSES, true)
            : $appointment->status === $message->appointment_status;
        if (! $statusAllowed || $appointment->appointment_session_id !== $appointment->session->id || $appointment->appointment_session_id !== $message->appointment_session_id
            || ! $appointment->session->starts_at->equalTo($message->session_starts_at)
            || ! $appointment->session->ends_at->equalTo($message->session_ends_at)) {
            return WhatsappResendRejection::AppointmentChanged;
        }

        if ($delayed && ! $delayCurrent) {
            return WhatsappResendRejection::DelayChanged;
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
