<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Http\Resources\PatientFollowUpResource;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FollowUpController extends Controller
{
    /** Jadwal kontrol seluruh anggota keluarga akun pasien (D-189); izin lewat Policy `viewAny` di route. */
    public function index(Request $request): Response
    {
        return Inertia::render('patient/follow-ups/index', [
            'followUps' => PatientFollowUpResource::listFor($request->user(), $request),
        ]);
    }
}
