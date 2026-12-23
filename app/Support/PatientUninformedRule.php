<?php

namespace App\Support;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\AppointmentWhatsappType;
use App\Enums\WhatsappNotSentReason;
use App\Models\Appointment;
use App\Models\AppointmentWhatsappMessage;
use Illuminate\Support\Facades\Log;

/**
 * Aturan lonceng untuk kabar DISETUJUI atau DIPINDAHKAN yang ditutup layanan karena pendaftarannya berubah (`appointment_changed`): petugas tetap diberi
 * tahu bila pasien yang masih diharapkan datang tidak pernah menerima kabar yang benar (domains/12-whatsapp-service/spec.md §4.20, D-968). Berlaku bila
 * (a) tidak ada pesan pengganti untuk pendaftaran itu atau penggantinya, (b) pasien belum check-in, dan (c) perubahannya bukan oleh pasien sendiri.
 * Hanya dipanggil dari `RecordWhatsappFinalResult`; membaca data saat laporan diterima, dengan jumlah query tetap berapa pun panjang rantainya.
 */
class PatientUninformedRule
{
    /**
     * Batas panjang rantai pendaftaran pengganti yang ditelusuri. Pindah jadwal berulang sebanyak ini tidak terjadi dalam praktik; rantai yang lebih
     * panjang dianggap sudah diurus (tanpa lonceng) dan dicatat, supaya penelusuran tidak pernah tak terbatas.
     */
    public const int CHAIN_DEPTH_LIMIT = 50;

    /** Status sesudah check-in: pasien sudah ditangani atau sedang ditangani, jadi tidak ada kabar jadwal yang tertinggal. */
    private const array CHECKED_IN = [AppointmentStatus::Waiting, AppointmentStatus::InService, AppointmentStatus::Completed];

    public function applies(AppointmentWhatsappMessage $link, WhatsappNotSentReason $reason): bool
    {
        if ($reason !== WhatsappNotSentReason::AppointmentChanged || ! in_array($link->type, [AppointmentWhatsappType::Approved, AppointmentWhatsappType::Rescheduled], true)) {
            return false;
        }

        $chain = $this->chain($link);
        if ($chain === null) {
            return false;
        }
        $last = $chain[count($chain) - 1];

        return ! $this->hasReplacementMessage($link, array_map(fn (Appointment $appointment): int => $appointment->id, $chain))
            && ! in_array($last->status, self::CHECKED_IN, true)
            && ! $this->changedByPatient($link, $chain, $last);
    }

    /**
     * Pendaftaran pada pesan ini dan semua penggantinya yang benar-benar menggantikan (sudah disetujui) ke depan, urut dari yang pertama; satu query rekursif.
     * `null` bila rantainya melebihi batas atau bercabang (keduanya dicatat tanpa nomor), dan pemanggil menganggapnya sudah diurus.
     *
     * @return list<Appointment>|null
     */
    private function chain(AppointmentWhatsappMessage $link): ?array
    {
        $chain = array_values(Appointment::fromQuery(
            'WITH RECURSIVE chain (id, rescheduled_from_appointment_id, status, source, cancelled_by_user_id, depth) AS ('
            .' SELECT id, rescheduled_from_appointment_id, status, source, cancelled_by_user_id, 1 FROM appointments WHERE id = ?'
            .' UNION ALL'
            .' SELECT a.id, a.rescheduled_from_appointment_id, a.status, a.source, a.cancelled_by_user_id, chain.depth + 1'
            .' FROM appointments a INNER JOIN chain ON a.rescheduled_from_appointment_id = chain.id'
            .' WHERE a.approved_at IS NOT NULL AND chain.depth <= ?'
            .') SELECT id, rescheduled_from_appointment_id, status, source, cancelled_by_user_id FROM chain ORDER BY depth, id',
            [$link->appointment_id, self::CHAIN_DEPTH_LIMIT + 1],
        )->all());

        if (count($chain) > self::CHAIN_DEPTH_LIMIT + 1) {
            Log::warning('whatsapp.patient_uninformed_chain_exceeded', ['request_id' => $link->request_id]);

            return null;
        }
        $parents = array_map(fn (Appointment $appointment): ?int => $appointment->rescheduled_from_appointment_id, array_slice($chain, 1));
        if (count($parents) !== count(array_unique($parents))) {
            Log::warning('whatsapp.patient_uninformed_chain_branched', ['request_id' => $link->request_id]);

            return null;
        }

        return $chain;
    }

    /** @param list<int> $appointmentIds */
    private function hasReplacementMessage(AppointmentWhatsappMessage $link, array $appointmentIds): bool
    {
        return AppointmentWhatsappMessage::query()->where('id', '>', $link->id)->whereIn('appointment_id', $appointmentIds)
            ->whereIn('type', AppointmentWhatsappType::Approved->replacementGroup())->exists();
    }

    /**
     * Pasien sendiri yang mengubahnya: pendaftaran terakhir dibatalkan oleh pemilik akun induk tanpa pengganti, atau salah satu penggantinya berasal dari
     * pendaftaran online (pindah jadwal mandiri, juga yang kemudian disetujui petugas). Pindah jadwal petugas membuat pendaftaran offline.
     *
     * @param  list<Appointment>  $chain
     */
    private function changedByPatient(AppointmentWhatsappMessage $link, array $chain, Appointment $last): bool
    {
        $accountId = $link->loadMissing('appointment.patient')->appointment->patient->account_user_id;
        $cancelledByPatient = $last->status === AppointmentStatus::Cancelled && $accountId !== null && $last->cancelled_by_user_id === $accountId;
        $movedByPatient = array_filter(array_slice($chain, 1), fn (Appointment $appointment): bool => $appointment->source === AppointmentSource::Online) !== [];

        return $cancelledByPatient || $movedByPatient;
    }
}
