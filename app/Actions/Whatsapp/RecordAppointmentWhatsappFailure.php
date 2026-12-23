<?php

namespace App\Actions\Whatsapp;

use App\Enums\WhatsappDeliveryState;
use App\Enums\WhatsappMessageKind;
use App\Models\AppointmentWhatsappMessage;
use App\Models\WhatsappDeliveryAttempt;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya jalan job pengirim mencatat pesan pemberitahuan gagal dan melonceng (domains/09-notifications/backend.md §6.3, dipakai
 * `SendAppointmentWhatsapp` dan `ConfirmAppointmentWhatsappQueued`). Dalam satu transaksi baris kaitan dikunci lebih dulu, dengan urutan kunci yang sama
 * dengan `NotifyAppointmentWhatsappFailed`; bila SUDAH ADA catatan hasil apa pun untuk `request_id` itu (laporan akhir layanan bisa tiba lebih dulu),
 * tidak ada yang ditulis dan tidak ada lonceng; selain itu catatan ditulis dengan sisipan yang tidak melempar dan lonceng hanya bunyi bila baris itu memang
 * ditulis di sini. `RecordWhatsappFinalResult` tidak mengunci baris kaitan, jadi laporan yang menyisip persis di antara pemeriksaan dan penulisan masih
 * mungkin (batas yang diketahui, backend.md §6.3).
 */
class RecordAppointmentWhatsappFailure
{
    public function __construct(private readonly NotifyAppointmentWhatsappFailed $notifyFailed) {}

    public function handle(AppointmentWhatsappMessage $link, string $sender, string $phone, string $errorCode): void
    {
        DB::transaction(function () use ($link, $sender, $phone, $errorCode): void {
            $locked = AppointmentWhatsappMessage::query()->lockForUpdate()->findOrFail($link->id);
            if (WhatsappDeliveryAttempt::query()->where('request_id', $locked->request_id)->exists()) {
                return;
            }

            $written = WhatsappDeliveryAttempt::query()->toBase()->insertOrIgnore([[
                'otp_challenge_id' => null,
                'kind' => WhatsappMessageKind::Notification->value,
                'sender' => $sender,
                'destination_masked' => PhoneNumber::mask($phone),
                'request_id' => $locked->request_id,
                'attempt_number' => 1,
                'delivery_state' => WhatsappDeliveryState::Failed->value,
                'error_code' => $errorCode,
                'created_at' => now(),
                'updated_at' => now(),
            ]]);

            if ($written === 1) {
                $this->notifyFailed->handle($locked);
            }
        });
    }
}
