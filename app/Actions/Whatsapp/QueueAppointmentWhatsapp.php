<?php

namespace App\Actions\Whatsapp;

use App\Enums\AppointmentWhatsappType;
use App\Enums\WhatsappRecipientChoice;
use App\Enums\WhatsappRecipientRole;
use App\Jobs\SendAppointmentWhatsapp;
use App\Models\Appointment;
use App\Models\AppointmentWhatsappMessage;
use App\Models\User;
use App\Support\AppointmentWhatsappRecipients;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Menyiapkan pesan WhatsApp pemberitahuan pendaftaran (domains/09-notifications/backend.md §6.3, D-841, D-842). Dipanggil di dalam transaksi
 * aksi: tiap nomor tujuan mendapat satu baris kaitan (`request_id` baru + potret jadwal) dan satu job yang baru terdaftar setelah commit.
 * `$requestedBy` kosong berarti kiriman otomatis sistem. Pasien tanpa nomor sama sekali menghasilkan 0 pesan, bukan galat.
 */
class QueueAppointmentWhatsapp
{
    public function __construct(private readonly AppointmentWhatsappRecipients $recipients) {}

    /**
     * @param  list<WhatsappRecipientRole>  $skipRoles
     * @return int jumlah pesan yang diantrekan
     */
    public function handle(
        Appointment $appointment,
        AppointmentWhatsappType $type,
        string $message,
        ?User $requestedBy,
        ?WhatsappRecipientChoice $choice,
        ?string $reason = null,
        ?int $delayMinutes = null,
        ?int $sessionDelayHistoryId = null,
        array $skipRoles = [],
    ): int {
        $appointment->loadMissing('patient', 'session');
        $session = $appointment->session;

        $recipients = $this->recipients->resolve($appointment->patient, $choice, $requestedBy === null);

        $recipients = array_filter($recipients, fn (array $recipient): bool => ! in_array($recipient['role'], $skipRoles, true));

        foreach ($recipients as $recipient) {
            $link = AppointmentWhatsappMessage::query()->create([
                'request_id' => (string) Str::uuid(),
                'appointment_id' => $appointment->id,
                'type' => $type,
                'recipient_role' => $recipient['role'],
                'destination_masked' => PhoneNumber::mask($recipient['phone']),
                'reason' => $reason,
                'delay_minutes' => $delayMinutes,
                'session_delay_history_id' => $sessionDelayHistoryId,
                'requested_by_user_id' => $requestedBy?->id,
                'appointment_status' => $appointment->status,
                'appointment_session_id' => $session->id,
                'session_starts_at' => $session->starts_at,
                'session_ends_at' => $session->ends_at,
            ]);

            DB::afterCommit(fn () => SendAppointmentWhatsapp::dispatch($link->id, $recipient['phone'], $message));
        }

        return count($recipients);
    }
}
