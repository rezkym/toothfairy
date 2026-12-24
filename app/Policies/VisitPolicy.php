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

        if ($this->actsAsDoctor($user, $visit)) {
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
        if ($user->hasRole('superadmin') || ! $this->actsAsDoctor($user, $visit)) {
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

        if ($this->actsAsDoctor($user, $visit)) {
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
        return $this->ownsVisit($user, $visit) ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * D-485, D-599 (domains/06-clinical-records/spec.md §4.4): satu titik keputusan peran per kunjungan. Akun berperan asisten
     * bertindak sebagai asisten kecuali kunjungan itu miliknya; akun yang juga dokter hanya bila ia punya penugasan aktif pada
     * praktik sah kunjungan itu (`canOperatePractice`, D-511/D-582). Selain itu akun dokter memakai aturan dokter (pemilik atau dokter lain).
     */
    public function actsAsAssistant(User $user, Visit $visit): bool
    {
        return $user->hasRole('assistant') && ! $this->ownsVisit($user, $visit)
            && (! $user->hasRole('doctor') || $user->canOperatePractice($visit->doctor, $visit->branch));
    }

    private function actsAsDoctor(User $user, Visit $visit): bool
    {
        return $user->hasRole('doctor') && ! $this->actsAsAssistant($user, $visit);
    }

    /** Satu titik keputusan kepemilikan kunjungan (D-599); dipakai juga `MedicalChangeRequestPolicy::create`. */
    public function ownsVisit(User $user, Visit $visit): bool
    {
        return $visit->doctor()->where('user_id', $user->id)->exists();
    }

    /**
     * D-169, domains/06-clinical-records/backend.md §4.1 dan domains/06-clinical-records/spec.md §4.4: asisten dalam scope (sama dengan membaca halaman, D-167) dan punya minimal satu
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

    /**
     * D-167, D-191 (b): membaca halaman kunjungan petugas; domains/06-clinical-records/backend.md §4.1. Dokter pemilik, atau dokter lain yang pernah menangani pasien
     * itu (≥1 kunjungan, tanpa batas cabang, tanggal, atau status; domains/06-clinical-records/spec.md §3 ACCESS-12 (dulu Q54)); asisten hanya dalam scope praktiknya; pembaca
     * semua rekam medis (Superadmin) semua kunjungan. Yang lain 404. Hanya cabang `view` yang diperluas, bukan `inClinicalScope` bersama (lampiran D-186 tetap).
     */
    public function view(User $user, Visit $visit): Response
    {
        if ($user->readsAllClinicalRecords()) {
            return Response::allow();
        }

        $response = $this->inClinicalScope($user, $visit, 'medical-records.view');

        return $response->status() === 404 && $this->actsAsDoctor($user, $visit) && Visit::query()->where('patient_id', $visit->patient_id)->handledBy($user)->exists()
            ? Response::allow() : $response;
    }

    /**
     * D-191 (b4), D-599: dokter yang membaca kunjungan milik dokter lain di luar praktik penugasan asistennya; catatan internal
     * disembunyikan dan pembacaan dicatat (ACCESS-12).
     */
    public function readsAsOtherDoctor(User $user, Visit $visit): bool
    {
        return ! $user->readsAllClinicalRecords() && $this->actsAsDoctor($user, $visit) && ! $this->ownsVisit($user, $visit);
    }

    /** D-191 (a): daftar riwayat kunjungan di portal pasien = akun pasien yang boleh mendaftar sendiri (sama `PatientPolicy::viewAny`). */
    public function viewAnyOwn(User $user): bool
    {
        return $user->hasRole('patient') && $user->can('appointments.book-own');
    }

    /** D-191 (a): detail riwayat kunjungan di portal; pasien kunjungan itu bukan dalam akun user → 404 (TC-36, domains/01-auth-account/spec.md §3 AUTH-19 (dulu Q62)). */
    public function viewOwn(User $user, Visit $visit): Response
    {
        if (! $this->viewAnyOwn($user)) {
            return Response::deny();
        }

        return $user->ownsPatient($visit->patient) ? Response::allow() : Response::denyAsNotFound();
    }

    /** Melihat daftar dan mengunduh lampiran: pembaca semua rekam medis, atau yang boleh mengelolanya (domains/06-clinical-records/spec.md §2). */
    public function viewMedicalFiles(User $user, Visit $visit): Response
    {
        return $user->readsAllClinicalRecords() ? Response::allow() : $this->manageMedicalFiles($user, $visit);
    }

    /**
     * D-184, FILE-03: unggah lampiran memerlukan `medical-files.manage` (domains/02-access-organization/spec.md §6.3) dengan scope yang sama seperti membaca
     * kunjungan. Tanpa delegasi: delegasi hanya untuk field catatan (DL-05, D-25). Superadmin 403.
     */
    public function uploadMedicalFile(User $user, Visit $visit): Response
    {
        return $this->manageMedicalFiles($user, $visit);
    }

    /**
     * D-185: aturan staf untuk mengubah lampiran kunjungan (unggah, atur visibilitas) satu tempat; domains/02-access-organization/spec.md §6.3:
     * `medical-files.manage` + scope kunjungan. Dipakai `MedicalFilePolicy`, `uploadMedicalFile`, dan `viewMedicalFiles`.
     */
    public function manageMedicalFiles(User $user, Visit $visit): Response
    {
        return $this->inClinicalScope($user, $visit, 'medical-files.manage');
    }

    /**
     * Dokter pemilik atau asisten dalam scope praktik (termasuk akun dokter sekaligus asisten, D-599) dengan permission yang diminta;
     * dokter lain/di luar scope 404.
     */
    private function inClinicalScope(User $user, Visit $visit, string $permission): Response
    {
        if ($user->hasRole('superadmin') || ! $user->hasAnyRole(['doctor', 'assistant']) || ! $user->can($permission)) {
            return Response::deny();
        }

        // Dokter lain/di luar scope 404; perluasan pembacaan lintas dokter hanya di `view` [D-191].
        $allowed = ($user->hasRole('doctor') && $this->ownsVisit($user, $visit))
            || ($user->hasRole('assistant') && $user->canOperatePractice($visit->doctor, $visit->branch));

        return $allowed ? Response::allow() : Response::denyAsNotFound();
    }
}
