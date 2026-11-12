<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Resources\StaffMedicalRecordResource;
use App\Http\Resources\StaffOdontogramResource;
use App\Http\Resources\StaffVisibilityResource;
use App\Http\Resources\StaffVisitResource;
use App\Models\Visit;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class VisitController extends Controller
{
    /** Halaman kunjungan petugas (D-167); izin lewat Policy `view` di route. */
    public function show(Request $request, Visit $visit): Response
    {
        $visit->load(['patient', 'doctor', 'branch']);

        return Inertia::render('staff/visits/show', [
            'visit' => (new StaffVisitResource($visit))->resolve($request),
            ...(new StaffMedicalRecordResource($visit))->resolve($request),
            'odontogram' => (new StaffOdontogramResource($visit))->resolve($request),
            'visibility' => (new StaffVisibilityResource($visit))->resolve($request),
        ]);
    }
}
