<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Visit;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Policy lampiran medis (media collection `medical_files` milik kunjungan) [D-185, 04-security-privacy.md §File].
 * Didaftarkan eksplisit karena `Media` milik paket (AppServiceProvider).
 */
class MedicalFilePolicy
{
    /**
     * Staf: `medical-files.manage` + scope kunjungan (sama dengan unggah, D-184). Pasien: pemilik akun pasien kunjungan
     * dan lampiran ditandai terlihat (FILE-05); selain itu 404 agar keberadaan file tidak bocor [TC-30, TC-36]. Akun
     * berperan pasien yang juga staf berhak (izin + scope) mengunduh seperti staf [OQ-30]; Admin/Superadmin tanpa akses klinis.
     */
    public function download(User $user, Media $media): Response
    {
        $visit = $this->visit($media);
        if ($visit === null) {
            return Response::denyAsNotFound();
        }

        $staff = $this->manage($user, $visit);
        if (! $user->hasRole('patient')) {
            return $staff;
        }

        // OQ-30, D-241 butir 2: akun pasien sekaligus staf memakai aturan staf lebih dulu (Gate/VisitPolicy, tanpa salinan
        // aturan); bila staf tidak berhak, aturan pasien berlaku dan penolakan tetap 404.
        if ($staff->allowed()) {
            return $staff;
        }

        return $user->ownsPatient($visit->patient) && $media->getCustomProperty('visible_to_patient') === true
            ? Response::allow() : Response::denyAsNotFound();
    }

    /** FILE-05, D-25, DL-05: atur visibilitas lampiran mengikuti `medical-files.manage` + scope, bukan delegasi. */
    public function updateVisibility(User $user, Media $media): Response
    {
        $visit = $this->visit($media);

        return $visit === null ? Response::denyAsNotFound() : $this->manage($user, $visit);
    }

    private function manage(User $user, Visit $visit): Response
    {
        return Gate::forUser($user)->inspect('manageMedicalFiles', $visit);
    }

    private function visit(Media $media): ?Visit
    {
        $visit = $media->model;

        return $visit instanceof Visit ? $visit : null;
    }
}
