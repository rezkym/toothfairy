<?php

namespace App\Support;

use App\Enums\AppointmentStatus;
use App\Enums\AppointmentWhatsappType;
use App\Enums\WhatsappNotSentReason;
use App\Enums\WhatsappRecipientRole;
use App\Models\AppointmentSession;
use App\Models\AppointmentWhatsappMessage;
use App\Models\SessionDelayHistory;
use Carbon\CarbonImmutable;

/**
 * Satu-satunya aturan "pesan pemberitahuan ini masih berlaku" (domains/12-whatsapp-service/spec.md §4.19 dan §4.20, D-965). Dipakai pemeriksaan sebelum
 * kirim (`CheckWhatsappMessage`), Kirim ulang (`ResendAppointmentWhatsapp`), dan keterangan daftar "Gagal terkirim" (`ListFailedWhatsappMessages`).
 * Hanya membaca; pemanggil menyiapkan relasi `appointment.session` dan `appointment.patient.accountUser`.
 */
class AppointmentWhatsappValidity
{
    /** DISETUJUI dan DIPINDAHKAN: kabar tetap benar selama pasien belum check-in, jadi Terdaftar dan Terlambat dianggap sama (D-970). */
    private const string BEFORE_CHECK_IN = 'before_check_in';

    /** Lima jenis hasil (ditolak, tiga pembatalan, tidak hadir): kabar tentang status akhir yang tercatat. */
    private const string OUTCOME = 'outcome';

    /** JADWAL MUNDUR: berlaku selama pendaftaran masih penerima pemberitahuan dan riwayat jadwal mundurnya masih yang terbaru (D-931, D-937). */
    private const string DELAY = 'delay';

    /** @var list<AppointmentStatus> */
    private const array NOT_CHECKED_IN = [AppointmentStatus::Registered, AppointmentStatus::Late];

    /**
     * @param  bool  $outcomeFollowsSchedule  benar untuk Kirim ulang dan daftar (teks disusun ulang dari jadwal sekarang, jadi jam sesi yang berubah membatalkan kelima jenis
     *                                        hasil); salah untuk pemeriksaan sebelum kirim (teks beku tetap benar walau jam sesi berubah)
     * @param  ?string  $queuedPhone  nomor yang dibawa pertanyaan layanan; `null` untuk Kirim ulang dan daftar yang selalu memakai nomor sekarang
     */
    public function reason(
        AppointmentWhatsappMessage $message,
        bool $superseded,
        bool $delayCurrent,
        CarbonImmutable $now,
        bool $outcomeFollowsSchedule,
        ?string $queuedPhone,
    ): ?WhatsappNotSentReason {
        if ($superseded) {
            return WhatsappNotSentReason::Superseded;
        }
        $kind = $this->kind($message->type);
        if (! $this->appointmentUnchanged($message, $kind, $outcomeFollowsSchedule)) {
            return WhatsappNotSentReason::AppointmentChanged;
        }
        if ($kind === self::BEFORE_CHECK_IN && $now->greaterThanOrEqualTo($message->appointment->session->ends_at)) {
            return WhatsappNotSentReason::SessionPassed;
        }
        if ($kind === self::DELAY && ! $delayCurrent) {
            return WhatsappNotSentReason::DelayChanged;
        }
        $current = $this->currentPhone($message);
        if ($current === null) {
            return WhatsappNotSentReason::RecipientMissing;
        }

        return $queuedPhone !== null && $queuedPhone !== $current ? WhatsappNotSentReason::RecipientChanged : null;
    }

    /** Ada pesan yang lebih baru untuk pendaftaran dan peran penerima yang sama dalam kelompok penggantinya (D-937). */
    public function isSuperseded(AppointmentWhatsappMessage $message): bool
    {
        return AppointmentWhatsappMessage::query()
            ->where('appointment_id', $message->appointment_id)->where('recipient_role', $message->recipient_role)
            ->whereIn('type', $message->type->replacementGroup())
            ->where('id', '>', $message->id)->exists();
    }

    /** Hanya JADWAL MUNDUR yang punya arti; jenis lain selalu salah dan tidak dipakai aturan. `$now` adalah jam yang sama dengan yang diberikan ke `reason()`. */
    public function isDelayCurrent(AppointmentWhatsappMessage $message, AppointmentSession $session, CarbonImmutable $now): bool
    {
        if ($message->type !== AppointmentWhatsappType::SessionDelayed) {
            return false;
        }

        $session->load('branch')->loadCount(AppointmentSession::unservedCount());
        $historyId = $message->getAttribute('session_delay_history_id');
        $histories = SessionDelayHistory::query()->whereKey($historyId)->get();

        return in_array($historyId, SessionDelayNotice::currentHistoryIds($histories, collect([$session]), $now), true);
    }

    /** Nomor peran penerima sekarang (HP pasien, atau HP akun induk), sudah dinormalisasi; `null` bila kosong. */
    public function currentPhone(AppointmentWhatsappMessage $message): ?string
    {
        $patient = $message->appointment->patient;

        return PhoneNumber::normalizeOptional($message->recipient_role === WhatsappRecipientRole::Patient ? $patient->phone : $patient->accountUser?->phone);
    }

    /** Tanpa `default`: jenis kesembilan tanpa aturan membuat PHP melempar `UnhandledMatchError` dan test kelengkapan merah. */
    private function kind(AppointmentWhatsappType $type): string
    {
        return match ($type) {
            AppointmentWhatsappType::Approved, AppointmentWhatsappType::Rescheduled => self::BEFORE_CHECK_IN,
            AppointmentWhatsappType::Rejected, AppointmentWhatsappType::CancelledByStaff, AppointmentWhatsappType::CancelledBySystem,
            AppointmentWhatsappType::CancelledWithSession, AppointmentWhatsappType::NoShow => self::OUTCOME,
            AppointmentWhatsappType::SessionDelayed => self::DELAY,
        };
    }

    private function appointmentUnchanged(AppointmentWhatsappMessage $message, string $kind, bool $outcomeFollowsSchedule): bool
    {
        $scheduleIgnored = $kind === self::OUTCOME && ! $outcomeFollowsSchedule;

        return $this->statusKept($message, $kind) && ($scheduleIgnored || $this->scheduleKept($message));
    }

    private function statusKept(AppointmentWhatsappMessage $message, string $kind): bool
    {
        $status = $message->appointment->status;
        if ($kind === self::DELAY) {
            return in_array($status, AppointmentSession::DELAY_NOTICE_STATUSES, true);
        }

        return $status === $message->appointment_status
            || ($kind === self::BEFORE_CHECK_IN && in_array($status, self::NOT_CHECKED_IN, true) && in_array($message->appointment_status, self::NOT_CHECKED_IN, true));
    }

    /**
     * Jadwal sama: sesi pendaftaran sekarang sama dengan sesi potret, dengan jam mulai dan selesai yang sama. Sesi yang dimuat pemanggil harus juga sesi
     * yang tercatat di pendaftaran (Kirim ulang mengunci sesi yang dibaca sebelum transaksi; bila pendaftaran dipindahkan di sela itu, sesi itu sudah bukan miliknya).
     */
    private function scheduleKept(AppointmentWhatsappMessage $message): bool
    {
        $appointment = $message->appointment;
        $session = $appointment->session;

        return $appointment->appointment_session_id === $session->id
            && $session->id === $message->appointment_session_id
            && $session->starts_at->equalTo($message->session_starts_at)
            && $session->ends_at->equalTo($message->session_ends_at);
    }
}
