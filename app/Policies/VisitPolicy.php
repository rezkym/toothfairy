<?php

namespace App\Policies;

use App\Actions\MedicalRecords\SaveMedicalRecord;
use App\Actions\MedicalRecords\SaveOdontogram;
use App\Models\MedicalEditDelegation;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Auth\Access\Response;

class VisitPolicy
{
    public function updateMedicalRecord(User $user, Visit $visit): Response
    {
        return $this->updateByDoctorOrDelegate($user, $visit, SaveMedicalRecord::DELEGABLE_FIELDS);
    }

    /** D-178: aturan hak edit sama dengan catatan medis [ODONTO-06], tetapi delegasi yang dihitung memuat field `odontogram`. */
    public function updateOdontogram(User $user, Visit $visit): Response
    {
        return $this->updateByDoctorOrDelegate($user, $visit, [SaveOdontogram::FIELD]);
    }

    /**
     * D-25, D-181: dokter kunjungan (aturan hak edit D-165) atau asisten dalam scope dengan delegasi berlaku
     * `can_manage_visibility = true`. Superadmin dan role lain 403.
     */
    public function updateVisibility(User $user, Visit $visit): Response
    {
        if ($user->hasRole('superadmin')) {
            return Response::deny();
        }

        if ($user->hasRole('doctor')) {
            return $this->doctorMayEdit($user, $visit);
        }

        $inScope = $user->hasRole('assistant') && $user->can('medical-records.view') && $user->canOperatePractice($visit->doctor, $visit->branch);

        return $inScope && MedicalEditDelegation::query()->effectiveFor($user->id, $visit->doctor_id, $visit->branch_id)
            ->where('can_manage_visibility', true)->exists() ? Response::allow() : Response::deny();
    }

    /**
     * D-188 (keputusan user 12 Nov 2026): tindak lanjut/kontrol hanya diubah dokter pemilik kunjungan (aturan hak edit D-165).
     * Asisten (berdelegasi atau tidak), Superadmin, dan role lain 403; delegasi tindak lanjut belum ada (MED-10, keputusan terpisah nanti).
     */
    public function updateFollowUp(User $user, Visit $visit): Response
    {
        if ($user->hasRole('superadmin') || ! $user->hasRole('doctor')) {
            return Response::deny();
        }

        return $this->doctorMayEdit($user, $visit);
    }

    /** @param list<string> $delegableFields */
    private function updateByDoctorOrDelegate(User $user, Visit $visit, array $delegableFields): Response
    {
        if ($user->hasRole('superadmin')) {
            return Response::deny();
        }

        if ($user->hasRole('doctor')) {
            return $this->doctorMayEdit($user, $visit);
        }

        return $this->assistantMayEditByDelegation($user, $visit, $delegableFields) ? Response::allow() : Response::deny();
    }

    private function doctorMayEdit(User $user, Visit $visit): Response
    {
        if (! $user->can('medical-records.edit')) {
            return Response::deny();
        }

        // D-165: kepemilikan kunjungan tetap berlaku setelah selesai atau praktik nonaktif.
        return $visit->doctor()->where('user_id', $user->id)->exists()
            ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * D-169, 03 §4 butir 4 dan §5.4: asisten dalam scope (sama dengan membaca halaman, D-167) dan punya minimal satu
     * delegasi berlaku yang memuat salah satu field yang boleh didelegasikan untuk aksi ini. Field mana yang boleh
     * diubah diperiksa Action setelah kunci.
     *
     * @param  list<string>  $delegableFields
     */
    private function assistantMayEditByDelegation(User $user, Visit $visit, array $delegableFields): bool
    {
        if (! $user->hasRole('assistant') || ! $user->can('medical-records.view') || ! $user->canOperatePractice($visit->doctor, $visit->branch)) {
            return false;
        }

        return MedicalEditDelegation::query()->effectiveFor($user->id, $visit->doctor_id, $visit->branch_id)->get()
            ->contains(fn (MedicalEditDelegation $delegation): bool => array_intersect($delegation->allowed_fields, $delegableFields) !== []);
    }

    /** D-167: membaca halaman kunjungan petugas; 03 §4 butir 4 (dokter pemilik, asisten dalam scope, superadmin tidak). */
    public function view(User $user, Visit $visit): Response
    {
        return $this->inClinicalScope($user, $visit, 'medical-records.view');
    }

    /**
     * D-184, FILE-03: unggah lampiran memerlukan `medical-files.manage` (glossary §4) dengan scope yang sama seperti membaca
     * kunjungan. Tanpa delegasi: delegasi hanya untuk field catatan (DL-05, D-25). Superadmin 403.
     */
    public function uploadMedicalFile(User $user, Visit $visit): Response
    {
        return $this->manageMedicalFiles($user, $visit);
    }

    /**
     * D-185: aturan staf untuk lampiran kunjungan (unggah, unduh, atur visibilitas) satu tempat; glossary §4:
     * `medical-files.manage` + scope kunjungan. Dipakai `MedicalFilePolicy` dan `uploadMedicalFile`.
     */
    public function manageMedicalFiles(User $user, Visit $visit): Response
    {
        return $this->inClinicalScope($user, $visit, 'medical-files.manage');
    }

    /** Dokter pemilik atau asisten dalam scope praktik dengan permission yang diminta; dokter lain/di luar scope 404. */
    private function inClinicalScope(User $user, Visit $visit, string $permission): Response
    {
        $isDoctor = $user->hasRole('doctor');
        if ($user->hasRole('superadmin') || ! ($isDoctor || $user->hasRole('assistant')) || ! $user->can($permission)) {
            return Response::deny();
        }

        // Dokter lain 404: pembacaan lintas dokter + log activitylog = MT-T6.9-01.
        $allowed = $isDoctor
            ? $visit->doctor()->where('user_id', $user->id)->exists()
            : $user->canOperatePractice($visit->doctor, $visit->branch);

        return $allowed ? Response::allow() : Response::denyAsNotFound();
    }
}
