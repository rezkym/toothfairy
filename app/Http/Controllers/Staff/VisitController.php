<?php

namespace App\Http\Controllers\Staff;

use App\Actions\MedicalRecords\LogCrossDoctorHistoryRead;
use App\Actions\MedicalRecords\LogSuperadminMedicalRead;
use App\Enums\MedicalReadSource;
use App\Http\Controllers\Controller;
use App\Http\Resources\OdontogramDentitionResource;
use App\Http\Resources\OdontogramDetailResource;
use App\Http\Resources\StaffFollowUpResource;
use App\Http\Resources\StaffMedicalFileResource;
use App\Http\Resources\StaffMedicalRecordResource;
use App\Http\Resources\StaffOdontogramResource;
use App\Http\Resources\StaffVisibilityResource;
use App\Http\Resources\StaffVisitHistoryResource;
use App\Http\Resources\StaffVisitResource;
use App\Models\Visit;
use App\Support\LatestOdontogram;
use App\Support\NotificationOnlyReload;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class VisitController extends Controller
{
    /**
     * Halaman kunjungan petugas (D-167); izin lewat Policy `view` di route. Pembukaan data dokter lain dicatat sebelum render
     * [D-191 (c), ACCESS-12]; `history` = kunjungan lain pasien oleh dokter lain dari pembaca, hanya untuk dokter [D-191 (e)];
     * bagi pembaca semua rekam medis = oleh dokter lain dari dokter kunjungan ini.
     */
    public function show(Request $request, Visit $visit, LogCrossDoctorHistoryRead $logCrossDoctorHistoryRead, LogSuperadminMedicalRead $logSuperadminMedicalRead): Response
    {
        $component = 'staff/visits/show';
        $visit->load(['patient.dentitionPreference', 'doctor', 'branch', 'periodontalMeasurements']);
        $user = $request->user();
        $latest = LatestOdontogram::forVisit($visit, $user);
        $logCrossDoctorHistoryRead->handle($user, $visit, $latest);
        if (! NotificationOnlyReload::matches($request, $component)) {
            $logSuperadminMedicalRead->handle($user, MedicalReadSource::VisitPage, $visit, $visit->patient_id, [$visit->id]);
        }
        // D-186: tanpa hak lihat lampiran → daftar kosong dan hak false (nama/ukuran file tidak dikirim).
        $canViewFiles = Gate::inspect('viewMedicalFiles', $visit)->allowed();
        $canManageFiles = Gate::inspect('manageMedicalFiles', $visit)->allowed();
        $otherVisits = fn (): Builder => Visit::query()->where('patient_id', $visit->patient_id)->whereKeyNot($visit->id);
        $history = match (true) {
            $user->readsAllClinicalRecords() => StaffVisitHistoryResource::listFor($otherVisits()->where('doctor_id', '!=', $visit->doctor_id), $request),
            $user->hasRole('doctor') && Gate::denies('actsAsAssistant', $visit) => StaffVisitHistoryResource::listFor(
                $otherVisits()->whereNot(fn ($own) => $own->handledBy($user)), $request,
            ),
            default => [],
        };

        // D-189: tab Kontrol terlihat bagi siapa pun yang boleh membuka kunjungan; hak ubah = hanya dokter pemilik (D-188).
        $canUpdateFollowUps = Gate::inspect('updateFollowUp', $visit)->allowed();
        $odontogram = (new StaffOdontogramResource($visit, $latest))->resolve($request);
        $canUpdateOdontogram = $odontogram['can']['update'];

        return Inertia::render($component, [
            'visit' => (new StaffVisitResource($visit))->resolve($request),
            ...(new StaffMedicalRecordResource($visit))->resolve($request),
            'odontogram' => $odontogram,
            'odontogram_detail' => (new OdontogramDetailResource($visit, $canUpdateOdontogram))->resolve($request),
            'odontogram_dentition' => (new OdontogramDentitionResource($visit, $canUpdateOdontogram))->resolve($request),
            'history' => $history,
            'visibility' => (new StaffVisibilityResource($visit))->resolve($request),
            'files' => $canViewFiles ? StaffMedicalFileResource::listFor(Visit::query()->whereKey($visit->id), $request) : [],
            'can_view_files' => $canViewFiles,
            'can_manage_files' => $canManageFiles,
            'follow_ups' => StaffFollowUpResource::listFor(Visit::query()->whereKey($visit->id), $request, $canUpdateFollowUps),
            'can_update_follow_ups' => $canUpdateFollowUps,
        ]);
    }
}
