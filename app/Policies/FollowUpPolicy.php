<?php

namespace App\Policies;

use App\Models\FollowUp;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class FollowUpPolicy
{
    /** D-189: halaman Kontrol pasien = akun pasien yang boleh mendaftar sendiri (sama `PatientPolicy::viewAny`); data dibatasi ke akunnya di query. */
    public function viewAny(User $user): bool
    {
        return $user->hasRole('patient') && $user->can('appointments.book-own');
    }

    /** D-188: hak ubah tindak lanjut = hak `VisitPolicy::updateFollowUp` atas kunjungannya (hanya dokter pemilik). */
    public function update(User $user, FollowUp $followUp): Response
    {
        return app(VisitPolicy::class)->updateFollowUp($user, $followUp->loadMissing('visit')->visit);
    }
}
