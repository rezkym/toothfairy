<?php

namespace App\Actions\Whatsapp;

use App\Enums\WhatsappDeliveryState;
use App\Enums\WhatsappMessageKind;
use App\Enums\WhatsappNotSentReason;
use App\Http\Requests\Internal\StoreWhatsappEventRequest;
use App\Models\AppointmentWhatsappMessage;
use App\Models\WhatsappDeliveryAttempt;
use App\Support\PatientUninformedRule;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;

/**
 * Mencatat hasil akhir satu pesan dari laporan `message.final` (domains/12-whatsapp-service/data.md §1, §2). Nomor disamarkan lebih dulu dan
 * tidak pernah diteruskan ke penyimpanan; isi pesan tidak ada di laporan. Laporan yang sama boleh datang berulang atau serentak: satu upsert
 * yang tidak mengubah apa pun bila (request_id, nomor percobaan) sudah ada, sehingga catatan pertama tetap dan dua laporan serentak tidak saling
 * mengunci (pola 03-data-model.md §5; `insert` biasa yang ditangkap galat duplikatnya dapat saling mengunci). Gagal final pesan pemberitahuan
 * pendaftaran juga memicu lonceng lewat `NotifyAppointmentWhatsappFailed`.
 */
class RecordWhatsappFinalResult
{
    public function __construct(private readonly NotifyAppointmentWhatsappFailed $notifyFailed, private readonly PatientUninformedRule $patientUninformed) {}

    /**
     * @param  array{request_id: string, kind: string, sender: string, phone: string, state: string, attempts: int, error_code: string|null, final_at: string}  $report
     */
    public function handle(array $report): void
    {
        WhatsappDeliveryAttempt::query()->toBase()->upsert(
            [[
                'request_id' => $report['request_id'],
                'attempt_number' => $report['attempts'],
                'kind' => $report['kind'],
                'sender' => $report['sender'],
                'destination_masked' => PhoneNumber::mask($report['phone']),
                'delivery_state' => $report['state'],
                'error_code' => $report['error_code'],
                'created_at' => CarbonImmutable::createFromFormat(StoreWhatsappEventRequest::FINAL_AT_FORMAT, $report['final_at'], 'UTC'),
                'updated_at' => now(),
            ]],
            ['request_id', 'attempt_number'],
            ['request_id'],
        );

        $this->notifyFailedNotification($report);
    }

    /**
     * Gagal final pesan pemberitahuan pendaftaran → lonceng satu kali per `request_id` (D-843); kind lain dan `request_id` tanpa kaitan tidak melonceng.
     * Pesan yang ditutup layanan karena jawaban "tidak boleh" hanya melonceng bila nomornya kosong atau berganti, atau bila pasien yang masih diharapkan datang
     * tidak menerima kabar yang benar (`PatientUninformedRule`); kabar yang sudah tidak berlaku tidak melonceng (D-968).
     *
     * @param  array{request_id: string, kind: string, state: string, error_code: string|null}  $report
     */
    private function notifyFailedNotification(array $report): void
    {
        if ($report['kind'] !== WhatsappMessageKind::Notification->value || $report['state'] === WhatsappDeliveryState::AcceptedByClient->value) {
            return;
        }

        $link = AppointmentWhatsappMessage::query()->where('request_id', $report['request_id'])->first();
        if ($link !== null && $this->shouldRing($link, $report['error_code'])) {
            $this->notifyFailed->handle($link);
        }
    }

    private function shouldRing(AppointmentWhatsappMessage $link, ?string $errorCode): bool
    {
        $reason = $errorCode === null ? null : WhatsappNotSentReason::tryFrom($errorCode);

        return $reason === null || $reason->ringsBellAlways() || $this->patientUninformed->applies($link, $reason);
    }
}
