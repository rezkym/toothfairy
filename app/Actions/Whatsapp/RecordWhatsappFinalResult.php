<?php

namespace App\Actions\Whatsapp;

use App\Http\Requests\Internal\StoreWhatsappEventRequest;
use App\Models\WhatsappDeliveryAttempt;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;

/**
 * Mencatat hasil akhir satu pesan dari laporan `message.final` (domains/12-whatsapp-service/data.md §1, §2). Nomor disamarkan lebih dulu dan
 * tidak pernah diteruskan ke penyimpanan; isi pesan tidak ada di laporan. Laporan yang sama boleh datang berulang atau serentak: satu upsert
 * yang tidak mengubah apa pun bila (request_id, nomor percobaan) sudah ada, sehingga catatan pertama tetap dan dua laporan serentak tidak saling
 * mengunci (pola 03-data-model.md §5; `insert` biasa yang ditangkap galat duplikatnya dapat saling mengunci).
 */
class RecordWhatsappFinalResult
{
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
    }
}
