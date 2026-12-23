<?php

namespace App\Actions\Whatsapp;

use App\Enums\AccountStatus;
use App\Enums\AssignmentStatus;
use App\Models\AppointmentWhatsappMessage;
use App\Models\DoctorAssistantAssignment;
use App\Models\User;
use App\Notifications\AppointmentWhatsappFailed;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;

/**
 * Satu-satunya jalur lonceng "pesan WhatsApp gagal terkirim" (domains/09-notifications/backend.md §6.4, D-843), dipakai oleh job (layanan menolak
 * antrean) dan oleh laporan gagal final dari layanan. Baris kaitan dikunci dan `failure_notified_at` diisi sekali, sehingga satu `request_id`
 * hanya melonceng satu kali walau kedua jalur atau laporan ganda datang serentak. Lonceng ditulis di transaksi yang sama dengan tandanya
 * (domains/09-notifications/spec.md §4.2 butir 1, D-947): bila penulisan gagal, tanda ikut batal dan percobaan berikutnya mengulang.
 * Penerima (domains/09-notifications/spec.md §4.8 butir 4, D-946): petugas yang menekan "Kirim" bila saat ini masih berhak; selain itu, dan untuk
 * kiriman otomatis (atau peminta yang akunnya sudah dihapus), dokter dan asisten sesi itu di cabang sesi itu, hanya yang akunnya aktif.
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
            $locked->load('appointment.patient', 'requestedBy', 'session.branch', 'session.doctor.user');

            Notification::send($this->recipients($locked), new AppointmentWhatsappFailed($locked->appointment));
        });
    }

    /** @return Collection<int, User> */
    private function recipients(AppointmentWhatsappMessage $link): Collection
    {
        $requester = $link->requestedBy;

        return $requester !== null && $this->isStillEntitled($requester, $link)
            ? collect([$requester])
            : $this->practiceRecipients($link);
    }

    /**
     * Akun ada (dijamin relasi), aktif (gate dan policy tidak memeriksanya), dan boleh melihat pendaftaran sebagai petugas (hak tautan lonceng)
     * atau mengelola WhatsApp cabang sesi pesan (hak Kirim ulang, `ManageWhatsappMessageRequest`).
     */
    private function isStillEntitled(User $requester, AppointmentWhatsappMessage $link): bool
    {
        if ($requester->account_status !== AccountStatus::Active) {
            return false;
        }

        $gate = Gate::forUser($requester);

        return $gate->allows('viewForStaff', $link->appointment) || $gate->allows('manage-whatsapp-branch', $link->session->branch);
    }

    /** @return Collection<int, User> */
    private function practiceRecipients(AppointmentWhatsappMessage $link): Collection
    {
        $session = $link->session;
        $assistantIds = DoctorAssistantAssignment::query()
            ->where('doctor_id', $session->doctor_id)
            ->where('branch_id', $session->branch_id)
            ->where('status', AssignmentStatus::Active)
            ->pluck('assistant_user_id');

        return User::query()->whereKey($assistantIds->push($session->doctor->user_id)->all())->where('account_status', AccountStatus::Active)->get();
    }
}
