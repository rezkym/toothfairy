<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Resources\StaffFollowUpResource;
use App\Http\Resources\StaffMedicalFileResource;
use App\Http\Resources\StaffMedicalRecordResource;
use App\Http\Resources\StaffOdontogramResource;
use App\Http\Resources\StaffVisibilityResource;
use App\Http\Resources\StaffVisitResource;
use App\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class VisitController extends Controller
{
    /** Halaman kunjungan petugas (D-167); izin lewat Policy `view` di route. */
    public function show(Request $request, Visit $visit): Response
    {
        $visit->load(['patient', 'doctor', 'branch']);
        // D-186: tanpa izin kelola lampiran → daftar kosong dan hak false (nama/ukuran file tidak dikirim).
        $canManageFiles = Gate::inspect('manageMedicalFiles', $visit)->allowed();

        // D-189: tab Kontrol terlihat bagi siapa pun yang boleh membuka kunjungan; hak ubah = hanya dokter pemilik (D-188).
        $canUpdateFollowUps = Gate::inspect('updateFollowUp', $visit)->allowed();

        return Inertia::render('staff/visits/show', [
            'visit' => (new StaffVisitResource($visit))->resolve($request),
            ...(new StaffMedicalRecordResource($visit))->resolve($request),
            'odontogram' => (new StaffOdontogramResource($visit))->resolve($request),
            'visibility' => (new StaffVisibilityResource($visit))->resolve($request),
            'files' => $canManageFiles ? StaffMedicalFileResource::listFor(Visit::query()->whereKey($visit->id), $request) : [],
            'can_manage_files' => $canManageFiles,
            'follow_ups' => StaffFollowUpResource::listFor(Visit::query()->whereKey($visit->id), $request, $canUpdateFollowUps),
            'can_update_follow_ups' => $canUpdateFollowUps,
        ]);
    }
}
