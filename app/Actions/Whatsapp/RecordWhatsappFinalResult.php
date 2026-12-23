<?php

namespace App\Actions\Whatsapp;

use App\Enums\WhatsappDeliveryState;
use App\Enums\WhatsappMessageKind;
use App\Enums\WhatsappNotSentReason;
use App\Http\Requests\Internal\StoreWhatsappEventRequest;
use App\Integrations\WhatsappServiceUnavailable;
use App\Models\AppointmentWhatsappMessage;
use App\Models\WhatsappDeliveryAttempt;
use App\Support\PatientUninformedRule;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Mencatat hasil akhir satu pesan dari laporan `message.final` (domains/12-whatsapp-service/data.md §1, §2). Nomor disamarkan lebih dulu dan
 * tidak pernah diteruskan ke penyimpanan; isi pesan tidak ada di laporan. Laporan yang sama boleh datang berulang atau serentak: satu pernyataan
 * `INSERT ... ON DUPLICATE KEY UPDATE` yang tidak mengunci dua laporan serentak saling menunggu (pola 03-data-model.md §5; `insert` biasa yang
 * ditangkap galat duplikatnya dapat saling mengunci). Baris (request_id, nomor percobaan) yang sudah ada tidak diubah, kecuali catatan yang
 * ditulis job karena jawaban antrean tidak diketahui (`failed` dengan kode `WhatsappServiceUnavailable::UNCONFIRMED_OUTCOME_CODES`): hasil
 * akhir layanan menggantikan hasilnya (D-948). Gagal final pesan pemberitahuan pendaftaran juga memicu lonceng lewat `NotifyAppointmentWhatsappFailed`.
 */
class RecordWhatsappFinalResult
{
    public function __construct(private readonly NotifyAppointmentWhatsappFailed $notifyFailed, private readonly PatientUninformedRule $patientUninformed) {}

    /**
     * @param  array{request_id: string, kind: string, sender: string, phone: string, state: string, attempts: int, error_code: string|null, final_at: string}  $report
     */
    public function handle(array $report): void
    {
        $this->store($report);

        $this->notifyFailedNotification($report);
    }

    /**
     * Satu pernyataan: menyisipkan baris, atau bila (request_id, nomor percobaan) sudah ada memperbarui kolom hasil HANYA bila baris itu catatan job
     * dengan hasil belum diketahui. MySQL mengevaluasi penugasan dari kiri ke kanan, jadi `delivery_state` dan `error_code` yang menjadi syarat
     * harus diubah paling akhir: kolom lain membaca keduanya selagi masih bernilai lama, dan `error_code` (terakhir) hanya memeriksa dirinya sendiri
     * karena kedua kode "belum diketahui" hanya pernah ditulis job bersama status `failed`. Hanya nama kolom dan tabel dari tata bahasa
     * query yang disisipkan ke teks SQL; semua nilai lewat binding. `otp_challenge_id`, `kind`, `request_id`, dan `attempt_number` tidak pernah diubah.
     *
     * @param  array{request_id: string, kind: string, sender: string, phone: string, state: string, attempts: int, error_code: string|null, final_at: string}  $report
     */
    private function store(array $report): void
    {
        $model = new WhatsappDeliveryAttempt;
        $grammar = $model->getConnection()->getQueryGrammar();
        $table = $grammar->wrapTable($model->getTable());
        $codes = WhatsappServiceUnavailable::UNCONFIRMED_OUTCOME_CODES;
        $codeList = implode(', ', array_fill(0, count($codes), '?'));
        $isUnconfirmedJobRecord = sprintf('%s = ? and %s in (%s)', $grammar->wrap($model->getTable().'.delivery_state'), $grammar->wrap($model->getTable().'.error_code'), $codeList);

        $inserted = ['request_id', 'attempt_number', 'kind', 'sender', 'destination_masked', 'delivery_state', 'error_code', 'created_at', 'updated_at'];
        $updated = ['sender', 'destination_masked', 'created_at', 'updated_at', 'delivery_state'];

        $assignments = array_map(
            fn (string $column): string => sprintf('%1$s = if(%2$s, incoming.%1$s, %3$s)', $grammar->wrap($column), $isUnconfirmedJobRecord, $grammar->wrap($model->getTable().'.'.$column)),
            $updated,
        );
        $assignments[] = sprintf('%1$s = if(%2$s in (%3$s), incoming.%1$s, %4$s)', $grammar->wrap('error_code'), $grammar->wrap($model->getTable().'.error_code'), $codeList, $grammar->wrap($model->getTable().'.error_code'));

        $values = [
            $report['request_id'],
            $report['attempts'],
            $report['kind'],
            $report['sender'],
            PhoneNumber::mask($report['phone']),
            $report['state'],
            $report['error_code'],
            CarbonImmutable::createFromFormat(StoreWhatsappEventRequest::FINAL_AT_FORMAT, $report['final_at'], 'UTC'),
            now(),
        ];

        $bindings = [
            ...$values,
            ...array_merge(...array_fill(0, count($updated), [WhatsappDeliveryState::Failed->value, ...$codes])),
            ...$codes,
        ];

        DB::statement(
            sprintf(
                'insert into %s (%s) values (%s) as incoming on duplicate key update %s',
                $table,
                implode(', ', array_map($grammar->wrap(...), $inserted)),
                implode(', ', array_fill(0, count($inserted), '?')),
                implode(', ', $assignments),
            ),
            $bindings,
        );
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
