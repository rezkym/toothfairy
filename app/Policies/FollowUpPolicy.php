<?php

namespace App\Policies;

use App\Models\FollowUp;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class FollowUpPolicy
{
    /** D-188: hak ubah tindak lanjut = hak `VisitPolicy::updateFollowUp` atas kunjungannya (hanya dokter pemilik). */
    public function update(User $user, FollowUp $followUp): Response
    {
        return app(VisitPolicy::class)->updateFollowUp($user, $followUp->loadMissing('visit')->visit);
    }
}
