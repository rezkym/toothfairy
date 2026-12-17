<?php

namespace App\Actions\Queue;

use App\Actions\Appointments\RecordAppointmentEvent;
use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Support\ClinicClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * `registered` → `late` oleh sistem [domains/05-queue/spec.md §Evaluasi Terlambat dalam aplikasi, §5, D-150]. Dipanggil command tiap menit (tanpa argumen = semua sesi)
 * dan saat halaman antrean dibaca (satu sesi). Dokter tanpa toleransi (null) tidak dievaluasi.
 */
class MarkLateAppointments
{
    public function __construct(private readonly RecordAppointmentEvent $recordAppointmentEvent) {}

    /** @return int Jumlah pendaftaran yang ditandai Terlambat. */
    public function handle(?AppointmentSession $session = null): int
    {
        $sessions = AppointmentSession::query()->select('id')
            ->where('state', SessionState::Open)
            ->where('starts_at', '<=', now('UTC'))
            ->when($session !== null, fn (Builder $query) => $query->whereKey($session?->id))
            ->whereHas('doctor', fn (Builder $query) => $query->whereNotNull('late_after_minutes'))
            ->whereHas('appointments', fn (Builder $query) => $query->where('status', AppointmentStatus::Registered))
            ->lazyById();
        $markedCount = 0;

        foreach ($sessions as $candidate) {
            $markedCount += $this->markSessionAppointments($candidate->id);
        }

        return $markedCount;
    }

    private function markSessionAppointments(int $sessionId): int
    {
        return DB::transaction(function () use ($sessionId): int {
            $session = AppointmentSession::query()->with('doctor')->lockForUpdate()->findOrFail($sessionId);
            // D-637: sesi Dibatalkan atau Ditutup tidak dievaluasi; dibaca ulang setelah kunci karena status bisa berubah sejak terpilih.
            $lateAfterMinutes = $session->doctor->late_after_minutes;
            if ($session->state !== SessionState::Open || $lateAfterMinutes === null) {
                return 0;
            }

            $now = now('UTC');
            $markedCount = 0;
            $appointments = $session->appointments()->where('status', AppointmentStatus::Registered)->orderBy('id')->get();
            // D-780: menit jadwal mundur dibaca sekali dari baris sesi yang sudah terkunci lewat penentu tunggal tanda aktif, dengan `$now` yang sama.
            $delayMinutes = $session->activeDelayMinutes($now, $appointments->isNotEmpty()) ?? 0;
            foreach ($appointments as $appointment) {
                if ($now->lessThanOrEqualTo(ClinicClock::lateDeadline($session->starts_at, $appointment->approved_at, $lateAfterMinutes, $delayMinutes))) {
                    continue;
                }

                $this->markLate($appointment);
                $session->increment('queue_version');
                $markedCount++;
            }

            return $markedCount;
        });
    }

    private function markLate(Appointment $appointment): void
    {
        $appointment->status->ensureCanTransitionTo(AppointmentStatus::Late);
        $appointment->update(['status' => AppointmentStatus::Late]);
        $this->recordAppointmentEvent->statusChanged($appointment, from: AppointmentStatus::Registered, actor: null);
    }
}
