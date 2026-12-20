<?php

namespace App\Actions\Whatsapp;

use App\Enums\AssignmentStatus;
use App\Models\AppointmentWhatsappMessage;
use App\Models\DoctorAssistantAssignment;
use App\Models\User;
use App\Notifications\AppointmentWhatsappFailed;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Satu-satunya jalur lonceng "pesan WhatsApp gagal terkirim" (domains/09-notifications/backend.md §6.4, D-843), dipakai oleh job (layanan menolak
 * antrean) dan oleh laporan gagal final dari layanan. Baris kaitan dikunci dan `failure_notified_at` diisi sekali, sehingga satu `request_id`
 * hanya melonceng satu kali walau kedua jalur atau laporan ganda datang serentak. Penerima: petugas yang menekan "Kirim"; kiriman otomatis
 * (atau peminta yang akunnya sudah dihapus): dokter dan asisten aktif sesi itu di cabang sesi itu.
 */
class NotifyAppointmentWhatsappFailed
{
    public function handle(AppointmentWhatsappMessage $link): void
    {
        DB::transaction(function () use ($link): void {
            $locked = AppointmentWhatsappMessage::query()->lockForUpdate()->findOrFail($link->id);
            if ($locked->failure_notified_at !== null) {
                return;
            }

            $locked->forceFill(['failure_notified_at' => now()])->save();
            $locked->load('appointment.patient', 'requestedBy', 'session.doctor.user');
            $recipients = $this->recipients($locked);

            DB::afterCommit(fn () => Notification::send($recipients, new AppointmentWhatsappFailed($locked->appointment)));
        });
    }

    /** @return Collection<int, User> */
    private function recipients(AppointmentWhatsappMessage $link): Collection
    {
        if ($link->requestedBy !== null) {
            return collect([$link->requestedBy]);
        }

        $session = $link->session;
        $assistantIds = DoctorAssistantAssignment::query()
            ->where('doctor_id', $session->doctor_id)
            ->where('branch_id', $session->branch_id)
            ->where('status', AssignmentStatus::Active)
            ->pluck('assistant_user_id');

        return User::query()->whereKey($assistantIds->push($session->doctor->user_id)->all())->get();
    }
}
