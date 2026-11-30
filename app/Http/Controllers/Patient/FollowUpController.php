<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Http\Requests\PatientSearchListRequest;
use App\Http\Resources\PatientFollowUpResource;
use Inertia\Inertia;
use Inertia\Response;

class FollowUpController extends Controller
{
    /** Jadwal kontrol seluruh anggota keluarga akun pasien (D-189), berpaginasi dan bisa dicari (D-255); izin lewat Policy `viewAny` di route. */
    public function index(PatientSearchListRequest $request): Response
    {
        return Inertia::render('patient/follow-ups/index', [
            'followUps' => PatientFollowUpResource::paginatedFor($request->user(), $request, $request->term(), $request->perPage()),
            'filters' => ['q' => $request->term()],
        ]);
    }
}
