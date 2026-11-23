<?php

namespace Database\Seeders\NearNow;

use App\Actions\Appointments\ApproveAppointment;
use App\Actions\Appointments\CancelAppointment;
use App\Actions\Appointments\CreateOnlineAppointment;
use App\Actions\Appointments\CreateStaffAppointment;
use App\Actions\MedicalRecords\SaveMedicalRecord;
use App\Actions\Queue\CheckInAppointment;
use App\Actions\Queue\CompleteAppointment;
use App\Actions\Queue\MarkAppointmentNoShow;
use App\Actions\Queue\StartAppointmentService;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Carbon;

/**
 * Langkah pendaftaran dan antrean untuk data uji [D-274]. Semuanya lewat Action yang sama dengan aplikasi (aturan antrean,
 * penomoran, event, dan kuota tetap berlaku); `$actor` adalah dokter sesi karena seeder bukan UI (gerbang D-266 tidak berlaku).
 */
class NearNowAppointmentFlow
{
    private const CANCELLATION_REASON = 'Dibatalkan petugas (data uji).';

    /** @var list<array{complaint: string, findings: string, diagnosis: string, treatment: string}> */
    private const MEDICAL_NOTES = [
        ['complaint' => 'Gigi geraham kiri bawah ngilu saat minum dingin.', 'findings' => 'Lubang pada permukaan kunyah gigi 36.', 'diagnosis' => 'Karies media gigi 36.', 'treatment' => 'Penambalan komposit gigi 36.'],
        ['complaint' => 'Gusi berdarah saat menyikat gigi.', 'findings' => 'Karang gigi dan gusi kemerahan di seluruh rahang.', 'diagnosis' => 'Gingivitis marginalis.', 'treatment' => 'Pembersihan karang gigi (scaling).'],
        ['complaint' => 'Gigi depan atas patah setelah terjatuh.', 'findings' => 'Fraktur sepertiga insisal gigi 11, tanpa nyeri.', 'diagnosis' => 'Fraktur email-dentin gigi 11.', 'treatment' => 'Rekonstruksi komposit gigi 11.'],
        ['complaint' => 'Gigi bungsu kanan bawah nyeri dan bengkak.', 'findings' => 'Gigi 48 tumbuh miring, gusi sekitarnya meradang.', 'diagnosis' => 'Perikoronitis gigi 48.', 'treatment' => 'Irigasi dan obat antiradang, rencana pencabutan.'],
    ];

    public function __construct(
        private readonly CreateStaffAppointment $createStaffAppointment,
        private readonly CreateOnlineAppointment $createOnlineAppointment,
        private readonly ApproveAppointment $approveAppointment,
        private readonly CheckInAppointment $checkInAppointment,
        private readonly StartAppointmentService $startAppointmentService,
        private readonly CompleteAppointment $completeAppointment,
        private readonly MarkAppointmentNoShow $markAppointmentNoShow,
        private readonly CancelAppointment $cancelAppointment,
        private readonly SaveMedicalRecord $saveMedicalRecord,
    ) {}

    public function register(Patient $patient, AppointmentSession $session, User $actor): Appointment
    {
        return $this->createStaffAppointment->handle($actor, $patient, $session);
    }

    /** Pendaftaran online oleh pemilik akun pasien; berstatus Menunggu Persetujuan. */
    public function submitOnline(Patient $patient, AppointmentSession $session): Appointment
    {
        return $this->createOnlineAppointment->handle($patient->accountUser()->firstOrFail(), $patient, $session);
    }

    public function approve(Appointment $appointment, User $actor): Appointment
    {
        return $this->approveAppointment->handle($appointment, $actor);
    }

    public function checkIn(Appointment $appointment, User $actor): Appointment
    {
        return $this->checkInAppointment->handle($appointment, $actor);
    }

    public function start(Appointment $appointment, User $actor): Appointment
    {
        return $this->startAppointmentService->handle($appointment, $actor);
    }

    /** Menyimpan catatan medis dasar lalu menyelesaikan pelayanan. */
    public function complete(Appointment $appointment, User $actor): Appointment
    {
        $this->saveMedicalRecord->handle($appointment->visit()->firstOrFail(), self::MEDICAL_NOTES[$appointment->id % count(self::MEDICAL_NOTES)], $actor);

        return $this->completeAppointment->handle($appointment, $actor);
    }

    /** Membawa pendaftaran berstatus Terdaftar ke `$target` lewat transisi sah yang sama dengan petugas. */
    public function advance(Appointment $appointment, AppointmentStatus $target, User $actor): Appointment
    {
        return match ($target) {
            AppointmentStatus::Registered => $appointment,
            AppointmentStatus::Waiting => $this->checkIn($appointment, $actor),
            AppointmentStatus::InService => $this->start($this->checkIn($appointment, $actor), $actor),
            AppointmentStatus::Completed => $this->complete($this->start($this->checkIn($appointment, $actor), $actor), $actor),
            AppointmentStatus::NoShow => $this->markAppointmentNoShow->handle($appointment, $actor),
            AppointmentStatus::Cancelled => $this->cancelAppointment->handle($appointment, $actor, ['cancellation_reason' => self::CANCELLATION_REASON, 'by_staff' => true]),
            default => throw new \LogicException("Status {$target->value} tidak dapat dicapai dari Terdaftar."),
        };
    }

    /** Menjalankan `$step` dengan jam dibekukan di `$moment`; jam semula selalu dikembalikan, juga saat gagal. */
    public function atTime(CarbonInterface $moment, Closure $step): mixed
    {
        $previous = Carbon::getTestNow();
        Carbon::setTestNow($moment);

        try {
            return $step();
        } finally {
            Carbon::setTestNow($previous);
        }
    }
}
